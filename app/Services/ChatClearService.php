<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestComment;
use App\Models\ChatClear;
use App\Models\Client;
use App\Models\Conversation;
use App\Models\Employee;
use App\Models\Enquiry;
use App\Models\Message;
use App\Models\Quotation;
use App\Models\Site;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\ChatMessageNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * "Clear Chat" for every chat surface in the ERP: Direct/Group chats, the
 * record Discussions (Work Order, Client, Enquiry, Quotation, Site, Task,
 * Employee), Ticket discussions and Approval Request discussions - on the
 * internal side and the client portal alike.
 *
 * Clearing is a soft hide, never a delete: see the chat_clears migration
 * and App\Models\Concerns\Clearable. Each chat module has its own
 * chat_clear.* permission, and on top of that the user must actually be
 * able to reach that specific thread (be a participant, be allowed to view
 * the ticket/work order, ...) - holding the permission alone never lets
 * anyone clear a conversation they can't see.
 */
class ChatClearService
{
    /** chat type key => label, in the order Admin sees them. */
    public const CHAT_TYPES = [
        'direct_chat' => 'Direct Chat',
        'group_chat' => 'Group Chat',
        'work_order_discussion' => 'Work Order Discussion',
        'client_discussion' => 'Client Discussion',
        'enquiry_discussion' => 'Enquiry Discussion',
        'quotation_discussion' => 'Quotation Discussion',
        'site_discussion' => 'Site Discussion',
        'task_discussion' => 'Task Discussion',
        'employee_discussion' => 'Employee Discussion',
        'ticket_discussion' => 'Ticket Discussion',
        'approval_request_discussion' => 'Approval Request Discussion',
    ];

    /** URL segment => thread model, for the single clear route. */
    public const THREAD_KINDS = [
        'conversation' => Conversation::class,
        'ticket' => Ticket::class,
        'approval-request' => ApprovalRequest::class,
    ];

    private const DISCUSSION_SUBJECT_TYPES = [
        WorkOrder::class => 'work_order_discussion',
        Client::class => 'client_discussion',
        Enquiry::class => 'enquiry_discussion',
        Quotation::class => 'quotation_discussion',
        Site::class => 'site_discussion',
        Task::class => 'task_discussion',
        Employee::class => 'employee_discussion',
    ];

    public function chatTypeFor(Model $thread): string
    {
        return match (true) {
            $thread instanceof Conversation => match ($thread->type) {
                'direct' => 'direct_chat',
                'group' => 'group_chat',
                default => self::DISCUSSION_SUBJECT_TYPES[$thread->subject_type] ?? 'work_order_discussion',
            },
            $thread instanceof Ticket => 'ticket_discussion',
            $thread instanceof ApprovalRequest => 'approval_request_discussion',
            default => throw new InvalidArgumentException('Not a chat thread: '.$thread::class),
        };
    }

    public function permissionFor(Model $thread): string
    {
        return 'chat_clear.'.$this->chatTypeFor($thread);
    }

    public function kindFor(Model $thread): string
    {
        return array_search($thread::class, self::THREAD_KINDS, true)
            ?: throw new InvalidArgumentException('Not a chat thread: '.$thread::class);
    }

    /**
     * The message/comment query for a thread model class (unscoped to any
     * one thread).
     */
    public function itemsQuery(string $threadClass): Builder
    {
        return match ($threadClass) {
            Conversation::class => Message::query(),
            Ticket::class => TicketComment::query(),
            ApprovalRequest::class => ApprovalRequestComment::query(),
            default => throw new InvalidArgumentException('Not a chat thread: '.$threadClass),
        };
    }

    /**
     * The visible messages in this thread that a clear by $user would hide.
     * A client clearing a ticket only clears the replies they can see -
     * internal staff notes on that ticket are never in the client's view,
     * so they're not theirs to clear.
     */
    public function visibleItemsQuery(Model $thread, User $user): Builder
    {
        $query = $this->itemsQuery($thread::class);

        return match (true) {
            $thread instanceof Conversation => $query->where('conversation_id', $thread->id),
            $thread instanceof Ticket => $query->where('ticket_id', $thread->id)
                ->when($this->isPortalUser($user), fn ($q) => $q->where('is_internal', false)),
            $thread instanceof ApprovalRequest => $query->where('approval_request_id', $thread->id),
        };
    }

    public function canClear(?User $user, Model $thread): bool
    {
        if (! $user || ! $user->can($this->permissionFor($thread))) {
            return false;
        }

        return $this->canAccessThread($user, $thread);
    }

    /**
     * Object-level access - can this user actually see this thread?
     */
    public function canAccessThread(User $user, Model $thread): bool
    {
        if ($thread instanceof Conversation) {
            if (! $thread->hasParticipant($user)) {
                return false;
            }

            if ($thread->type === 'discussion' && $thread->subject_type === WorkOrder::class) {
                $workOrder = $thread->subject;
                if (! $workOrder || ! Gate::forUser($user)->allows('view', $workOrder)) {
                    return false;
                }

                if ($this->isPortalUser($user)) {
                    return (bool) $workOrder->client?->canAccessWorkOrderDiscussion();
                }
            }

            return true;
        }

        if ($thread instanceof Ticket) {
            return Gate::forUser($user)->allows('view', $thread);
        }

        if ($thread instanceof ApprovalRequest) {
            $workOrder = $thread->workOrder;
            if (! $workOrder || ! Gate::forUser($user)->allows('view', $workOrder)) {
                return false;
            }

            return $this->isPortalUser($user) || $user->can('approval_requests.view');
        }

        return false;
    }

    /**
     * Hides every currently visible message in the thread. Returns the
     * ChatClear record, or null when there was nothing to clear.
     */
    public function clear(Model $thread, User $user): ?ChatClear
    {
        return DB::transaction(function () use ($thread, $user) {
            $ids = $this->visibleItemsQuery($thread, $user)->pluck('id');

            if ($ids->isEmpty()) {
                return null;
            }

            $clear = ChatClear::create([
                'chat_type' => $this->chatTypeFor($thread),
                'thread_type' => $thread::class,
                'thread_id' => (string) $thread->getKey(),
                'cleared_by' => $user->id,
                'message_count' => $ids->count(),
            ]);

            $this->itemsQuery($thread::class)->whereKey($ids)->update([
                'cleared_at' => now(),
                'chat_clear_id' => $clear->id,
            ]);

            if ($thread instanceof Conversation) {
                $this->forgetMessageNotifications($thread, $ids->all());
            }

            activity()->causedBy($user)->performedOn($clear)
                ->withProperties(['chat_type' => $clear->chat_type, 'thread_type' => $clear->thread_type, 'thread_id' => $clear->thread_id, 'message_count' => $clear->message_count])
                ->log('Chat cleared');

            return $clear;
        });
    }

    /**
     * The bell-icon alerts for cleared messages carry a text preview, which
     * would otherwise keep showing what was just cleared. Those alerts are
     * transient pointers, not the record - the messages themselves stay in
     * the database - so they're simply dropped. Alerts created before
     * message_id was stored are matched by their conversation link.
     *
     * @param  array<int, int>  $messageIds
     */
    private function forgetMessageNotifications(Conversation $conversation, array $messageIds): void
    {
        $userIds = $conversation->participants()->pluck('user_id');
        $legacyUrl = route('chat.index', ['conversation' => $conversation->id]);

        DB::table('notifications')
            ->where('type', ChatMessageNotification::class)
            ->where('notifiable_type', User::class)
            ->whereIn('notifiable_id', $userIds)
            ->orderBy('created_at')
            ->get(['id', 'data'])
            ->filter(function ($row) use ($messageIds, $conversation, $legacyUrl) {
                $data = json_decode($row->data, true) ?: [];

                return isset($data['message_id'])
                    ? in_array((int) $data['message_id'], $messageIds, true)
                    : (($data['conversation_id'] ?? null) == $conversation->id || ($data['url'] ?? null) === $legacyUrl);
            })
            ->pluck('id')
            ->chunk(500)
            ->each(fn ($chunk) => DB::table('notifications')->whereIn('id', $chunk->all())->delete());
    }

    /**
     * Brings back every message one clear hid, in its original place.
     */
    public function restore(ChatClear $clear, User $user): int
    {
        return DB::transaction(function () use ($clear, $user) {
            $restored = $clear->clearedItems()->whereNotNull('cleared_at')->update(['cleared_at' => null]);

            $clear->update(['restored_at' => now(), 'restored_by' => $user->id]);

            activity()->causedBy($user)->performedOn($clear)
                ->withProperties(['message_count' => $restored])
                ->log('Cleared chat restored');

            return $restored;
        });
    }

    /**
     * Where to send an Admin who wants to see the thread in context.
     */
    public function threadUrl(ChatClear $clear): ?string
    {
        $thread = $clear->thread;

        return match (true) {
            $thread instanceof Ticket => route('tickets.show', $thread),
            $thread instanceof ApprovalRequest => $thread->workOrder ? route('work-orders.show', $thread->workOrder).'?tab=approvals' : null,
            $thread instanceof Conversation && $thread->type !== 'discussion' => route('chat.index', ['conversation' => $thread->id]),
            $thread instanceof Conversation => $this->discussionSubjectUrl($thread),
            default => null,
        };
    }

    public function threadLabel(ChatClear $clear): string
    {
        $thread = $clear->thread;

        return match (true) {
            $thread === null => 'Deleted record #'.$clear->thread_id,
            $thread instanceof Ticket => trim(($thread->ticket_no ?? 'Ticket').' - '.$thread->title, ' -'),
            $thread instanceof ApprovalRequest => trim(($thread->workOrder?->work_order_no ?? 'Work Order').' - '.($thread->approval_no ?? '').' '.($thread->title ?? 'Approval Request'), ' -'),
            $thread instanceof Conversation && $thread->type === 'group' => $thread->name ?: 'Group Chat',
            $thread instanceof Conversation && $thread->type === 'direct' => $thread->participants()->with('user')->get()->pluck('user.name')->filter()->join(' & ') ?: 'Direct Chat',
            $thread instanceof Conversation => $this->discussionSubjectLabel($thread),
            default => class_basename($clear->thread_type).' #'.$clear->thread_id,
        };
    }

    private function discussionSubjectUrl(Conversation $conversation): ?string
    {
        $subject = $conversation->subject;
        if (! $subject) {
            return null;
        }

        $route = match ($subject::class) {
            WorkOrder::class => 'work-orders.show',
            Client::class => 'clients.show',
            Enquiry::class => 'enquiries.show',
            Quotation::class => 'quotations.show',
            Site::class => 'sites.show',
            Task::class => 'tasks.show',
            Employee::class => 'employees.show',
            default => null,
        };

        return $route && Route::has($route) ? route($route, $subject) : null;
    }

    private function discussionSubjectLabel(Conversation $conversation): string
    {
        $subject = $conversation->subject;
        if (! $subject) {
            return 'Discussion on a deleted record';
        }

        $name = $subject->work_order_no ?? $subject->enquiry_no ?? $subject->quotation_no
            ?? $subject->name ?? $subject->title ?? ('#'.$subject->getKey());

        return class_basename($subject).' - '.$name;
    }

    private function isPortalUser(User $user): bool
    {
        return $user->can('client_portal.access') && $user->client() !== null;
    }
}
