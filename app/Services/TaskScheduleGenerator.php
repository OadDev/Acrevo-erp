<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskSchedule;
use App\Models\User;
use Carbon\Carbon;

class TaskScheduleGenerator
{
    /**
     * Lazily materializes today's due Calendar Task instances for a user,
     * since this app has no cron/scheduler running on the host - instances
     * are generated the moment the assignee (or a matching role holder)
     * next opens their Task list, one per schedule per period at most.
     */
    public function generateForUser(User $user): void
    {
        $today = Carbon::today();
        $roleNames = $user->roles->pluck('name');

        TaskSchedule::query()
            ->where('is_active', true)
            ->where(function ($query) use ($user, $roleNames) {
                $query->where('assigned_to_user_id', $user->id)
                    ->orWhereIn('assignee_role', $roleNames);
            })
            ->get()
            ->each(function (TaskSchedule $schedule) use ($user, $today) {
                $due = $schedule->dueDateFor($today);

                if (! $due) {
                    return;
                }

                $periodKey = $schedule->periodKeyFor($today);

                $exists = Task::where('task_schedule_id', $schedule->id)
                    ->where('assigned_to', $user->id)
                    ->where('period_key', $periodKey)
                    ->exists();

                if ($exists) {
                    return;
                }

                Task::create([
                    'task_schedule_id' => $schedule->id,
                    'assigned_by' => $schedule->created_by,
                    'assigned_to' => $user->id,
                    'verifier_id' => $schedule->verifier_user_id,
                    'title' => $schedule->title,
                    'description' => $schedule->description,
                    'due_date' => $due->toDateString(),
                    'status' => 'pending',
                    'period_key' => $periodKey,
                ]);
            });
    }

    /**
     * Brings a calendar task's existing instances in line with the schedule
     * after it is created or edited, so the Tasks list and filters show the
     * latest assignment straight away instead of waiting for each person to
     * open their Task list:
     *  - a still-pending instance whose person is no longer assigned (or
     *    the schedule was switched off) is removed;
     *  - the remaining pending instances take the new name, description
     *    and verifier (and are re-dated when the frequency/day changed);
     *  - everyone now assigned gets this period's instance if it is due.
     * Only the current period's instances change: submitted, verified and
     * retasked ones, and pending ones left over from earlier periods
     * (overdue - a record that the work was missed), are never touched.
     * $currentPeriodKey is the period key under the schedule as it was
     * before the edit, in case the frequency itself changed.
     */
    public function syncInstances(TaskSchedule $schedule, bool $timingChanged = false, ?string $currentPeriodKey = null): void
    {
        $today = Carbon::today();
        $currentPeriodKey ??= $schedule->periodKeyFor($today);

        $targets = $schedule->is_active ? $this->targetUsers($schedule) : collect();
        $targetIds = $targets->pluck('id')->map(fn ($id) => (string) $id)->all();

        $pending = $schedule->tasks()
            ->where('status', 'pending')
            ->where(fn ($q) => $q->where('period_key', $currentPeriodKey)->orWhereDate('due_date', '>=', $today))
            ->get();

        foreach ($pending as $task) {
            if (! in_array((string) $task->assigned_to, $targetIds, true) || $timingChanged) {
                $task->delete();

                continue;
            }

            $task->update([
                'title' => $schedule->title,
                'description' => $schedule->description,
                'verifier_id' => $schedule->verifier_user_id,
            ]);
        }

        $targets->each(fn (User $user) => $this->generateForUser($user));
    }

    /** Every active staff member this schedule currently assigns. */
    private function targetUsers(TaskSchedule $schedule)
    {
        $query = User::query()->where('is_active', true)->with('roles');

        if ($schedule->assigned_to_user_id) {
            return $query->whereKey($schedule->assigned_to_user_id)->get();
        }

        if ($schedule->assignee_role) {
            return $query->role($schedule->assignee_role)->get();
        }

        return collect();
    }
}
