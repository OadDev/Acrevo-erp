<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Attendance extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    protected $fillable = ['employee_id', 'work_order_id', 'date', 'status', 'work_details', 'check_in', 'check_out', 'break_minutes', 'hours_worked', 'salary', 'advance', 'remarks', 'marked_by'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'salary' => 'decimal:2',
            'advance' => 'decimal:2',
        ];
    }

    /**
     * How much of a working day each status counts as. A worker can be
     * split across work orders on the same date (Half Day + Half Day), but
     * all of a date's entries together may never add up to more than one
     * full day.
     */
    public const DAY_VALUE = ['present' => 1.0, 'half_day' => 0.5, 'absent' => 0.0, 'leave' => 0.0];

    public const STATUS_LABELS = ['present' => 'Present', 'half_day' => 'Half Day', 'absent' => 'Absent', 'leave' => 'Leave'];

    public function dayValue(): float
    {
        return self::DAY_VALUE[$this->status] ?? 0.0;
    }

    /**
     * Throws a validation error (on $field) when giving $employeeId the
     * $status entry on $date would take that date past one full day,
     * counting every other entry the worker already has that day.
     */
    public static function assertFitsInDay(int $employeeId, string $date, string $status, ?int $exceptId = null, string $field = 'status'): void
    {
        $others = static::where('employee_id', $employeeId)
            ->whereDate('date', $date)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->with('workOrder')
            ->get();

        $used = $others->sum(fn (self $a) => $a->dayValue());
        $adding = self::DAY_VALUE[$status] ?? 0.0;

        if ($adding > 0 && $used + $adding > 1.0) {
            $where = $others->filter(fn (self $a) => $a->dayValue() > 0)
                ->map(fn (self $a) => (self::STATUS_LABELS[$a->status] ?? $a->status).' on '.($a->workOrder?->work_order_no ?? 'HR Attendance'))
                ->join(', ');

            throw \Illuminate\Validation\ValidationException::withMessages([
                $field => 'This worker already has '.self::formatDays($used).' day recorded on '.\Carbon\Carbon::parse($date)->format('d M Y')." ({$where}). Total attendance for a day can't be more than 1 full day - mark this one as Half Day or adjust the other entry.",
            ]);
        }
    }

    /**
     * Consolidated days worked for a set of entries: each date counts its
     * entries' day values together (Half Day on two WOs = 1 day), capped
     * at one full day per date.
     */
    public static function daysWorked(iterable $records): float
    {
        return (float) collect($records)
            ->groupBy(fn (self $a) => $a->employee_id.'|'.$a->date->format('Y-m-d'))
            ->sum(fn ($day) => min(1.0, $day->sum(fn (self $a) => $a->dayValue())));
    }

    public static function formatDays(float $days): string
    {
        return rtrim(rtrim(number_format($days, 1), '0'), '.') ?: '0';
    }

    public function employee(): BelongsTo
    {
        // withTrashed() so a permanently removed worker's historical
        // entries still show their name instead of crashing on null.
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
