<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Notifications\Notification;

class ChatMessageNotification extends Notification
{
    public function __construct(
        public Message $message,
        public Conversation $conversation,
        public User $sender,
        public bool $mentioned = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** One unread notification per conversation - the latest message replaces older ones. */
    public function dedupeKey(): string
    {
        return 'chat-'.$this->conversation->id;
    }

    /**
     * A record's discussion (task, work order, ticket...) opens that
     * record; a direct/group chat opens the chat.
     *
     * @return array{0: string, 1: string}
     */
    private function target(): array
    {
        $subject = $this->conversation->type === 'discussion' ? $this->conversation->subject : null;

        return match (true) {
            $subject instanceof \App\Models\Task => ['task', route('tasks.show', $subject).'#discussion'],
            $subject instanceof \App\Models\WorkOrder => ['work_order', route('work-orders.show', ['workOrder' => $subject, 'tab' => 'discussion'])],
            $subject instanceof \App\Models\Ticket => ['work_order', route('tickets.show', $subject).'#discussion'],
            default => ['chat', route('chat.index', ['conversation' => $this->conversation->id])],
        };
    }

    public function toDatabase(object $notifiable): array
    {
        $preview = str($this->message->body ?: 'sent an attachment')->limit(80);
        [$category, $url] = $this->target();

        return [
            'category' => $category,
            'dedupe_key' => $this->dedupeKey(),
            'message' => $this->mentioned
                ? "{$this->sender->name} mentioned you: {$preview}"
                : "{$this->sender->name}: {$preview}",
            'url' => $url,
            'conversation_id' => $this->conversation->id,
            'message_id' => $this->message->id,
        ];
    }
}
