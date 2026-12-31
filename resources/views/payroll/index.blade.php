<x-app-layout>
    @php
        $isWorkerScope = $scope === 'worker';
        $scopeLabel = $isWorkerScope ? 'WO Workers Payroll' : 'Employee Payroll';
        $peopleLabel = $isWorkerScope ? 'Worker' : 'Employee';
        $indexRoute = $isWorkerScope ? 'payroll.index' : 'payroll.employee-index';
        // Worker and Employee payroll are separate sections with separate
        // permissions - every button on this page checks this section's.
        $perm = $isWorkerScope ? 'worker_payroll' : 'employee_payroll';
    @endphp
    <x-slot name="header">
        <x-page-header :title="$scopeLabel" :subtitle="\Carbon\Carbon::create($year, $month, 1)->format('F Y')">
            <x-slot name="actions">
                @if (auth()->user()->can('worker_payroll.view') && auth()->user()->can('employee_payroll.view'))
                <div class="flex overflow-hidden rounded-lg border border-gray-200 text-sm dark:border-gray-700">
                    <a href="{{ route('payroll.index') }}" class="px-3 py-1.5 {{ $isWorkerScope ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800' }}">WO Workers</a>
                    <a href="{{ route('payroll.employee-index') }}" class="px-3 py-1.5 {{ ! $isWorkerScope ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800' }}">Employees</a>
                </div>
                @endif
                <form method="GET" action="{{ route($indexRoute) }}" class="flex gap-2">
                    <x-select-input name="month" class="text-sm" onchange="this.form.submit()">
                        @foreach (range(1,12) as $m)
                            <option value="{{ $m }}" @selected($m == $month)>{{ \Carbon\Carbon::create()->month($m)->format('M') }}</option>
                        @endforeach
                    </x-select-input>
                    <x-select-input name="year" class="text-sm" onchange="this.form.submit()">
                        @foreach (range(now()->year - 2, now()->year) as $y)
                            <option value="{{ $y }}" @selected($y == $year)>{{ $y }}</option>
                        @endforeach
                    </x-select-input>
                </form>
            </x-slot>
        </x-page-header>
    </x-slot>

    @if ($isWorkerScope)
        <x-card :padded="false" class="mb-6">
            <div class="p-4">
                <h3 class="text-sm font-semibold text-gray-500">Attendance &amp; Salary Report</h3>
                <p class="mt-1 text-xs text-gray-400">
                    Filter by Work Order, worker, and date range — salary totals are calculated automatically. Defaults to {{ \Carbon\Carbon::create($year, $month, 1)->format('F Y') }} unless you set your own range below.
                </p>
            </div>

            <form method="GET" action="{{ route('payroll.index') }}" class="grid grid-cols-2 gap-2 border-t border-gray-100 p-4 dark:border-gray-800 sm:grid-cols-5">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="year" value="{{ $year }}">
                <x-select-input name="work_order_id" class="text-sm">
                    <option value="">All Work Orders</option>
                    @foreach ($reportWorkOrders as $wo)
                        <option value="{{ $wo->id }}" @selected((string) $reportWorkOrderId === (string) $wo->id)>{{ $wo->work_order_no }}</option>
                    @endforeach
                </x-select-input>
                <x-select-input name="employee_id" class="text-sm">
                    <option value="">All Workers</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((string) $reportEmployeeId === (string) $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </x-select-input>
                <x-text-input type="date" name="from" value="{{ $reportFrom }}" class="text-sm" />
                <x-text-input type="date" name="to" value="{{ $reportTo }}" class="text-sm" />
                <div class="flex gap-2">
                    <x-primary-button class="justify-center">Filter</x-primary-button>
                    <a href="{{ route('payroll.report.pdf', array_filter([
                        'work_order_id' => $reportWorkOrderId, 'employee_id' => $reportEmployeeId,
                        'from' => $reportFrom, 'to' => $reportTo,
                    ])) }}" class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500">
                        <x-icon name="download" class="h-4 w-4" /> PDF
                    </a>
                </div>
            </form>

            <div class="grid grid-cols-1 gap-4 border-t border-gray-100 p-4 dark:border-gray-800 sm:grid-cols-3">
                <div>
                    <p class="text-xs text-gray-400">Grand Total Salary</p>
                    <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-white">₹{{ number_format($reportGrandTotalSalary, 2) }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400">Grand Total Advance</p>
                    <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-white">₹{{ number_format($reportGrandTotalAdvance, 2) }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400">Workers in this Range</p>
                    <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-white">{{ $reportByWorker->count() }}</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-800">
                    <thead class="bg-gray-50 dark:bg-gray-800/50">
                        <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <th class="px-4 py-3">Worker</th>
                            <th class="px-4 py-3">Days Present</th>
                            <th class="px-4 py-3 text-right">Total Salary</th>
                            <th class="px-4 py-3 text-right">Total Advance</th>
                            <th class="px-4 py-3"></th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($reportByWorker as $row)
                            <tr>
                                <td class="px-4 py-3 text-sm font-medium text-gray-800 dark:text-gray-200">{{ $row->employee?->name ?? 'Removed Worker' }}</td>
                                <td class="px-4 py-3 text-sm text-gray-500">{{ $row->daysPresent }}</td>
                                <td class="px-4 py-3 text-right text-sm font-medium">₹{{ number_format($row->totalSalary, 2) }}</td>
                                <td class="px-4 py-3 text-right text-sm text-gray-500">₹{{ number_format($row->totalAdvance, 2) }}</td>
                                <td class="px-4 py-3">
                                    <details>
                                        <summary class="cursor-pointer text-xs font-medium text-indigo-600">Work Order breakdown</summary>
                                        <table class="mt-2 min-w-full text-xs">
                                            <thead>
                                                <tr class="text-left text-gray-400">
                                                    <th class="pr-3 py-1">Work Order</th>
                                                    <th class="pr-3 py-1">Days</th>
                                                    <th class="pr-3 py-1 text-right">Salary</th>
                                                    <th class="pr-3 py-1 text-right">Advance</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($row->byWorkOrder as $wo)
                                                    <tr>
                                                        <td class="pr-3 py-1">{{ $wo->workOrder?->work_order_no ?? 'Removed Work Order' }}</td>
                                                        <td class="pr-3 py-1">{{ $wo->daysPresent }}</td>
                                                        <td class="pr-3 py-1 text-right">₹{{ number_format($wo->totalSalary, 2) }}</td>
                                                        <td class="pr-3 py-1 text-right">₹{{ number_format($wo->totalAdvance, 2) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </details>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if ($row->employee)
                                        @canany([$perm.'.create', $perm.'.edit'])
                                            <details>
                                                <summary class="cursor-pointer list-none text-sm font-medium text-indigo-600 hover:underline">Generate Payroll</summary>
                                                <form method="POST" action="{{ route('payroll.generate-from-attendance') }}" class="mt-2 space-y-1 text-left">
                                                    @csrf
                                                    <input type="hidden" name="employee_id" value="{{ $row->employee->id }}">
                                                    <input type="hidden" name="month" value="{{ $month }}">
                                                    <input type="hidden" name="year" value="{{ $year }}">
                                                    <input type="number" step="0.01" min="0" name="allowances" placeholder="Allowance" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                    <input type="number" step="0.01" min="0" name="overtime_amount" placeholder="Overtime" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                    <input type="number" step="0.01" min="0" name="incentive" placeholder="Incentive" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                    <input type="number" step="0.01" min="0" name="other_payments" placeholder="Other Payments" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                    <input type="number" step="0.01" min="0" name="deductions" placeholder="Deductions" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                    <button class="mt-1 w-32 rounded-md bg-indigo-600 px-2 py-1 text-xs font-medium text-white hover:bg-indigo-500">Generate</button>
                                                </form>
                                            </details>
                                            <p class="mt-1 text-[10px] text-gray-400">Uses {{ \Carbon\Carbon::create($year, $month, 1)->format('F Y') }} attendance</p>
                                        @endcanany
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">No attendance matches this filter.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($reportByWorker->isNotEmpty())
                        <tfoot>
                            <tr class="border-t-2 border-gray-200 dark:border-gray-700">
                                <td class="px-4 py-3 text-sm font-semibold text-gray-800 dark:text-gray-200">Grand Total</td>
                                <td class="px-4 py-3"></td>
                                <td class="px-4 py-3 text-right text-sm font-semibold">₹{{ number_format($reportGrandTotalSalary, 2) }}</td>
                                <td class="px-4 py-3 text-right text-sm font-semibold text-gray-500">₹{{ number_format($reportGrandTotalAdvance, 2) }}</td>
                                <td class="px-4 py-3"></td>
                                <td class="px-4 py-3"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </x-card>
    @else
    <x-card :padded="false" class="mb-6">
        <div class="p-4">
            <h3 class="text-sm font-semibold text-gray-500">Attendance Summary — {{ \Carbon\Carbon::create($year, $month, 1)->format('F Y') }}</h3>
            <p class="mt-1 text-xs text-gray-400">
                Totals come from HR &gt; Attendance recorded for this month.
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-800">
                <thead class="bg-gray-50 dark:bg-gray-800/50">
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        <th class="px-4 py-3">{{ $peopleLabel }}</th>
                        <th class="px-4 py-3">Days Present</th>
                        <th class="px-4 py-3 text-right">Total Salary</th>
                        <th class="px-4 py-3 text-right">Total Advance</th>
                        <th class="px-4 py-3"></th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($employees as $employee)
                        @php
                            $records = $attendanceByEmployee->get($employee->id, collect());
                            $totalSalary = $records->sum('salary');
                            $totalAdvance = $records->sum('advance');
                        @endphp
                        @if ($records->isNotEmpty())
                            <tr>
                                <td class="px-4 py-3 text-sm font-medium text-gray-800 dark:text-gray-200">{{ $employee->name }}</td>
                                <td class="px-4 py-3 text-sm text-gray-500">{{ \App\Models\Attendance::formatDays(\App\Models\Attendance::daysWorked($records)) }}</td>
                                <td class="px-4 py-3 text-right text-sm font-medium">₹{{ number_format($totalSalary, 2) }}</td>
                                <td class="px-4 py-3 text-right text-sm text-gray-500">₹{{ number_format($totalAdvance, 2) }}</td>
                                <td class="px-4 py-3">
                                    <details>
                                        <summary class="cursor-pointer text-xs font-medium text-indigo-600">Day-by-day</summary>
                                        <table class="mt-2 min-w-full text-xs">
                                            <thead>
                                                <tr class="text-left text-gray-400">
                                                    <th class="pr-3 py-1">Date</th>
                                                    <th class="pr-3 py-1">Work Details</th>
                                                    <th class="pr-3 py-1 text-right">Salary</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($records as $record)
                                                    <tr>
                                                        <td class="pr-3 py-1">{{ $record->date->format('d M') }}</td>
                                                        <td class="pr-3 py-1">{{ $record->work_details ?? '—' }}</td>
                                                        <td class="pr-3 py-1 text-right">{{ $record->salary ? '₹'.number_format($record->salary, 2) : '—' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </details>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @canany([$perm.'.create', $perm.'.edit'])
                                        <details>
                                            <summary class="cursor-pointer list-none text-sm font-medium text-indigo-600 hover:underline">Generate Payroll</summary>
                                            <form method="POST" action="{{ route('payroll.generate-from-attendance') }}" class="mt-2 space-y-1 text-left">
                                                @csrf
                                                <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                                                <input type="hidden" name="month" value="{{ $month }}">
                                                <input type="hidden" name="year" value="{{ $year }}">
                                                <input type="number" step="0.01" min="0" name="allowances" placeholder="Allowance" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                <input type="number" step="0.01" min="0" name="overtime_amount" placeholder="Overtime" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                <input type="number" step="0.01" min="0" name="incentive" placeholder="Incentive" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                <input type="number" step="0.01" min="0" name="other_payments" placeholder="Other Payments" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                <input type="number" step="0.01" min="0" name="deductions" placeholder="Deductions" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                <button class="mt-1 w-32 rounded-md bg-indigo-600 px-2 py-1 text-xs font-medium text-white hover:bg-indigo-500">Generate</button>
                                            </form>
                                        </details>
                                    @endcanany
                                </td>
                            </tr>
                        @endif
                    @empty
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-card :padded="false" class="lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-800">
                    <thead class="bg-gray-50 dark:bg-gray-800/50">
                        <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <th class="px-4 py-3">{{ $peopleLabel }}</th>
                            <th class="px-4 py-3 text-right">Net Salary</th>
                            <th class="px-4 py-3 text-right">Paid</th>
                            <th class="px-4 py-3 text-right">Held / Remaining</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Payment History</th>
                            <th class="px-4 py-3"></th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($payrolls as $payroll)
                            <tr>
                                <td class="px-4 py-3 text-sm font-medium text-gray-800 dark:text-gray-200">{{ $payroll->employee->name }}</td>
                                <td class="px-4 py-3 text-right text-sm font-medium">₹{{ number_format($payroll->net_salary, 2) }}</td>
                                <td class="px-4 py-3 text-right text-sm text-gray-500">₹{{ number_format($payroll->paid_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right text-sm {{ $payroll->remaining() > 0 ? 'text-amber-600 font-medium' : 'text-gray-400' }}">₹{{ number_format($payroll->remaining(), 2) }}</td>
                                <td class="px-4 py-3"><x-badge :status="$payroll->status" /></td>
                                <td class="px-4 py-3">
                                    @if ($payroll->payments->isNotEmpty())
                                        <details>
                                            <summary class="cursor-pointer text-xs font-medium text-indigo-600">{{ $payroll->payments->count() }} payment(s)</summary>
                                            <table class="mt-2 min-w-full text-xs">
                                                <thead>
                                                    <tr class="text-left text-gray-400">
                                                        <th class="pr-3 py-1">Date</th>
                                                        <th class="pr-3 py-1 text-right">Amount</th>
                                                        <th class="pr-3 py-1"></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($payroll->payments as $payment)
                                                        <tr>
                                                            <td class="pr-3 py-1">{{ $payment->paid_on->format('d M Y') }}</td>
                                                            <td class="pr-3 py-1 text-right">₹{{ number_format($payment->amount, 2) }}</td>
                                                            <td class="pr-3 py-1 text-right">
                                                                @can($perm.'.payment')
                                                                    <form method="POST" action="{{ route('payroll.payments.destroy', [$payroll, $payment]) }}" onsubmit="return confirm('Remove this settlement record? This cannot be undone.')">
                                                                        @csrf
                                                                        @method('DELETE')
                                                                        <button type="submit" class="text-red-600 hover:underline">Remove</button>
                                                                    </form>
                                                                @endcan
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </details>
                                    @else
                                        <span class="text-xs text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($payroll->status !== 'paid')
                                        @can($perm.'.payment')
                                            <form method="POST" action="{{ route('payroll.record-payment', $payroll) }}" class="flex items-center gap-1">
                                                @csrf
                                                <input type="date" name="paid_on" value="{{ now()->format('Y-m-d') }}" class="w-32 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                <input type="number" step="0.01" min="0.01" max="{{ $payroll->remaining() }}" name="amount" value="{{ number_format($payroll->remaining(), 2, '.', '') }}" class="w-24 rounded-md border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900">
                                                <button class="text-sm text-emerald-600 hover:underline">Pay</button>
                                            </form>
                                        @endcan
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right space-x-3">
                                    <a href="{{ route('payroll.pdf', $payroll) }}" class="text-sm text-indigo-600 hover:underline">PDF</a>
                                    @can($perm.'.delete')
                                        <form method="POST" action="{{ route('payroll.destroy', $payroll) }}" class="inline" onsubmit="return confirm('Remove this payroll record for {{ $payroll->employee->name }} ({{ \Carbon\Carbon::create($payroll->year, $payroll->month, 1)->format('F Y') }})? This also removes its settlement history and cannot be undone.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm text-red-600 hover:underline">Remove</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">No payroll processed for this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Process Payroll</h3>
            @canany([$perm.'.create', $perm.'.edit'])
            <form method="POST" action="{{ route('payroll.store') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="year" value="{{ $year }}">
                <x-select-input name="employee_id" class="w-full" required>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                    @endforeach
                </x-select-input>
                <x-text-input type="number" step="0.01" name="basic_salary" placeholder="Basic Salary" class="w-full" required />
                <x-text-input type="number" step="0.01" name="allowances" placeholder="Allowances" class="w-full" />
                <x-text-input type="number" step="0.01" name="overtime_amount" placeholder="Overtime" class="w-full" />
                <x-text-input type="number" step="0.01" name="incentive" placeholder="Incentive" class="w-full" />
                <x-text-input type="number" step="0.01" name="other_payments" placeholder="Other Payments" class="w-full" />
                <x-text-input type="number" step="0.01" name="deductions" placeholder="Deductions" class="w-full" />
                <x-text-input type="number" step="0.01" name="advance_deducted" placeholder="Advance Deducted" class="w-full" />
                <x-primary-button class="w-full justify-center">Save Payroll</x-primary-button>
            </form>
            @else
                <p class="text-sm text-gray-400">You don't have permission to create or edit payroll entries.</p>
            @endcanany
        </x-card>
    </div>
</x-app-layout>
