<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeaveRequestController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $employee = $user->employee;
        $canApprove = $user->can('leave_requests.approve');
        $canReject = $user->can('leave_requests.reject');
        $canReview = $canApprove || $canReject;
        $canView = $user->can('leave_requests.view');
        $canCreate = $user->can('leave_requests.create');

        $myRequests = ($employee && $canView)
            ? LeaveRequest::where('employee_id', $employee->id)->latest('from_date')->get()
            : collect();

        $allRequests = $canReview
            ? LeaveRequest::with(['employee', 'reviewedBy'])
                ->when($request->get('status'), fn ($q, $status) => $q->where('status', $status))
                ->latest('from_date')
                ->paginate(15)
                ->withQueryString()
            : null;

        return view('leave-requests.index', compact('myRequests', 'allRequests', 'canReview', 'canApprove', 'canReject', 'canView', 'canCreate', 'employee'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('leave_requests.create'), 403);

        $employee = $request->user()->employee;

        abort_unless($employee, 403, 'No worker/employee profile is linked to your account yet - ask an Admin to link one before requesting leave.');

        $data = $request->validate([
            'type' => ['required', 'in:casual,sick,earned,unpaid,other'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string'],
        ]);

        LeaveRequest::create($data + [
            'employee_id' => $employee->id,
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Leave request submitted.');
    }

    public function review(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_remarks' => ['nullable', 'string'],
        ]);

        // Approve and Reject are independently grantable - holding one
        // doesn't imply the other, so each checks its own permission
        // rather than the single attendance.manage this used to share.
        $ability = $data['status'] === 'approved' ? 'leave_requests.approve' : 'leave_requests.reject';
        abort_unless($request->user()->can($ability), 403);

        $leaveRequest->update($data + [
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Leave request '.$data['status'].'.');
    }

    public function destroy(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $user = $request->user();
        $employee = $user->employee;
        $canManage = $user->can('leave_requests.approve') || $user->can('leave_requests.reject');

        // Whoever can review requests can also remove any of them,
        // regardless of status. Anyone else can only withdraw their own
        // request, and only while it's still pending - once reviewed, that
        // decision stands.
        if (! $canManage) {
            abort_unless($user->can('leave_requests.create') && $employee && $leaveRequest->employee_id === $employee->id, 403);
            abort_unless($leaveRequest->status === 'pending', 422, 'This request has already been reviewed and can no longer be withdrawn.');
        }

        $leaveRequest->delete();

        return back()->with('success', $canManage ? 'Leave request removed.' : 'Leave request withdrawn.');
    }
}
