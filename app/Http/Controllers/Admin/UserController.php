<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\ExecutiveTeam;
use App\Models\User;
use App\Support\ErpUserProvisioner;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $result = ErpUserProvisioner::create($data, $request->user());

        $message = $result['restored']
            ? "Restored the previously deleted account for this email. Temporary password: {$result['password']}"
            : "User created. Temporary password: {$result['password']}";

        return redirect()->route('admin.users.index')->with('success', $message);
    }

    /**
     * @see ErpUserProvisioner::syncLinkedEmployeeRecord()
     */
    private function syncLinkedEmployeeRecord(User $user, array $data): void
    {
        ErpUserProvisioner::syncLinkedEmployeeRecord($user, $data);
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
