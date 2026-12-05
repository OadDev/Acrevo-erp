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

    /**
     * Roles whose attendance/payroll is tracked as "Employee Payroll" (HR >
     * Attendance) rather than "WO Workers Payroll" (a work order's M.Book).
     */
    public const STAFF_ROLES = ['Sales', 'HR', 'Finance', 'Executive Team Leader', 'QC Officer'];

    /**
     * Every role this ERP ships with, i.e. not a role an Admin created
     * afterwards from Roles & Permissions. scopeStaff() and
     * UserController::EMPLOYEE_LINKED_ROLES both use this to tell "a brand
     * new custom role" apart from "one of the named roles that was
     * deliberately kept out of Attendance/Payroll/Employee-linking" - a
     * role not in this list is always treated as staff/employee-linked by
     * default, since there's no prior deliberate decision to exclude it.
     */
    public const BUILT_IN_ROLES = [
        'Admin', 'Sales', 'Marketing', 'HR', 'Executive Team Leader', 'Worker',
        'QC Officer', 'Finance', 'Management', 'Legal', 'Auditor', 'Sub Contractor',
        'Client', 'Demo',
    ];

    protected $fillable = [
        'employee_code', 'user_id', 'name', 'phone', 'date_of_birth', 'email', 'designation',
        'qualification', 'experience_summary', 'department_id', 'skill_set', 'employment_type', 'joining_date',
        'relieving_date', 'status', 'is_wfh', 'salary_type', 'salary_amount', 'address',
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
            'is_wfh' => 'boolean',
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
     * Employees whose attendance belongs on the Employee Payroll: linked to
     * a User with one of the STAFF_ROLES (Sales, HR, Finance, Executive
     * Team Leader, QC Officer) - or, so a newly created custom role isn't
     * invisible here just because nobody could have named it in advance,
     * any role this ERP doesn't ship with. A built-in role deliberately
     * kept out of STAFF_ROLES (Worker, Marketing, Management, Auditor,
     * Legal, Sub Contractor, Client, Demo, Admin) stays out.
     */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereHas('user', fn ($q) => $q
            ->whereHas('roles', fn ($q2) => $q2->whereIn('name', self::STAFF_ROLES))
            ->orWhereHas('roles', fn ($q2) => $q2->whereNotIn('name', self::BUILT_IN_ROLES)));
    }

    /**
     * Who belongs on WO Workers Payroll: work order workers, minus anyone
     * holding one of the built-in staff roles (Sales, HR, Finance,
     * Executive Team Leader, QC Officer). An Executive Team Leader also
     * has assigned_work.view, which used to put their salary on the
     * Workers page too - but it's an employee salary, and Worker Payroll
     * access must never expose one. They stay on Employee Payroll.
     */
    public function scopeWorkerPayroll(Builder $query): Builder
    {
        return $query->workOrderWorkers()
            ->whereDoesntHave('user', fn ($q) => $q->whereHas('roles', fn ($q2) => $q2->whereIn('name', self::STAFF_ROLES)));
    }

    /**
     * Which payroll section(s) this person's salary belongs to - 'worker'
     * (WO Workers Payroll, worker_payroll.* permissions) and/or 'employee'
     * (Employee Payroll, employee_payroll.* permissions). Mirrors the two
     * pages' own scopes; anyone who isn't a WO worker is treated as
     * Employee Payroll, so a salary is never exposed to a Worker-Payroll-
     * only role just because it falls outside both lists.
     *
     * @return array<int, string>
     */
    public function payrollSections(): array
    {
        $isWorker = self::withTrashed()->workerPayroll()->whereKey($this->getKey())->exists();
        $isStaff = self::withTrashed()->staff()->whereKey($this->getKey())->exists();

        return array_values(array_filter([
            $isWorker ? 'worker' : null,
            (! $isWorker || $isStaff) ? 'employee' : null,
        ]));
    }

    /**
     * Whether $user holds $action (view/create/edit/delete/payment) for
     * this person's payroll section.
     */
    public function payrollAllows(User $user, string $action): bool
    {
        foreach ($this->payrollSections() as $section) {
            if ($user->can("{$section}_payroll.{$action}")) {
                return true;
            }
        }

        return false;
    }
}
