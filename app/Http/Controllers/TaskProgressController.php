<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskProgressUpdate;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;

/**
 * Daily progress on a Common or Calendar Task.
 *
 *  - The assignee (or an Admin) posts updates: a percentage, remarks and
 *    optional photo/document evidence. Every update is a new dated row;
 *    nothing earlier is overwritten.
 *  - The first update moves the task to Initiated, later ones to In
 *    Progress; "On Hold" can be chosen with a reason. Only 100% makes it
 *    Completed - and that is what sends it to the verifier, exactly like
 *    the old "Mark Completed" did.
 *  - Correcting or removing a submitted update needs tasks.progress_manage.
 */
class TaskProgressController extends Controller
{
    public const MAX_EVIDENCE = 10;

    public function store(Request $request, Task $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($task->assigned_to === $user->id || $user->hasRole('Admin'), 403, 'Only the assigned user can update this task\'s progress.');

        $data = $request->validate([
            'percent' => ['required', 'integer', 'min:0', 'max:100'],
            'on_hold' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'required_if:on_hold,1', 'string', 'max:2000'],
            'evidence' => ['nullable', 'array', 'max:'.self::MAX_EVIDENCE],
            'evidence.*' => ['file', 'max:51200'],
        ], [
            'remarks.required_if' => 'Please give a reason for putting the task on hold.',
            'evidence.max' => 'You can attach up to '.self::MAX_EVIDENCE.' files per update.',
            'evidence.*.max' => 'Each evidence file can be up to 50 MB.',
        ]);

        $this->record($task, $user, (int) $data['percent'], $request->boolean('on_hold'), $data['remarks'] ?? null, $request->file('evidence', []));

        return back()->with('success', $task->fresh()->progress_status === 'completed'
            ? 'Progress updated to 100% - the task is marked Completed and sent for verification.'
            : "Progress updated to {$data['percent']}%.");
    }

    /**
     * Shared with TaskController@complete (the older "Mark Completed"
     * action), which now records a 100% update.
     *
     * @param  UploadedFile[]  $files
     */
    public function record(Task $task, User $user, int $percent, bool $onHold, ?string $remarks, array $files = []): TaskProgressUpdate
    {
        abort_unless($task->acceptsProgress(), 422, 'This task has already been '.($task->status === 'retasked' ? 'retasked' : 'submitted').' - progress can no longer be updated.');

        if ($percent < $task->progress_percent && ! $user->can('tasks.progress_manage')) {
            throw ValidationException::withMessages(['percent' => "Progress can't go below the last recorded {$task->progress_percent}%."]);
        }

        $status = match (true) {
            $percent >= 100 => 'completed',
            $onHold => 'on_hold',
            $task->initiated_at === null => 'initiated',
            default => 'in_progress',
        };

        try {
            return DB::transaction(function () use ($task, $user, $percent, $status, $remarks, $files) {
                $update = $task->progressUpdates()->create([
                    'user_id' => $user->id,
                    'percent' => $percent,
                    'status' => $status,
                    'remarks' => $remarks,
                ]);

                foreach ($files as $file) {
                    $update->addMedia($file)->toMediaCollection('evidence');
                }

                $now = now();
                $task->fill([
                    'progress_percent' => $percent,
                    'progress_status' => $status,
                    'progress_updated_at' => $now,
                    'initiated_at' => $task->initiated_at ?? $now,
                ]);

                if ($status === 'completed') {
                    $task->fill([
                        'status' => 'submitted',
                        'completed_at' => $now,
                        'completion_notes' => $remarks ?: 'Progress reached 100%.',
                    ]);
                }

                $task->save();

                return $update;
            });
        } catch (FileIsTooBig) {
            throw ValidationException::withMessages(['evidence' => 'One of the files is too large (max 50 MB).']);
        }
    }

    public function update(Request $request, Task $task, TaskProgressUpdate $progress): RedirectResponse
    {
        $this->authorizeManage($request, $task, $progress);

        $data = $request->validate([
            'percent' => ['required', 'integer', 'min:0', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $percent = (int) $data['percent'];
        $progress->update([
            'percent' => $percent,
            'remarks' => $data['remarks'] ?? null,
            'status' => $percent >= 100 ? 'completed' : ($progress->status === 'completed' ? 'in_progress' : $progress->status),
            'edited_by' => $request->user()->id,
            'edited_at' => now(),
        ]);

        $this->resync($task);

        return back()->with('success', 'Progress record corrected.');
    }

    public function destroy(Request $request, Task $task, TaskProgressUpdate $progress): RedirectResponse
    {
        $this->authorizeManage($request, $task, $progress);

        $progress->update(['edited_by' => $request->user()->id, 'edited_at' => now()]);
        $progress->delete();

        $this->resync($task);

        return back()->with('success', 'Progress record removed.');
    }

    private function authorizeManage(Request $request, Task $task, TaskProgressUpdate $progress): void
    {
        abort_unless($request->user()->can('tasks.progress_manage'), 403, 'You do not have permission to modify submitted progress records.');
        abort_unless($progress->task_id === $task->id, 404);
        abort_if($task->status === 'verified', 422, 'This task is already verified - its progress history is locked.');
    }

    /**
     * After a correction, the task follows its latest remaining update. If
     * that is no longer 100%, a task that was waiting for verification
     * goes back to the assignee.
     */
    private function resync(Task $task): void
    {
        $latest = $task->progressUpdates()->first();
        $first = $task->progressUpdates()->reorder()->oldest()->first();

        $task->fill([
            'progress_percent' => $latest?->percent ?? 0,
            'progress_status' => $latest?->status ?? 'not_started',
            'progress_updated_at' => $latest?->created_at,
            'initiated_at' => $first?->created_at,
        ]);

        if ($task->status === 'submitted' && ($latest?->percent ?? 0) < 100) {
            $task->fill(['status' => 'pending', 'completed_at' => null]);
        } elseif ($task->status === 'pending' && ($latest?->percent ?? 0) >= 100) {
            $task->fill(['status' => 'submitted', 'completed_at' => $latest->created_at, 'completion_notes' => $latest->remarks ?: 'Progress reached 100%.']);
        }

        $task->save();
    }
}
