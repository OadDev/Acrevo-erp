<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\ErpUserProvisioner;
use Illuminate\Console\Command;

/**
 * ErpUserProvisioner::syncLinkedEmployeeRecord() links a User to an
 * Employee record whenever their role qualifies (a custom role, or one
 * of EMPLOYEE_LINKED_ROLES) - but only when that user is created or
 * edited through Admin > Users (or the Candidate hiring flow). A user
 * whose role was assigned, or whose role became a qualifying one, before
 * that logic existed - or without ever going through that flow - is
 * left with no linked Employee record, which is what keeps them
 * invisible to HR > Attendance and hides their own My Attendance/My
 * Payroll menu links (both key off $user->employee being non-null).
 * This finds and fixes every such user, once, using the exact same
 * eligibility rule as the live code path.
 */
class BackfillEmployeeLinks extends Command
{
    protected $signature = 'users:backfill-employee-links';

    protected $description = 'Link an Employee record for any existing user whose role qualifies but has none yet';

    public function handle(): int
    {
        $linked = 0;

        User::whereDoesntHave('employee')->get()->each(function (User $user) use (&$linked) {
            $roleName = $user->getRoleNames()->first();

            if (! $roleName) {
                return;
            }

            // syncLinkedEmployeeRecord() itself decides eligibility from
            // 'role' (EMPLOYEE_LINKED_ROLES, or any role outside
            // Employee::BUILT_IN_ROLES) and is a no-op otherwise.
            ErpUserProvisioner::syncLinkedEmployeeRecord($user, [
                'role' => $roleName,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'designation' => $user->designation,
                'department_id' => $user->department_id,
            ]);

            if ($user->employee) {
                $linked++;
            }
        });

        $this->info("Linked an Employee record for {$linked} user(s).");

        return self::SUCCESS;
    }
}
