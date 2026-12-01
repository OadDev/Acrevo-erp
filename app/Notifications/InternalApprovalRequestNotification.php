<?php

namespace App\Notifications;

use App\Models\InternalApprovalRequest;
use Illuminate\Notifications\Notification;

class InternalApprovalRequestNotification extends Notification
{
    public function __construct(public InternalApprovalRequest $request, public string $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'message' => $this->message,
            'url' => route('internal-approval-requests.index'),
            'internal_approval_request_id' => $this->request->id,
        ];
    }
}
