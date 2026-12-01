<?php

namespace App\Notifications;

use App\Models\PaymentApprovalRequest;
use Illuminate\Notifications\Notification;

class PaymentApprovalRequestNotification extends Notification
{
    public function __construct(public PaymentApprovalRequest $request, public string $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'message' => $this->message,
            'url' => route('payment-approval-requests.index'),
            'payment_approval_request_id' => $this->request->id,
        ];
    }
}
