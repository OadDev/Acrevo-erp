<?php

namespace App\Models;

use App\Models\Concerns\HasSequenceNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Employee extends Model implements HasMedia
{
    use HasFactory, HasSequenceNumber, InteractsWithMedia, SoftDeletes, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    protected $sequencePrefix = 'EMP';

    protected $sequenceColumn = 'employee_code';

    protected $fillable = [
        'employee_code', 'user_id', 'name', 'phone', 'date_of_birth', 'email', 'designation',
        'qualification', 'experience_summary', 'department_id', 'skill_set', 'employment_type', 'joining_date',
        'relieving_date', 'status', 'salary_type', 'salary_amount', 'address',
        'emergency_contact_name', 'emergency_contact_phone', 'exit_notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'skill_set' => 'array',
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'relieving_date' => 'date',
            'salary_amount' => 'decimal:2',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents');
        $this->addMediaCollection('id_card');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    public function salaryAdvances(): HasMany
    {
        return $this->hasMany(SalaryAdvance::class);
    }

    public function benefits(): HasMany
    {
        return $this->hasMany(EmployeeBenefit::class);
    }

    public function executiveTeamMemberships(): HasMany
    {
        return $this->hasMany(ExecutiveTeamMember::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * Employees whose attendance belongs on the WO Workers Payroll: an
     * unregistered worker (no login) or one linked to a User holding
     * assigned_work.view. Mirrors the Executive Team member eligibility
     * rule (ExecutiveTeamController), which is also permission-based rather
     * than hardcoded to the Worker role.
     */
    public function scopeWorkOrderWorkers(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($q2) => $q2->permission('assigned_work.view')));
    }

    /**
     * Employees whose attendance belongs on HR's Attendance screen and the
     * Employee Payroll: linked to a User holding my_attendance.view or
     * my_payroll.view - permission-based rather than hardcoded to specific
     * role names (Sales, HR, Finance, Executive Team Leader, QC Officer
     * previously), so a custom role granted either permission is tracked
     * here too.
     *
     * Worker is the one deliberate exception: it also holds
     * my_attendance.view/my_payroll.view (so a Worker sees their own
     * attendance/payroll self-service pages, same as any other role), but
     * a Worker's attendance is entered exclusively via a work order's
     * Measurement Book, never through this staff list - including Worker
     * here would let HR double-enter/overwrite that Measurement-Book-
     * sourced attendance from this unrelated screen.
     */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereHas('user', fn ($q) => $q->permission(['my_attendance.view', 'my_payroll.view'])
            ->whereDoesntHave('roles', fn ($r) => $r->where('name', 'Worker')));
    }
}
