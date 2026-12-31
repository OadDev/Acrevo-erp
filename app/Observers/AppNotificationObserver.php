<?php

namespace App\Observers;

use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestComment;
use App\Models\Task;
use App\Models\TaskSchedule;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderExecutiveTeam;
use App\Models\WorkOrderSubContractor;
use App\Services\AppNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Turns Task, Calendar Task and Work Order activity (incl. tickets,
 * approval requests and their comments) into in-app notifications for
 * the users concerned. Hooked to model events so every way of making the
 * change - staff screens or the client portal - is covered. Work order
 * status changes are handled by NotifyWorkOrderStakeholders; chat and
 * record discussions by ChatMessageNotification.
 */
class AppNotificationObserver
{
    public function __construct(private readonly AppNotifier $notifier) {}

    public function created(Model $model): void
    {
        match (true) {
            $model instanceof Task => $this->taskCreated($model),
            $model instanceof TaskSchedule => $this->scheduleAssigned($model),
            $model instanceof WorkOrder => $this->workOrderCreated($model),
            $model instanceof WorkOrderExecutiveTeam => $this->teamAssigned($model),
            $model instanceof WorkOrderSubContractor => $this->subContractorAssigned($model),
            $model instanceof Ticket => $this->ticketCreated($model),
            $model instanceof TicketComment => $this->ticketCommented($model),
            $model instanceof ApprovalRequest => $this->approvalCreated($model),
            $model instanceof ApprovalRequestComment => $this->approvalCommented($model),
            default => null,
        };
    }

    public function updated(Model $model): void
    {
        match (true) {
            $model instanceof Task => $this->taskUpdated($model),
            $model instanceof TaskSchedule => $model->wasChanged('assigned_to_user_id') ? $this->scheduleAssigned($model) : null,
            $model instanceof WorkOrder => $this->workOrderUpdated($model),
            $model instanceof Ticket => $this->ticketUpdated($model),
            $model instanceof ApprovalRequest => $this->approvalUpdated($model),
            default => null,
        };
    }

    private function actorName(): string
    {
        return Auth::user()?->name ?? 'Someone';
    }

    // ---- Tasks ---------------------------------------------------------

    private function taskCreated(Task $task): void
    {
        // Calendar task instances are generated automatically from their
        // schedule (the assignee was told when the schedule was set up).
        if ($task->task_schedule_id !== null) {
            return;
        }

        $message = $task->parent_task_id
            ? "{$this->actorName()} retasked \"{$task->title}\" to you".($task->retask_note ? ": {$task->retask_note}" : '')
            : "{$this->actorName()} assigned you a task: \"{$task->title}\" (due {$task->due_date?->format('d M')})";

        $this->notifier->send([$task->assigned_to], 'task', $message, route('tasks.show', $task), "task-{$task->id}-assigned");
    }

    private function taskUpdated(Task $task): void
    {
        $url = route('tasks.show', $task);
        $title = Str::limit($task->title, 60);

        if ($task->wasChanged('assigned_to')) {
            $newUser = User::find($task->assigned_to);
            $this->notifier->send([$task->assigned_to], 'task', "{$this->actorName()} reassigned the task \"{$title}\" to you", $url, "task-{$task->id}-assigned");
            $this->notifier->send([$task->getOriginal('assigned_to')], 'task', "The task \"{$title}\" was reassigned to ".($newUser?->name ?? 'someone else'), $url, "task-{$task->id}-reassigned");

            return;
        }

        if ($task->wasChanged('status')) {
            match ($task->status) {
                'submitted' => $this->notifier->send([$task->verifier_id, $task->assigned_by], 'task', "{$this->actorName()} completed \"{$title}\" (100%) - waiting for your verification", $url, "task-{$task->id}-status"),
                'verified' => $this->notifier->send([$task->assigned_to], 'task', "{$this->actorName()} verified your task \"{$title}\" as completed", $url, "task-{$task->id}-status"),
                'pending' => $this->notifier->send([$task->assigned_to], 'task', "The task \"{$title}\" was sent back to you (progress corrected)", $url, "task-{$task->id}-status"),
                default => null,
            };

            return;
        }

        if ($task->wasChanged(['progress_updated_at', 'progress_percent', 'progress_status']) && $task->progress_updated_at) {
            $this->notifier->send(
                [$task->assigned_by, $task->verifier_id],
                'task',
                "{$this->actorName()} updated progress on \"{$title}\": {$task->progress_percent}% ({$task->progressLabel()})",
                $url,
                "task-{$task->id}-progress"
            );

            return;
        }

        if ($task->wasChanged('delay_reason') && $task->delay_reason) {
            $this->notifier->send([$task->assigned_by, $task->verifier_id], 'task', "{$this->actorName()} reported a delay on \"{$title}\": ".Str::limit($task->delay_reason, 80), $url, "task-{$task->id}-delay");

            return;
        }

        if ($task->wasChanged(['title', 'description', 'due_date'])) {
            $this->notifier->send([$task->assigned_to], 'task', "{$this->actorName()} updated your task \"{$title}\"".($task->wasChanged('due_date') ? " - now due {$task->due_date->format('d M Y')}" : ''), $url, "task-{$task->id}-updated");
        }
    }

    private function scheduleAssigned(TaskSchedule $schedule): void
    {
        if (! $schedule->assigned_to_user_id) {
            return;
        }

        $this->notifier->send(
            [$schedule->assigned_to_user_id],
            'task',
            "{$this->actorName()} assigned you a calendar task: \"{$schedule->title}\" (".Str::title($schedule->frequency).')',
            route('tasks.index', ['type' => 'calendar']),
            "schedule-{$schedule->id}-assigned"
        );
    }

    // ---- Work orders ---------------------------------------------------

    private function workOrderCreated(WorkOrder $workOrder): void
    {
        try {
            $assigners = User::permission('worker_assignment.manage')->pluck('id');
        } catch (PermissionDoesNotExist) {
            $assigners = collect();
        }
        $admins = User::whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->pluck('id');

        $this->notifier->send(
            $assigners->merge($admins),
            'work_order',
            "New work order {$workOrder->work_order_no}: ".Str::limit($workOrder->title, 60)." (created by {$this->actorName()})",
            route('work-orders.show', $workOrder),
            "wo-{$workOrder->id}-created"
        );
    }

    private function workOrderUpdated(WorkOrder $workOrder): void
    {
        // Status changes have their own notification (NotifyWorkOrderStakeholders).
        if ($workOrder->wasChanged('status')) {
            return;
        }

        $changed = collect(['title', 'description', 'priority', 'start_date', 'end_date', 'execution_way', 'site_id'])
            ->filter(fn ($f) => $workOrder->wasChanged($f));
        if ($changed->isEmpty()) {
            return;
        }

        $this->notifier->send(
            $this->notifier->workOrderStakeholders($workOrder),
            'work_order',
            "{$this->actorName()} updated work order {$workOrder->work_order_no} (".$changed->map(fn ($f) => str_replace('_', ' ', $f))->join(', ').')',
            route('work-orders.show', $workOrder),
            "wo-{$workOrder->id}-updated"
        );
    }

    private function teamAssigned(WorkOrderExecutiveTeam $assignment): void
    {
        $workOrder = $assignment->workOrder;
        $leader = $assignment->executiveTeam?->team_leader_id;
        if (! $workOrder || ! $leader) {
            return;
        }

        $this->notifier->send([$leader], 'work_order', "Your team {$assignment->executiveTeam->name} was assigned to work order {$workOrder->work_order_no}: ".Str::limit($workOrder->title, 60), route('work-orders.show', $workOrder), "wo-{$workOrder->id}-team-{$assignment->executive_team_id}");
    }

    private function subContractorAssigned(WorkOrderSubContractor $assignment): void
    {
        $workOrder = $assignment->workOrder;
        if (! $workOrder) {
            return;
        }

        $this->notifier->send([$assignment->user_id], 'work_order', "You were assigned to work order {$workOrder->work_order_no}: ".Str::limit($workOrder->title, 60), route('work-orders.show', $workOrder), "wo-{$workOrder->id}-sub-{$assignment->user_id}");
    }

    // ---- Tickets -------------------------------------------------------

    private function ticketRecipients(Ticket $ticket)
    {
        return $this->notifier->workOrderStakeholders($ticket->workOrder)
            ->merge([$ticket->raised_by, $ticket->assigned_to])
            ->merge($ticket->comments()->pluck('user_id'));
    }

    private function ticketCreated(Ticket $ticket): void
    {
        $this->notifier->send(
            $this->ticketRecipients($ticket),
            'work_order',
            "{$this->actorName()} raised ticket {$ticket->ticket_no}".($ticket->workOrder ? " on {$ticket->workOrder->work_order_no}" : '').': '.Str::limit($ticket->title, 60),
            route('tickets.show', $ticket),
            "ticket-{$ticket->id}-created"
        );
    }

    private function ticketUpdated(Ticket $ticket): void
    {
        $url = route('tickets.show', $ticket);

        if ($ticket->wasChanged('assigned_to') && $ticket->assigned_to) {
            $this->notifier->send([$ticket->assigned_to], 'work_order', "{$this->actorName()} assigned ticket {$ticket->ticket_no} to you: ".Str::limit($ticket->title, 60), $url, "ticket-{$ticket->id}-assigned");
        }

        if ($ticket->wasChanged('status')) {
            $this->notifier->send($this->ticketRecipients($ticket), 'work_order', "Ticket {$ticket->ticket_no} is now ".Str::title(str_replace('_', ' ', $ticket->status))." (by {$this->actorName()})", $url, "ticket-{$ticket->id}-status");
        } elseif ($ticket->wasChanged(['title', 'description', 'priority', 'due_date'])) {
            $this->notifier->send($this->ticketRecipients($ticket), 'work_order', "{$this->actorName()} updated ticket {$ticket->ticket_no}: ".Str::limit($ticket->title, 60), $url, "ticket-{$ticket->id}-updated");
        }
    }

    private function ticketCommented(TicketComment $comment): void
    {
        $ticket = $comment->ticket;
        if (! $ticket) {
            return;
        }

        $this->notifier->send(
            $this->ticketRecipients($ticket),
            'work_order',
            "{$this->actorName()} commented on ticket {$ticket->ticket_no}: ".Str::limit(strip_tags((string) $comment->comment), 80),
            route('tickets.show', $ticket),
            "ticket-{$ticket->id}-comment"
        );
    }

    // ---- Approval requests --------------------------------------------

    private function approvalRecipients(ApprovalRequest $approval)
    {
        return $this->notifier->workOrderStakeholders($approval->workOrder)
            ->merge([$approval->requested_by, $approval->responded_by])
            ->merge($approval->comments()->pluck('user_id'));
    }

    private function approvalUrl(ApprovalRequest $approval): string
    {
        return $approval->workOrder
            ? route('work-orders.show', ['workOrder' => $approval->workOrder, 'tab' => 'approvals']).'#approval-'.$approval->id
            : route('dashboard');
    }

    private function approvalCreated(ApprovalRequest $approval): void
    {
        $this->notifier->send(
            $this->approvalRecipients($approval),
            'work_order',
            "{$this->actorName()} raised approval request {$approval->approval_no}".($approval->workOrder ? " on {$approval->workOrder->work_order_no}" : '').': '.Str::limit($approval->title, 60),
            $this->approvalUrl($approval),
            "approval-{$approval->id}-created"
        );
    }

    private function approvalUpdated(ApprovalRequest $approval): void
    {
        if ($approval->wasChanged('status')) {
            $this->notifier->send($this->approvalRecipients($approval), 'work_order', "Approval request {$approval->approval_no} is now ".Str::title(str_replace('_', ' ', $approval->status))." (by {$this->actorName()})", $this->approvalUrl($approval), "approval-{$approval->id}-status");
        } elseif ($approval->wasChanged(['title', 'description'])) {
            $this->notifier->send($this->approvalRecipients($approval), 'work_order', "{$this->actorName()} updated approval request {$approval->approval_no}", $this->approvalUrl($approval), "approval-{$approval->id}-updated");
        }
    }

    private function approvalCommented(ApprovalRequestComment $comment): void
    {
        $approval = $comment->approvalRequest;
        if (! $approval) {
            return;
        }

        $this->notifier->send(
            $this->approvalRecipients($approval),
            'work_order',
            "{$this->actorName()} commented on approval request {$approval->approval_no}: ".Str::limit(strip_tags((string) $comment->comment), 80),
            $this->approvalUrl($approval),
            "approval-{$approval->id}-comment"
        );
    }
}
