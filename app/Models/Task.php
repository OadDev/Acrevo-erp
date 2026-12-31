<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Task extends Model implements HasMedia
{
    use InteractsWithMedia, LogsActivity;

    /**
     * Work stage, separate from the verification workflow in `status`
     * (pending -> submitted -> verified / retasked). Completed is only
     * ever reached by progress hitting 100%, which also submits the task
     * to its verifier.
     */
    public const PROGRESS_STATUSES = [
        'not_started' => 'Not Started',
        'initiated' => 'Initiated',
        'in_progress' => 'In Progress',
        'on_hold' => 'On Hold',
        'completed' => 'Completed',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    protected $fillable = [
        'task_schedule_id', 'assigned_by', 'assigned_to', 'verifier_id',
        'title', 'description', 'due_date', 'status',
        'progress_status', 'progress_percent', 'initiated_at', 'progress_updated_at',
        'completed_at', 'completion_notes', 'delay_reason', 'delay_reported_at',
        'verified_at', 'verified_by', 'retask_note', 'parent_task_id', 'period_key',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'delay_reported_at' => 'datetime',
            'verified_at' => 'datetime',
            'initiated_at' => 'datetime',
            'progress_updated_at' => 'datetime',
            'progress_percent' => 'integer',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('proof');
        $this->addMediaCollection('attachments');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TaskSchedule::class, 'task_schedule_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_task_id');
    }

    public function retasks(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_task_id');
    }

    public function progressUpdates(): HasMany
    {
        return $this->hasMany(TaskProgressUpdate::class)->latest()->latest('id');
    }

    public function progressLabel(): string
    {
        return self::PROGRESS_STATUSES[$this->progress_status] ?? 'Not Started';
    }

    /** Assignee can still post progress (not yet sent for verification). */
    public function acceptsProgress(): bool
    {
        return $this->status === 'pending';
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending' && $this->due_date->isPast();
    }
}
