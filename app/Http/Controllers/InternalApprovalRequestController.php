<?php

namespace App\Http\Controllers;

use App\Models\InternalApprovalRequest;
use App\Models\User;
use App\Notifications\InternalApprovalRequestNotification;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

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

        $sentByMe = InternalApprovalRequest::with(['assignedTo', 'respondedBy', 'media'])
            ->where('requested_by', $user->id)
            ->latest()
            ->get();

        $forMyReview = InternalApprovalRequest::with(['requestedBy', 'media'])
            ->where('assigned_to', $user->id)
            ->latest()
            ->get();

        $allRequests = $canView
            ? InternalApprovalRequest::with(['requestedBy', 'assignedTo', 'respondedBy', 'media'])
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
            'files' => ['nullable', 'array', 'max:'.InternalApprovalRequest::MAX_ATTACHMENTS_PER_UPLOAD],
            'files.*' => InternalApprovalRequest::ATTACHMENT_RULES,
        ]);

        abort_if((int) $data['assigned_to'] === $request->user()->id, 422, 'You cannot send an approval request to yourself.');

        try {
            $approvalRequest = DB::transaction(function () use ($data, $request) {
                $approvalRequest = InternalApprovalRequest::create([
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'requested_by' => $request->user()->id,
                    'assigned_to' => $data['assigned_to'],
                    'status' => 'pending',
                    'submission_round' => 1,
                ]);

                $approvalRequest->addAttachments($request->file('files', []), $request->user());
                $approvalRequest->recordHistory('submitted', $request->user(), [
                    'title' => $approvalRequest->title,
                    'description' => $approvalRequest->description,
                ]);

                return $approvalRequest;
            });
        } catch (FileIsTooBig $e) {
            return back()->withInput()->withErrors(['files' => 'One of those files is too large (max 20MB).']);
        }

        $approvalRequest->assignedTo?->notify(new InternalApprovalRequestNotification(
            $approvalRequest, "{$request->user()->name} sent you an approval request: \"{$approvalRequest->title}\"."
        ));

        return back()->with('success', 'Approval request sent.');
    }

    /**
     * Full detail: every round's title/description, every attachment from
     * every round, the decision trail, and the actions this user may take.
     */
    public function show(Request $request, InternalApprovalRequest $internalApprovalRequest): View
    {
        $user = $request->user();
        abort_unless($internalApprovalRequest->isAccessibleBy($user), 403);

        $internalApprovalRequest->load(['requestedBy', 'assignedTo', 'respondedBy', 'media', 'histories.user']);

        $isAssignee = (int) $internalApprovalRequest->assigned_to === $user->id;
        $isRequester = (int) $internalApprovalRequest->requested_by === $user->id;
        $isAdmin = $user->hasRole('Admin');

        return view('internal-approval-requests.show', [
            'iar' => $internalApprovalRequest,
            'attachmentsByRound' => $internalApprovalRequest->attachmentsByRound(),
            'canApprove' => $internalApprovalRequest->isAwaitingReview() && ($isAdmin || ($isAssignee && $user->can('internal_approval_requests.approve'))),
            'canReject' => $internalApprovalRequest->isAwaitingReview() && ($isAdmin || ($isAssignee && $user->can('internal_approval_requests.reject'))),
            'canModify' => $internalApprovalRequest->isAwaitingReview() && ($isAdmin || ($isAssignee && $user->can('internal_approval_requests.modify'))),
            'canResubmit' => $internalApprovalRequest->status === 'modification_requested' && $isRequester && $user->can('internal_approval_requests.create_apply'),
            'canAddAttachments' => $isRequester && $user->can('internal_approval_requests.create_apply') && ! in_array($internalApprovalRequest->status, ['approved', 'rejected'], true),
            'canRemove' => $user->can('internal_approval_requests.remove'),
            'canWithdraw' => ! $user->can('internal_approval_requests.remove') && $isRequester && $user->can('internal_approval_requests.create_apply') && ! in_array($internalApprovalRequest->status, ['approved', 'rejected'], true),
        ]);
    }

    /**
     * Adds more supporting documents to the current round without changing
     * anything else - e.g. a file the requester forgot to attach.
     */
    public function addAttachments(Request $request, InternalApprovalRequest $internalApprovalRequest): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->can('internal_approval_requests.create_apply') && (int) $internalApprovalRequest->requested_by === $user->id, 403);
        abort_if(in_array($internalApprovalRequest->status, ['approved', 'rejected'], true), 422, 'This request has already been decided.');

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.InternalApprovalRequest::MAX_ATTACHMENTS_PER_UPLOAD],
            'files.*' => InternalApprovalRequest::ATTACHMENT_RULES,
        ]);

        try {
            $count = $internalApprovalRequest->addAttachments($request->file('files', []), $user);
        } catch (FileIsTooBig $e) {
            return back()->withErrors(['files' => 'One of those files is too large (max 20MB).']);
        }

        $internalApprovalRequest->recordHistory('attachments_added', $user, ['note' => "{$count} file(s) added."]);

        return back()->with('success', "{$count} attachment(s) added.");
    }

    public function downloadAttachment(Request $request, InternalApprovalRequest $internalApprovalRequest, Media $media)
    {
        abort_unless($internalApprovalRequest->isAccessibleBy($request->user()), 403);
        abort_unless(
            $media->model_type === InternalApprovalRequest::class
                && (string) $media->model_id === (string) $internalApprovalRequest->id
                && $media->collection_name === 'attachments',
            404
        );

        // Streamed from whichever disk the media lives on.
        return $request->boolean('inline') ? $media->toInlineResponse($request) : $media->toResponse($request);
    }

    /**
     * The approved request as a PDF for the company's records - only once
     * it has actually been approved.
     */
    public function pdf(Request $request, InternalApprovalRequest $internalApprovalRequest)
    {
        abort_unless($internalApprovalRequest->isAccessibleBy($request->user()), 403);
        abort_unless($internalApprovalRequest->status === 'approved', 422, 'Only approved requests can be downloaded as a PDF.');

        $internalApprovalRequest->load(['requestedBy', 'assignedTo', 'respondedBy', 'media', 'histories.user']);

        $pdf = Pdf::loadView('internal-approval-requests.pdf', [
            'iar' => $internalApprovalRequest,
            'attachmentsByRound' => $internalApprovalRequest->attachmentsByRound(),
        ]);

        return $pdf->download($internalApprovalRequest->request_no.'-'.Str::slug(Str::limit($internalApprovalRequest->title, 40, '')).'.pdf');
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
        $internalApprovalRequest->recordHistory($data['status'], $user, ['note' => $data['response_note'] ?? null]);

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
            'files' => ['nullable', 'array', 'max:'.InternalApprovalRequest::MAX_ATTACHMENTS_PER_UPLOAD],
            'files.*' => InternalApprovalRequest::ATTACHMENT_RULES,
        ]);

        // A blank description box on the quick resubmit form means "keep
        // it as it was", not "wipe it".
        if (! $request->has('description')) {
            $data['description'] = $internalApprovalRequest->description;
        }

        try {
            DB::transaction(function () use ($internalApprovalRequest, $data, $request, $user) {
                // A new round: earlier rounds' attachments and history stay
                // exactly as they were; this round's files are tagged with
                // the new round number.
                $internalApprovalRequest->update([
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'status' => 'resubmitted',
                    'submission_round' => ($internalApprovalRequest->submission_round ?: 1) + 1,
                ]);

                $internalApprovalRequest->addAttachments($request->file('files', []), $user);
                $internalApprovalRequest->recordHistory('resubmitted', $user, [
                    'title' => $internalApprovalRequest->title,
                    'description' => $internalApprovalRequest->description,
                ]);
            });
        } catch (FileIsTooBig $e) {
            return back()->withErrors(['files' => 'One of those files is too large (max 20MB).']);
        }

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

        // Soft delete: the request, its history and its attachments all stay
        // in the database for audit; it just disappears from every list.
        $internalApprovalRequest->recordHistory('removed', $user, ['note' => $canRemove ? 'Removed' : 'Withdrawn by requester']);
        $internalApprovalRequest->delete();

        return redirect()->route('internal-approval-requests.index')->with('success', $canRemove ? 'Approval request removed.' : 'Approval request withdrawn.');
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
