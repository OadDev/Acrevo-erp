<?php

namespace App\Http\Controllers;

use App\Models\PaymentApprovalRequest;
use App\Models\Site;
use App\Models\WorkOrder;
use App\Notifications\PaymentApprovalRequestNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;

class PaymentApprovalRequestController extends Controller
{
    private const REVIEW_ABILITIES = [
        'approved' => 'payment_approval_requests.approve',
        'rejected' => 'payment_approval_requests.reject',
        'clarification_requested' => 'payment_approval_requests.request_clarification',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();

        $canView = $user->can('payment_approval_requests.view');
        $canCreate = $user->can('payment_approval_requests.create');
        $canApprove = $user->can('payment_approval_requests.approve');
        $canReject = $user->can('payment_approval_requests.reject');
        $canClarify = $user->can('payment_approval_requests.request_clarification');
        $canMarkPaid = $user->can('payment_approval_requests.mark_paid');
        $canRemove = $user->can('payment_approval_requests.remove');
        $canReview = $canApprove || $canReject || $canClarify;

        $dashboard = null;
        $counts = null;

        if ($canView || $canReview) {
            $baseQuery = PaymentApprovalRequest::query()
                ->when($request->get('site_id'), fn ($q, $v) => $q->where('site_id', $v))
                ->when($request->get('work_order_id'), fn ($q, $v) => $q->where('work_order_id', $v))
                ->when($request->get('category'), fn ($q, $v) => $q->where('category', $v));

            $counts = [
                'pending' => (clone $baseQuery)->whereIn('status', ['pending', 'clarification_requested'])->count(),
                'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
                'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
                'paid' => (clone $baseQuery)->where('status', 'paid')->count(),
            ];

            $dashboard = (clone $baseQuery)
                ->with(['site', 'workOrder', 'requestedBy', 'respondedBy', 'paidBy'])
                ->when($request->get('status'), fn ($q, $v) => $q->where('status', $v))
                ->latest()
                ->paginate(15)
                ->withQueryString();
        }

        $myRequests = $canCreate
            ? PaymentApprovalRequest::with(['site', 'workOrder', 'respondedBy', 'paidBy'])
                ->where('requested_by', $user->id)
                ->latest()
                ->get()
            : collect();

        $sites = Site::orderBy('site_no')->get();
        $workOrders = WorkOrder::orderByDesc('created_at')->limit(200)->get();
        $categories = PaymentApprovalRequest::query()->pluck('category')->filter()->unique()->sort()->values();

        return view('payment-approval-requests.index', compact(
            'dashboard', 'counts', 'myRequests', 'sites', 'workOrders', 'categories',
            'canView', 'canCreate', 'canApprove', 'canReject', 'canClarify', 'canMarkPaid', 'canRemove', 'canReview',
        ));
    }

    private function attachBills(PaymentApprovalRequest $paymentApprovalRequest, Request $request): ?string
    {
        try {
            foreach ($request->file('bills', []) as $file) {
                $paymentApprovalRequest->addMedia($file)->toMediaCollection('bills');
            }
        } catch (FileIsTooBig $e) {
            return 'One of those files is too large (max 20MB).';
        }

        return null;
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('payment_approval_requests.create'), 403);

        $data = $request->validate([
            'work_order_id' => ['nullable', 'exists:work_orders,id'],
            'site_id' => ['nullable', 'exists:sites,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'purpose' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:150'],
            'beneficiary' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],
            'bills' => ['nullable', 'array'],
            'bills.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,pdf'],
        ]);

        // A Work-Order-wise request always carries its own site along for
        // "per Site ID" filtering/history, even though the form only asks
        // for one or the other.
        $siteId = $data['site_id'] ?? null;
        if (! empty($data['work_order_id'])) {
            $siteId = WorkOrder::find($data['work_order_id'])->site_id;
        }

        $paymentApprovalRequest = PaymentApprovalRequest::create([
            'work_order_id' => $data['work_order_id'] ?? null,
            'site_id' => $siteId,
            'amount' => $data['amount'],
            'purpose' => $data['purpose'],
            'category' => $data['category'] ?? null,
            'beneficiary' => $data['beneficiary'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'requested_by' => $request->user()->id,
            'status' => 'pending',
        ]);

        if ($error = $this->attachBills($paymentApprovalRequest, $request)) {
            return back()->withErrors(['bills' => $error]);
        }

        return back()->with('success', 'Payment approval request submitted.');
    }

    public function review(Request $request, PaymentApprovalRequest $paymentApprovalRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected,clarification_requested'],
            'response_note' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        abort_unless($user->can(self::REVIEW_ABILITIES[$data['status']]), 403);
        abort_unless($paymentApprovalRequest->isAwaitingReview(), 422, 'This request has already been responded to.');

        $paymentApprovalRequest->update($data + [
            'responded_by' => $user->id,
            'responded_at' => now(),
        ]);

        $labels = ['approved' => 'approved', 'rejected' => 'rejected', 'clarification_requested' => 'asked for clarification on'];
        $paymentApprovalRequest->requestedBy?->notify(new PaymentApprovalRequestNotification(
            $paymentApprovalRequest, "{$user->name} {$labels[$data['status']]} your payment approval request for {$paymentApprovalRequest->request_no}."
        ));

        return back()->with('success', 'Response recorded.');
    }

    public function resubmit(Request $request, PaymentApprovalRequest $paymentApprovalRequest): RedirectResponse
    {
        $user = $request->user();

        abort_unless(
            $user->can('payment_approval_requests.create') && (int) $paymentApprovalRequest->requested_by === $user->id,
            403
        );
        abort_unless($paymentApprovalRequest->status === 'clarification_requested', 422, 'This request is not awaiting a resubmission.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'purpose' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:150'],
            'beneficiary' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],
            'bills' => ['nullable', 'array'],
            'bills.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,pdf'],
        ]);

        $paymentApprovalRequest->update([
            'amount' => $data['amount'],
            'purpose' => $data['purpose'],
            'category' => $data['category'] ?? null,
            'beneficiary' => $data['beneficiary'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'status' => 'pending',
        ]);

        if ($error = $this->attachBills($paymentApprovalRequest, $request)) {
            return back()->withErrors(['bills' => $error]);
        }

        return back()->with('success', 'Payment approval request resubmitted.');
    }

    public function markPaid(Request $request, PaymentApprovalRequest $paymentApprovalRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('payment_approval_requests.mark_paid'), 403);
        abort_unless($paymentApprovalRequest->status === 'approved', 422, 'Only an approved request can be marked as paid.');

        $paymentApprovalRequest->update(['status' => 'paid', 'paid_by' => $user->id, 'paid_at' => now()]);

        $paymentApprovalRequest->requestedBy?->notify(new PaymentApprovalRequestNotification(
            $paymentApprovalRequest, "{$paymentApprovalRequest->request_no} has been paid."
        ));

        return back()->with('success', 'Payment approval request marked as paid.');
    }

    public function destroy(Request $request, PaymentApprovalRequest $paymentApprovalRequest): RedirectResponse
    {
        $user = $request->user();
        $canRemove = $user->can('payment_approval_requests.remove');

        if (! $canRemove) {
            abort_unless(
                $user->can('payment_approval_requests.create') && (int) $paymentApprovalRequest->requested_by === $user->id,
                403
            );
            abort_unless(
                in_array($paymentApprovalRequest->status, ['pending', 'clarification_requested'], true),
                422,
                'This request has already been decided and can no longer be withdrawn.'
            );
        }

        $paymentApprovalRequest->delete();

        return back()->with('success', $canRemove ? 'Payment approval request removed.' : 'Payment approval request withdrawn.');
    }
}
