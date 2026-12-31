<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\AppNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Sends ERP in-app notifications to the users concerned with a record.
 *
 *  - Never to the person who made the change, to inactive users or to
 *    client-portal logins (they have their own portal).
 *  - Only to users holding the App Notification permission
 *    (notifications.receive) - also enforced for every notification in
 *    AppServiceProvider, so the older notification types follow it too.
 *  - A dedupe key makes a newer notification replace an older unread one
 *    for the same thing (e.g. several progress updates on one task show
 *    up once), so the bell doesn't fill with duplicates.
 *  - Only fires for changes made by a signed-in user; background jobs,
 *    seeders and the demo provisioner stay silent.
 */
class AppNotifier
{
    public const CATEGORIES = ['task' => 'Task', 'chat' => 'Chat', 'work_order' => 'Work Order'];

    /**
     * @param  iterable<User|int|null>  $recipients
     */
    public function send(iterable $recipients, string $category, string $message, string $url, ?string $dedupeKey = null): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User) {
            return;
        }

        $ids = collect($recipients)
            ->map(fn ($r) => $r instanceof User ? $r->id : $r)
            ->filter()
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) $actor->id)
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        $users = User::whereIn('id', $ids)
            ->where('is_active', true)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Client'))
            ->get();

        foreach ($users as $user) {
            $user->notify(new AppNotification($category, $message, $url, $dedupeKey, $actor->name));
        }
    }

    /**
     * People concerned with a work order: whoever created it, the leaders
     * of its currently assigned executive teams and its currently assigned
     * sub-contractors.
     *
     * @return Collection<int, int>
     */
    public function workOrderStakeholders(?WorkOrder $workOrder): Collection
    {
        if (! $workOrder) {
            return collect();
        }

        return collect([$workOrder->created_by])
            ->merge($workOrder->executiveTeams()->whereNull('unassigned_at')->with('executiveTeam')->get()->pluck('executiveTeam.team_leader_id'))
            ->merge($workOrder->subContractors()->whereNull('unassigned_at')->pluck('user_id'))
            ->filter()
            ->unique()
            ->values();
    }
}
