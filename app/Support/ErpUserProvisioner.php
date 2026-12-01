<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Shared by Admin > Users and the Candidate hiring flow (Hire as ERP
 * User), so a new login is created the same way regardless of where it
 * started: a temporary password, must_change_password on first login,
 * the chosen role assigned, and a linked Employee record kept in sync
 * for any role that needs one.
 */
class ErpUserProvisioner
{
    /**
     * Roles the HR module tracks via an Employee record - not just Workers.
     * The Worker list, Executive Team membership, and a Worker's own
     * attendance dashboard key off Employee::user_id for the Worker role;
     * HR > Attendance needs the same link for Sales/HR/Finance/Executive
     * Team Leader/QC Officer, since that's who staff attendance is for
     * (Worker attendance is entered separately, via a work order's M.Book).
     *
     * Marketing, Management, and Auditor are added on top of
     * Employee::STAFF_ROLES deliberately, not by widening STAFF_ROLES
     * itself: they need an Employee record so Leave Request
     * (LeaveRequestController::store()) has something to link to, but
     * STAFF_ROLES also drives HR Attendance and the staff Payroll scope -
     * pulling those three roles into either was never asked for and would
     * change their workflow.
     */
    public const EMPLOYEE_LINKED_ROLES = ['Worker', 'Marketing', 'Management', 'Auditor', ...Employee::STAFF_ROLES];

    /**
     * Creates a new ERP user with a temporary password (or restores a
     * previously deleted account with the same email), assigns the given
     * role, and syncs a linked Employee record where that role needs one.
     * $data only needs the User-relevant keys (name/email/phone/
     * department_id/designation/role) - any extra keys (e.g. a
     * Candidate's qualification/experience_summary) are simply ignored.
     *
     * @return array{user: User, password: string, restored: bool}
     */
    public static function create(array $data, User $creator): array
    {
        $password = Str::password(12);

        // The email column is unique at the database level with no exception
        // for soft-deleted rows, so a deleted user's email is otherwise stuck
        // forever - restoring their old (trashed) row instead of inserting a
        // fresh one is what "create this account again" actually means.
        $trashed = User::onlyTrashed()->where('email', $data['email'])->first();

        if ($trashed) {
            $trashed->restore();
            $trashed->update($data + [
                'password' => Hash::make($password),
                'is_active' => true,
                'must_change_password' => true,
                'created_by' => $creator->id,
            ]);
            $trashed->syncRoles([$data['role']]);
            self::syncLinkedEmployeeRecord($trashed, $data);

            return ['user' => $trashed, 'password' => $password, 'restored' => true];
        }

        $user = User::create($data + [
            'password' => Hash::make($password),
            'is_active' => true,
            'must_change_password' => true,
            'created_by' => $creator->id,
        ]);

        $user->assignRole($data['role']);
        self::syncLinkedEmployeeRecord($user, $data);

        return ['user' => $user, 'password' => $password, 'restored' => false];
    }

    /**
     * Keeps the linked Employee's basic details in sync, for any role in
     * EMPLOYEE_LINKED_ROLES - or any custom role an Admin has since
     * created (anything not in Employee::BUILT_IN_ROLES), so a freshly
     * created role isn't invisible to HR > Attendance/Payroll just
     * because nobody could have named it in this list in advance. A
     * named built-in role deliberately left out of EMPLOYEE_LINKED_ROLES
     * (Admin, Legal, Sub Contractor, Client, Demo) stays out.
     */
    public static function syncLinkedEmployeeRecord(User $user, array $data): void
    {
        $isKnownLinkedRole = in_array($data['role'], self::EMPLOYEE_LINKED_ROLES, true);
        $isCustomRole = ! in_array($data['role'], Employee::BUILT_IN_ROLES, true);

        if (! $isKnownLinkedRole && ! $isCustomRole) {
            return;
        }

        $employee = $user->employee ?: new Employee(['user_id' => $user->id, 'status' => 'active', 'created_by' => $user->created_by]);

        $employee->fill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'],
            'designation' => $data['designation'] ?? null,
            'department_id' => $data['department_id'] ?? null,
        ])->save();

        // $user->employee may have already been accessed (and cached as
        // null) above, before this Employee existed - keep the relation
        // in sync on this same instance so a caller reading $user->employee
        // right after this call sees it, instead of the stale cached null.
        $user->setRelation('employee', $employee);
    }
}
