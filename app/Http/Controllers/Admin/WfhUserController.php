<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserWfhGrant;
use App\Support\WfhAutoLogout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * User-wise WFH: enable WFH for one individual for N days (1 day, 2 days,
 * ...) without enabling it for their whole role. Role-wide WFH stays on
 * the WFH Auto-Logout settings page; both feed WfhAutoLogout::appliesTo().
 */
class WfhUserController extends Controller
{
    public const MAX_DAYS = 90;

    public function index(Request $request): View
    {
        $status = in_array($request->get('status'), ['active', 'upcoming', 'expired', 'revoked'], true) ? $request->get('status') : null;
        $today = UserWfhGrant::today();

        $grants = UserWfhGrant::query()
            ->with(['user.roles', 'grantedBy', 'revokedBy'])
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($status === 'active', fn ($q) => $q->active())
            ->when($status === 'upcoming', fn ($q) => $q->whereNull('revoked_at')->whereDate('start_date', '>', $today))
            ->when($status === 'expired', fn ($q) => $q->whereNull('revoked_at')->whereDate('end_date', '<', $today))
            ->when($status === 'revoked', fn ($q) => $q->whereNotNull('revoked_at'))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $users = User::where('is_active', true)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Client'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('admin.wfh-users.index', [
            'grants' => $grants,
            'users' => $users,
            'status' => $status,
            'today' => $today,
            'maxDays' => self::MAX_DAYS,
            'extraRoles' => WfhAutoLogout::extraRoles(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'start_date' => ['required', 'date', 'after_or_equal:'.Carbon::now(UserWfhGrant::TIMEZONE)->subDays(30)->toDateString()],
            'days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $user = User::findOrFail($data['user_id']);
        abort_if($user->hasRole('Client'), 422, 'WFH applies to staff accounts only.');

        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = $start->copy()->addDays($data['days'] - 1);

        $overlapping = $user->wfhGrants()
            ->whereNull('revoked_at')
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($overlapping) {
            return back()->withInput()->withErrors(['start_date' => "{$user->name} already has WFH covering part of these dates. Revoke that grant first or pick other dates."]);
        }

        UserWfhGrant::create([
            'user_id' => $user->id,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $data['days'],
            'remarks' => $data['remarks'] ?? null,
            'granted_by' => $request->user()->id,
        ]);

        $range = $data['days'] === 1
            ? $start->format('d M Y')
            : $start->format('d M Y').' to '.$end->format('d M Y');

        return redirect()->route('admin.wfh-users.index')->with('success', "WFH enabled for {$user->name} for {$data['days']} day(s): {$range}.");
    }

    public function revoke(Request $request, UserWfhGrant $grant): RedirectResponse
    {
        if (! $grant->revoked_at) {
            $grant->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id]);
        }

        return back()->with('success', "WFH revoked for {$grant->user?->name}.");
    }
}
