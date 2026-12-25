<?php

namespace App\Http\Controllers\WorkOrder;

use App\Http\Controllers\Controller;
use App\Models\DailyChecklist;
use App\Models\DailyChecklistItem;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DailyChecklistController extends Controller
{
    public function index(WorkOrder $workOrder): RedirectResponse
    {
        return redirect()->route('work-orders.show', $workOrder);
    }

    public function store(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $data = $request->validate([
            'executive_team_id' => [$workOrder->execution_way === 'way_2' ? 'nullable' : 'required', 'exists:executive_teams,id'],
            'date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:'.DailyChecklist::TITLE_MAX],
            'items' => ['required', 'array', 'min:1', 'max:'.DailyChecklist::MAX_ITEMS],
            'items.*.description' => ['required', 'string', 'max:'.DailyChecklistItem::DESCRIPTION_MAX],
        ], [
            'items.max' => 'You can add up to '.DailyChecklist::MAX_ITEMS.' checklist points at a time.',
            'items.*.description.max' => 'Checklist point :position is too long - the limit is '.number_format(DailyChecklistItem::DESCRIPTION_MAX).' characters.',
            'items.*.description.required' => 'Checklist point :position is empty.',
            'title.max' => 'The daily work name is too long - the limit is '.number_format(DailyChecklist::TITLE_MAX).' characters.',
        ]);

        $checklist = $workOrder->dailyChecklists()->create([
            'executive_team_id' => $data['executive_team_id'] ?? null,
            'date' => $data['date'],
            'title' => $data['title'],
            'created_by' => $request->user()->id,
        ]);

        collect($data['items'])->values()->each(fn ($item, $index) => $checklist->checklistItems()->create([
            'description' => $item['description'],
            // A checkbox omits itself entirely when unchecked, so its
            // absence here means "left as Optional", not "field missing".
            'upload_required' => $request->boolean("items.{$index}.upload_required"),
            'sort_order' => $index,
        ]));

        if ($workOrder->status === 'team_assigned') {
            $workOrder->transitionTo('in_progress', 'First daily work entry submitted.');
        }

        return back()->with('success', 'Daily work entry saved.');
    }

    public function update(Request $request, WorkOrder $workOrder, DailyChecklist $checklist): RedirectResponse
    {
        $this->authorizeAnyPermission('daily_checklist.edit');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:'.DailyChecklist::TITLE_MAX],
            'executive_team_id' => [$workOrder->execution_way === 'way_2' ? 'nullable' : 'required', 'exists:executive_teams,id'],
            'date' => ['required', 'date'],
        ]);

        $checklist->update($data);

        return back()->with('success', 'Daily work entry updated.');
    }

    public function destroy(WorkOrder $workOrder, DailyChecklist $checklist): RedirectResponse
    {
        $this->authorizeAnyPermission('daily_checklist.delete');

        $checklist->checklistItems()->delete();
        $checklist->delete();

        return back()->with('success', 'Daily work entry removed.');
    }
}
