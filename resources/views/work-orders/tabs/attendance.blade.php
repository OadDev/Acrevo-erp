@php
    $attendanceWorkers = $workOrder->attendances->pluck('employee')->filter()->unique('id')->sortBy('name');
    $filteredAttendances = $workOrder->attendances
        ->when(request('att_worker_id'), fn ($c) => $c->filter(fn ($a) => (string) $a->employee_id === request('att_worker_id')))
        ->when(request('att_from'), fn ($c) => $c->filter(fn ($a) => $a->date->format('Y-m-d') >= request('att_from')))
        ->when(request('att_to'), fn ($c) => $c->filter(fn ($a) => $a->date->format('Y-m-d') <= request('att_to')));
    // Same worker's entries on other work orders for the same dates, so a
    // split day (Half Day here + Half Day elsewhere) is visible here.
    $otherWoEntries = $filteredAttendances->isEmpty() ? collect() : \App\Models\Attendance::query()
        ->whereIn('employee_id', $filteredAttendances->pluck('employee_id')->unique())
        ->whereDate('date', '>=', $filteredAttendances->min('date')->format('Y-m-d'))
        ->whereDate('date', '<=', $filteredAttendances->max('date')->format('Y-m-d'))
        ->where(fn ($q) => $q->where('work_order_id', '!=', $workOrder->id)->orWhereNull('work_order_id'))
        ->with('workOrder')
        ->get()
        ->groupBy(fn ($a) => $a->employee_id.'|'.$a->date->format('Y-m-d'));
@endphp
<x-card :padded="false" x-data="{ editAttendance: null }">
    <div class="p-4">
        <h3 class="text-sm font-semibold text-gray-500">Worker Attendance</h3>
        <p class="mt-1 text-xs text-gray-400">Kept separate from the Measurement Book, full width, so there's enough room to enter and review attendance details.</p>
    </div>

    <form method="GET" action="{{ route('work-orders.show', $workOrder) }}#attendance" class="grid grid-cols-2 gap-2 border-t border-gray-100 p-4 dark:border-gray-800 sm:grid-cols-5">
        <input type="hidden" name="tab" value="attendance">
        <x-select-input name="att_worker_id" class="text-sm">
            <option value="">All Workers</option>
            @foreach ($attendanceWorkers as $worker)
                <option value="{{ $worker->id }}" @selected(request('att_worker_id') == $worker->id)>{{ $worker->name }}</option>
            @endforeach
        </x-select-input>
        <x-text-input type="date" name="att_from" value="{{ request('att_from') }}" placeholder="From" class="text-sm" />
        <x-text-input type="date" name="att_to" value="{{ request('att_to') }}" placeholder="To" class="text-sm" />
        <x-primary-button class="justify-center">Filter</x-primary-button>
        <a href="{{ route('work-orders.attendance.pdf', array_filter([
            'workOrder' => $workOrder,
            'employee_id' => request('att_worker_id'),
            'from' => request('att_from'),
            'to' => request('att_to'),
        ])) }}" class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500" title="{{ request('att_worker_id') ? 'Download this worker\'s attendance as PDF' : 'Download every worker\'s attendance for this filter as PDF' }}">
            <x-icon name="download" class="h-4 w-4" /> PDF
        </a>
    </form>
    <p class="px-4 pb-3 text-xs text-gray-400">
        Leave "All Workers" selected and set a From/To range to download every worker's attendance for that period in one PDF - handy for handing out alongside weekly salary.
    </p>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-100 text-xs dark:divide-gray-800">
            <thead>
                <tr class="text-left text-gray-400">
                    <th class="px-4 py-2">Worker</th>
                    <th class="px-4 py-2">Date</th>
                    <th class="px-4 py-2">Status</th>
                    <th class="px-4 py-2">In</th>
                    <th class="px-4 py-2">Out</th>
                    <th class="px-4 py-2">Break</th>
                    <th class="px-4 py-2">Hours</th>
                    <th class="px-4 py-2 text-right">Salary</th>
                    <th class="px-4 py-2 text-right">Advance</th>
                    <th class="px-4 py-2">Remarks</th>
                    @canany(['wo_attendance.edit', 'wo_attendance.delete'])
                        <th class="px-4 py-2">Actions</th>
                    @endcanany
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($filteredAttendances as $attendance)
                    <tr>
                        <td class="px-4 py-2">{{ $attendance->employee?->name }}</td>
                        <td class="px-4 py-2">{{ $attendance->date->format('d M') }}</td>
                        <td class="px-4 py-2">
                            <x-badge :status="$attendance->status" />
                            @foreach ($otherWoEntries->get($attendance->employee_id.'|'.$attendance->date->format('Y-m-d'), collect()) as $other)
                                <div class="mt-1 whitespace-nowrap text-[11px] text-gray-400" data-split-day>+ {{ \App\Models\Attendance::STATUS_LABELS[$other->status] ?? $other->status }} on {{ $other->workOrder?->work_order_no ?? 'HR Attendance' }}</div>
                            @endforeach
                        </td>
                        <td class="px-4 py-2">{{ $attendance->check_in ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $attendance->check_out ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $attendance->break_minutes ? $attendance->break_minutes.' min' : '—' }}</td>
                        <td class="px-4 py-2">{{ $attendance->hours_worked ?? '—' }}</td>
                        <td class="px-4 py-2 text-right">{{ $attendance->salary ? '₹'.number_format($attendance->salary, 2) : '—' }}</td>
                        <td class="px-4 py-2 text-right">{{ $attendance->advance ? '₹'.number_format($attendance->advance, 2) : '—' }}</td>
                        <td class="px-4 py-2">{{ $attendance->remarks ?? '—' }}</td>
                        @canany(['wo_attendance.edit', 'wo_attendance.delete'])
                            <td class="whitespace-nowrap px-4 py-2">
                                @can('wo_attendance.edit')
                                    <button type="button" @click="editAttendance === {{ $attendance->id }} ? editAttendance = null : editAttendance = {{ $attendance->id }}" class="font-medium text-indigo-600 hover:underline">Edit</button>
                                @endcan
                                @can('wo_attendance.delete')
                                    <form method="POST" action="{{ route('work-orders.attendance.destroy', [$workOrder, $attendance]) }}" onsubmit="return confirm('Remove this attendance entry?')" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button class="ml-2 font-medium text-rose-600 hover:underline">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        @endcanany
                    </tr>
                    @can('wo_attendance.edit')
                        <tr x-show="editAttendance === {{ $attendance->id }}" x-cloak>
                            <td colspan="11" class="bg-gray-50 px-4 py-2 dark:bg-gray-900">
                                <form method="POST" action="{{ route('work-orders.attendance.update', [$workOrder, $attendance]) }}" class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    @csrf
                                    @method('PUT')
                                    <x-text-input type="date" name="date" value="{{ $attendance->date->format('Y-m-d') }}" class="text-xs" required />
                                    <x-select-input name="status" class="text-xs">
                                        <option value="present" @selected($attendance->status === 'present')>Present</option>
                                        <option value="half_day" @selected($attendance->status === 'half_day')>Half Day</option>
                                        <option value="absent" @selected($attendance->status === 'absent')>Absent</option>
                                        <option value="leave" @selected($attendance->status === 'leave')>Leave</option>
                                    </x-select-input>
                                    <x-text-input type="time" name="check_in" value="{{ $attendance->check_in }}" class="text-xs" />
                                    <x-text-input type="time" name="check_out" value="{{ $attendance->check_out }}" class="text-xs" />
                                    <x-text-input type="number" min="0" name="break_minutes" value="{{ $attendance->break_minutes }}" placeholder="Break (mins)" class="text-xs" />
                                    <x-text-input type="number" step="0.01" name="salary" value="{{ $attendance->salary }}" placeholder="Salary" class="text-xs" />
                                    <x-text-input type="number" step="0.01" name="advance" value="{{ $attendance->advance }}" placeholder="Advance" class="text-xs" />
                                    <x-text-input type="text" name="remarks" value="{{ $attendance->remarks }}" placeholder="Remarks" class="col-span-2 text-xs" />
                                    <button class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Save</button>
                                </form>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="11" class="px-4 py-6 text-center text-gray-400">{{ request()->hasAny(['att_worker_id', 'att_from', 'att_to']) ? 'No attendance matches this filter.' : 'No attendance recorded yet.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @can('wo_attendance.create')
        <p class="border-t border-gray-100 px-4 pt-3 text-xs text-gray-400 dark:border-gray-800">A worker can be split between work orders on the same day - e.g. Half Day here and Half Day on another WO. Each WO keeps its own entry and salary; the day's total can't be more than 1 full day.</p>
        <form method="POST" action="{{ route('work-orders.attendance.store', $workOrder) }}" class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-4 lg:grid-cols-9">
            @csrf
            <x-select-input name="employee_id" class="col-span-2 text-sm" required>
                <option value="">Worker</option>
                @foreach ($activeEmployees as $employee)
                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                @endforeach
            </x-select-input>
            <x-select-input name="status" class="col-span-2 text-sm lg:col-span-1">
                <option value="present">Present</option>
                <option value="half_day">Half Day</option>
                <option value="absent">Absent</option>
                <option value="leave">Leave</option>
            </x-select-input>
            <x-text-input type="date" name="date" class="text-sm" value="{{ now()->format('Y-m-d') }}" required />
            <x-text-input type="time" name="check_in" placeholder="In Time" class="text-sm" />
            <x-text-input type="time" name="check_out" placeholder="Out Time" class="text-sm" />
            <x-text-input type="number" min="0" name="break_minutes" placeholder="Lunch/Break (mins)" class="text-sm" />
            <x-text-input type="number" step="0.01" name="salary" placeholder="Salary" class="text-sm" />
            <x-text-input type="number" step="0.01" name="advance" placeholder="Advance" class="text-sm" />
            <x-text-input type="text" name="remarks" placeholder="Remarks" class="col-span-2 text-sm lg:col-span-2" />
            <x-primary-button class="col-span-2 justify-center sm:col-span-4 lg:col-span-9">Record Attendance</x-primary-button>
        </form>
    @endcan
</x-card>
