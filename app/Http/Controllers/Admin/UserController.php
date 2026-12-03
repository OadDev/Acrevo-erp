<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExecutiveTeam;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->with(['roles', 'department'])
            ->when($request->get('q'), fn ($q, $search) => $q->where(fn ($q2) => $q2
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create(): View
    {
        $roles = Role::where('name', '!=', 'Client')->orderBy('name')->get();
        $departments = Department::orderBy('name')->get();

        return view('admin.users.create', compact('roles', 'departments'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'designation' => ['nullable', 'string', 'max:150'],
            'role' => ['required', 'exists:roles,name', Rule::notIn(['Client'])],
        ], [
            'role.not_in' => 'Client accounts are created from the Client\'s page ("Generate Portal Access"), not here - that keeps the login linked to the right Client record.',
        ]);

        if (User::where('email', $data['email'])->exists()) {
            return back()->withInput()->withErrors(['email' => 'This email is already registered to an active account.']);
        }

        $password = Str::password(12);

        // The email column is unique at the database level with no exception for
        // soft-deleted rows, so a deleted user's email is otherwise stuck forever.
        // Restoring their old (trashed) row instead of inserting a fresh one is
        // what "delete then recreate this account" actually means to an admin.
        $trashed = User::onlyTrashed()->where('email', $data['email'])->first();

        if ($trashed) {
            $trashed->restore();
            $trashed->update($data + [
                'password' => Hash::make($password),
                'is_active' => true,
                'must_change_password' => true,
                'created_by' => $request->user()->id,
            ]);
            $trashed->syncRoles([$data['role']]);
            $this->syncLinkedEmployeeRecord($trashed, $data);

            return redirect()->route('admin.users.index')->with('success', "Restored the previously deleted account for this email. Temporary password: {$password}");
        }

        $user = User::create($data + [
            'password' => Hash::make($password),
            'is_active' => true,
            'must_change_password' => true,
            'created_by' => $request->user()->id,
        ]);

        $user->assignRole($data['role']);
        $this->syncLinkedEmployeeRecord($user, $data);

        return redirect()->route('admin.users.index')->with('success', "User created. Temporary password: {$password}");
    }

    /**
     * Marketing, Management, and Auditor get an Employee record purely so
     * Leave Request (LeaveRequestController::store(), which only checks
     * $user->employee - no permission of its own) has something to link
     * to - unrelated to HR > Attendance or My Attendance/My Payroll below,
     * so deliberately kept as its own narrow, explicit list rather than
     * folded into the permission check (which would also surface them in
     * HR's staff attendance list - never asked for, and a behavior change
     * this fix isn't making).
     */
    private const LEAVE_REQUEST_ONLY_LINKED_ROLES = ['Marketing', 'Management', 'Auditor'];

    /**
     * Whether a role needs its users linked to an Employee record - not
     * just Workers. The Worker list, Executive Team membership, and a
     * Worker's own attendance dashboard key off Employee::user_id via
     * assigned_work.view; HR > Attendance and My Attendance/My Payroll
     * need the same link for any role holding my_attendance.view or
     * my_payroll.view (Worker attendance is entered separately, via a
     * work order's M.Book, so assigned_work.view alone is enough there).
     *
     * Permission-based rather than hardcoded to specific role names, so a
     * newly created custom role granted one of these permissions gets an
     * Employee record synced automatically, the same as a default role.
     */
    private function roleNeedsLinkedEmployee(string $roleName): bool
    {
        if (in_array($roleName, self::LEAVE_REQUEST_ONLY_LINKED_ROLES, true)) {
            return true;
        }

        $role = Role::where('name', $roleName)->first();

        return $role && $role->hasAnyPermission(['assigned_work.view', 'my_attendance.view', 'my_payroll.view']);
    }

    /**
     * Keeps the linked Employee's basic details in sync on every save, for
     * any role that needs one (see roleNeedsLinkedEmployee()).
     */
    private function syncLinkedEmployeeRecord(User $user, array $data): void
    {
        if (! $this->roleNeedsLinkedEmployee($data['role'])) {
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
    }

    public function edit(User $user): View
    {
        $roles = Role::where('name', '!=', 'Client')->orderBy('name')->get();
        $departments = Department::orderBy('name')->get();
        $permissions = Permission::orderBy('name')->get()->groupBy(fn ($p) => explode('.', $p->name)[0]);
        $rolePermissionNames = $user->getPermissionsViaRoles()->pluck('name')->all();
        $directPermissionNames = $user->getDirectPermissions()->pluck('name')->all();

        return view('admin.users.edit', compact('user', 'roles', 'departments', 'permissions', 'rolePermissionNames', 'directPermissionNames'));
    }

    /**
     * Grants/revokes permissions on this specific user, on top of whatever
     * their role already grants - so Admin can tailor one person's access
     * (e.g. let a Site Coordinator also correct Ledger entries) without
     * creating a whole new role or reassigning them to Executive Team
     * Leader just to get that one extra permission.
     */
    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        $user->syncPermissions($data['permissions'] ?? []);

        return redirect()->route('admin.users.edit', $user)->with('success', 'Individual permissions updated.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'designation' => ['nullable', 'string', 'max:150'],
            'role' => ['required', 'exists:roles,name', Rule::notIn(['Client'])],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'role.not_in' => 'Client accounts are managed from the Client\'s page, not here.',
        ]);

        $user->update($data + ['is_active' => $request->boolean('is_active')]);
        $user->syncRoles([$data['role']]);
        $this->syncLinkedEmployeeRecord($user, $data);

        return redirect()->route('admin.users.index')->with('success', 'User updated.');
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, "You can't deactivate your own account.");

        $user->update(['is_active' => false]);

        return back()->with('success', 'User deactivated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, "You can't delete your own account.");

        if ($user->hasRole('Admin') && User::role('Admin')->count() <= 1) {
            return back()->withErrors(['user' => 'You cannot delete the last remaining Admin account.']);
        }

        if ($teamNames = ExecutiveTeam::where('team_leader_id', $user->id)->pluck('name')->join(', ')) {
            return back()->withErrors(['user' => "This user leads an executive team ({$teamNames}). Assign a new team leader first, then delete this account."]);
        }

        try {
            $user->delete();
        } catch (QueryException $e) {
            return back()->withErrors(['user' => 'This user created records (measurement books, ledger entries, etc.) that must exist first, so they can\'t be deleted. Deactivate the account instead.']);
        }

        return redirect()->route('admin.users.index')->with('success', 'User deleted.');
    }
}
