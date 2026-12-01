<?php

namespace App\Http\Controllers;

use App\Models\InternalApprovalRequest;
use App\Models\User;
use App\Notifications\InternalApprovalRequestNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InternalApprovalRequestController extends Controller
{
    /**
     * Maps the decision a reviewer is making to the permission that
     * independently gates it - holding Approve doesn't imply Reject or
     * Modify, same split as every other module in this app.
     */
    private const REVIEW_ABILITIES = [
        'approved' => 'internal_approval_requests.approve',
        'rejected' => 'internal_approval_requests.reject',
        'modification_requested' => 'internal_approval_requests.modify',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();

        $canView = $user->can('internal_approval_requests.view');
        $canCreate = $user->can('internal_approval_requests.create_apply');
        $canApprove = $user->can('internal_approval_requests.approve');
        $canReject = $user->can('internal_approval_requests.reject');
        $canModify = $user->can('internal_approval_requests.modify');
        $canRemove = $user->can('internal_approval_requests.remove');

        $sentByMe = InternalApprovalRequest::with(['assignedTo', 'respondedBy'])
            ->where('requested_by', $user->id)
            ->latest()
            ->get();

        $forMyReview = InternalApprovalRequest::with(['requestedBy'])
            ->where('assigned_to', $user->id)
            ->latest()
            ->get();

        $allRequests = $canView
            ? InternalApprovalRequest::with(['requestedBy', 'assignedTo', 'respondedBy'])
                ->when($request->get('status'), fn ($q, $status) => $q->where('status', $status))
                ->latest()
                ->paginate(15)
                ->withQueryString()
            : null;

        $assignableUsers = $canCreate ? $this->assignableUsers($user) : collect();

        return view('internal-approval-requests.index', compact(
            'sentByMe', 'forMyReview', 'allRequests', 'assignableUsers',
            'canView', 'canCreate', 'canApprove', 'canReject', 'canModify', 'canRemove',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('internal_approval_requests.create_apply'), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
        ]);

        abort_if((int) $data['assigned_to'] === $request->user()->id, 422, 'You cannot send an approval request to yourself.');

        $approvalRequest = InternalApprovalRequest::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'requested_by' => $request->user()->id,
            'assigned_to' => $data['assigned_to'],
            'status' => 'pending',
        ]);

        $approvalRequest->assignedTo?->notify(new InternalApprovalRequestNotification(
            $approvalRequest, "{$request->user()->name} sent you an approval request: \"{$approvalRequest->title}\"."
        ));

        return back()->with('success', 'Approval request sent.');
    }

    public function review(Request $request, InternalApprovalRequest $internalApprovalRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected,modification_requested'],
            'response_note' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        $ability = self::REVIEW_ABILITIES[$data['status']];

        abort_unless(
            $user->hasRole('Admin') || ((int) $internalApprovalRequest->assigned_to === $user->id && $user->can($ability)),
            403,
            'Only the employee this request was sent to can respond to it.'
        );
        abort_unless($internalApprovalRequest->isAwaitingReview(), 422, 'This request has already been responded to.');

        $internalApprovalRequest->update($data + [
            'responded_by' => $user->id,
            'responded_at' => now(),
        ]);

        $labels = ['approved' => 'approved', 'rejected' => 'rejected', 'modification_requested' => 'sent back for modification'];
        $internalApprovalRequest->requestedBy?->notify(new InternalApprovalRequestNotification(
            $internalApprovalRequest, "{$user->name} {$labels[$data['status']]} your approval request: \"{$internalApprovalRequest->title}\"."
        ));

        return back()->with('success', 'Response recorded.');
    }

    public function resubmit(Request $request, InternalApprovalRequest $internalApprovalRequest): RedirectResponse
    {
        $user = $request->user();

        abort_unless(
            $user->can('internal_approval_requests.create_apply') && (int) $internalApprovalRequest->requested_by === $user->id,
            403
        );
        abort_unless($internalApprovalRequest->status === 'modification_requested', 422, 'This request is not awaiting a resubmission.');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $internalApprovalRequest->update($data + ['status' => 'resubmitted']);

        $internalApprovalRequest->assignedTo?->notify(new InternalApprovalRequestNotification(
            $internalApprovalRequest, "{$user->name} resubmitted an approval request: \"{$internalApprovalRequest->title}\"."
        ));

        return back()->with('success', 'Approval request resubmitted.');
    }

    public function destroy(Request $request, InternalApprovalRequest $internalApprovalRequest): RedirectResponse
    {
        $user = $request->user();
        $canRemove = $user->can('internal_approval_requests.remove');

        // Whoever holds Remove can delete any request, regardless of
        // status. The original requester can otherwise only withdraw
        // their own request, and only before it's been finally decided -
        // once Approved/Rejected, that decision stands.
        if (! $canRemove) {
            abort_unless(
                $user->can('internal_approval_requests.create_apply') && (int) $internalApprovalRequest->requested_by === $user->id,
                403
            );
            abort_if(in_array($internalApprovalRequest->status, ['approved', 'rejected'], true), 422, 'This request has already been decided and can no longer be withdrawn.');
        }

        $internalApprovalRequest->delete();

        return back()->with('success', $canRemove ? 'Approval request removed.' : 'Approval request withdrawn.');
    }

    private function assignableUsers(User $currentUser)
    {
        return User::where('is_active', true)
            ->where('id', '!=', $currentUser->id)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Client'))
            ->orderBy('name')
            ->get();
    }
}
