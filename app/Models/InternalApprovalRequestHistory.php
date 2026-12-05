<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step in an Internal Approval Request's trail: a submission,
 * resubmission, decision or removal - with the title/description as they
 * stood for that round, so resubmitting never erases what came before.
 */
class InternalApprovalRequestHistory extends Model
{
    public const ACTION_LABELS = [
        'submitted' => 'Submitted',
        'resubmitted' => 'Resubmitted',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'modification_requested' => 'Modification Requested',
        'attachments_added' => 'Attachments Added',
        'removed' => 'Removed',
    ];

    protected $fillable = ['internal_approval_request_id', 'round', 'action', 'status', 'title', 'description', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['round' => 'integer'];
    }

    public function internalApprovalRequest(): BelongsTo
    {
        return $this->belongsTo(InternalApprovalRequest::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? ucwords(str_replace('_', ' ', $this->action));
    }
}
