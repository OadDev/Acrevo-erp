<?php

namespace App\Http\Controllers;

use App\Models\PaymentApprovalRequest;
use App\Models\Site;
use App\Models\WorkOrder;
use App\Notifications\PaymentApprovalRequestNotification;
use App\Support\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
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
            $baseQuery = $this->filteredQuery($request, withStatus: false);

            $counts = [
                'pending' => (clone $baseQuery)->whereIn('status', ['pending', 'clarification_requested'])->count(),
                'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
                'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
                'paid' => (clone $baseQuery)->where('status', 'paid')->count(),
            ];

            $dashboard = (clone $baseQuery)
                ->with(['site', 'workOrder', 'requestedBy', 'respondedBy', 'paidBy', 'media'])
                ->when($request->get('status'), fn ($q, $v) => $q->where('status', $v))
                ->latest()
                ->paginate(15)
                ->withQueryString();
        }

        $myRequests = $canCreate
            ? PaymentApprovalRequest::with(['site', 'workOrder', 'respondedBy', 'paidBy', 'media'])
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

    /**
     * The dashboard's filters - shared by the list and the PDF export so the
     * PDF is always exactly what's on screen.
     */
    private function filteredQuery(Request $request, bool $withStatus = true): Builder
    {
        $from = $this->parseDate($request->get('from'));
        $to = $this->parseDate($request->get('to'));

        return PaymentApprovalRequest::query()
            ->when($request->get('site_id'), fn ($q, $v) => $q->where('site_id', $v))
            ->when($request->get('work_order_id'), fn ($q, $v) => $q->where('work_order_id', $v))
            ->when($request->get('category'), fn ($q, $v) => $q->where('category', $v))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->startOfDay()->utc()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()->utc()))
            ->when($withStatus && $request->get('status'), fn ($q) => $q->where('status', $request->get('status')));
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value, 'Asia/Kolkata');
    }

    /**
     * The filtered requests as a PDF - every payment detail, its approval
     * status and, once paid, the transaction details.
     */
    public function exportPdf(Request $request)
    {
        $user = $request->user();
        abort_unless(
            $user->can('payment_approval_requests.view') || $user->can('payment_approval_requests.approve')
                || $user->can('payment_approval_requests.reject') || $user->can('payment_approval_requests.request_clarification'),
            403
        );

        $requests = $this->filteredQuery($request)
            ->with(['site', 'workOrder', 'requestedBy', 'respondedBy', 'paidBy', 'media'])
            ->oldest()
            ->get();

        $filters = array_filter([
            'Site' => $request->get('site_id') ? Site::find($request->get('site_id'))?->site_no : null,
            'Work Order' => $request->get('work_order_id') ? WorkOrder::find($request->get('work_order_id'))?->work_order_no : null,
            'Category' => $request->get('category'),
            'Status' => $request->get('status') ? (PaymentApprovalRequest::STATUS_LABELS[$request->get('status')] ?? $request->get('status')) : null,
            'From' => $this->parseDate($request->get('from'))?->format('d M Y'),
            'To' => $this->parseDate($request->get('to'))?->format('d M Y'),
        ]);

        $pdf = Pdf::loadView('payment-approval-requests.pdf', compact('requests', 'filters'));

        return $pdf->download('payment-approval-requests-'.now('Asia/Kolkata')->format('Y-m-d').'.pdf');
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

        // Transaction details are stored with the request for later
        // verification/audit. A reference number is required for every
        // mode except Cash.
        $data = $request->validateWithBag('markPaid', [
            'payment_mode' => ['required', Rule::in(array_keys(PaymentApprovalRequest::PAYMENT_MODES))],
            'transaction_ref' => ['nullable', 'required_unless:payment_mode,cash', 'string', 'max:100'],
            'payment_date' => ['required', 'date', 'before_or_equal:'.now('Asia/Kolkata')->addDay()->toDateString()],
            'bank_reference' => ['nullable', 'string', 'max:255'],
            'payment_remarks' => ['nullable', 'string', 'max:2000'],
            'payment_proof' => ['nullable', 'array', 'max:10'],
            'payment_proof.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,pdf'],
        ], [
            'transaction_ref.required_unless' => 'Enter the Transaction ID / UTR number (only Cash payments can skip it).',
        ]);

        try {
            foreach ($request->file('payment_proof', []) as $file) {
                $paymentApprovalRequest->addMedia($file)
                    ->withCustomProperties(['uploaded_by' => $user->id])
                    ->toMediaCollection('payment_proof');
            }
        } catch (FileIsTooBig $e) {
            return back()->withErrors(['payment_proof' => 'One of those files is too large (max 20MB).'], 'markPaid')->withInput();
        }

        $paymentApprovalRequest->update([
            'status' => 'paid',
            'paid_by' => $user->id,
            'paid_at' => now(),
            'payment_mode' => $data['payment_mode'],
            'transaction_ref' => $data['transaction_ref'] ?? null,
            'payment_date' => $data['payment_date'],
            'bank_reference' => $data['bank_reference'] ?? null,
            'payment_remarks' => $data['payment_remarks'] ?? null,
        ]);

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
