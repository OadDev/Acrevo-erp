<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { size: landscape; margin: 12mm 10mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
        .doc-title { font-size: 18px; margin: 0; color: #4338ca; }
        .muted { color: #6b7280; }
        .filters { margin: 6px 0 10px; font-size: 9px; }
        .filters span { display: inline-block; margin-right: 10px; }
        .summary { width: 100%; border-collapse: collapse; margin: 8px 0 12px; }
        .summary td { border: 1px solid #e5e7eb; padding: 5px 8px; text-align: center; }
        .summary .label { font-size: 8px; text-transform: uppercase; color: #6b7280; }
        .summary .value { font-size: 12px; font-weight: bold; }
        table.list { width: 100%; border-collapse: collapse; }
        table.list th { background: #f3f4f6; text-transform: uppercase; font-size: 7.5px; color: #4b5563; text-align: left; padding: 5px 4px; border-bottom: 1px solid #d1d5db; }
        table.list td { padding: 5px 4px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .text-right { text-align: right; }
        .status { font-weight: bold; }
        .status-approved { color: #047857; }
        .status-paid { color: #1d4ed8; }
        .status-rejected { color: #b91c1c; }
        .status-pending, .status-clarification_requested { color: #b45309; }
        .small { font-size: 8px; color: #6b7280; }
        tfoot td { font-weight: bold; border-top: 1px solid #9ca3af; }
    </style>
</head>
<body>
    <h1 class="doc-title">{{ config('app.name') }}</h1>
    <p class="muted" style="margin: 2px 0 0;">Payment Approval Requests &middot; Generated {{ now()->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</p>

    <div class="filters">
        <strong>Filters:</strong>
        @forelse ($filters as $label => $value)
            <span>{{ $label }}: {{ $value }}</span>
        @empty
            <span>None (all requests)</span>
        @endforelse
    </div>

    @php
        $byStatus = $requests->groupBy('status');
        $sumFor = fn ($statuses) => $requests->whereIn('status', (array) $statuses)->sum(fn ($r) => (float) $r->amount);
    @endphp
    <table class="summary">
        <tr>
            <td><div class="label">Requests</div><div class="value">{{ $requests->count() }}</div></td>
            <td><div class="label">Total Amount</div><div class="value">Rs. {{ number_format($requests->sum(fn ($r) => (float) $r->amount), 2) }}</div></td>
            <td><div class="label">Pending</div><div class="value">{{ ($byStatus['pending'] ?? collect())->count() + ($byStatus['clarification_requested'] ?? collect())->count() }}</div></td>
            <td><div class="label">Approved (unpaid)</div><div class="value">Rs. {{ number_format($sumFor('approved'), 2) }}</div></td>
            <td><div class="label">Paid</div><div class="value">Rs. {{ number_format($sumFor('paid'), 2) }}</div></td>
            <td><div class="label">Rejected</div><div class="value">{{ ($byStatus['rejected'] ?? collect())->count() }}</div></td>
        </tr>
    </table>

    <table class="list">
        <thead>
            <tr>
                <th>Request # / Date</th>
                <th>Site / WO</th>
                <th>Purpose / Category</th>
                <th>Beneficiary</th>
                <th class="text-right">Amount (Rs.)</th>
                <th>Requested By</th>
                <th>Status / Decision</th>
                <th>Payment Details</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($requests as $par)
                <tr>
                    <td><strong>{{ $par->request_no }}</strong><br><span class="small">{{ $par->created_at->timezone('Asia/Kolkata')->format('d M Y') }}</span></td>
                    <td>{{ $par->site?->site_no ?? '—' }}@if ($par->workOrder)<br><span class="small">{{ $par->workOrder->work_order_no }}</span>@endif</td>
                    <td>
                        {{ $par->purpose }}
                        @if ($par->category)<br><span class="small">{{ $par->category }}</span>@endif
                        @if ($par->remarks)<br><span class="small">Remarks: {{ $par->remarks }}</span>@endif
                        @if ($par->getMedia('bills')->isNotEmpty())<br><span class="small">Bills: {{ $par->getMedia('bills')->count() }}</span>@endif
                    </td>
                    <td>{{ $par->beneficiary ?? '—' }}</td>
                    <td class="text-right">{{ number_format($par->amount, 2) }}</td>
                    <td>{{ $par->requestedBy?->name ?? '—' }}</td>
                    <td>
                        <span class="status status-{{ $par->status }}">{{ $par->statusLabel() }}</span>
                        @if ($par->responded_at)
                            <br><span class="small">{{ $par->respondedBy?->name ?? '—' }}, {{ $par->responded_at->timezone('Asia/Kolkata')->format('d M Y') }}</span>
                        @endif
                        @if ($par->response_note)
                            <br><span class="small">Note: {{ $par->response_note }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($par->status === 'paid')
                            {{ $par->paymentModeLabel() ?? '—' }}
                            @if ($par->transaction_ref)<br>Txn/UTR: {{ $par->transaction_ref }}@endif
                            <br><span class="small">Paid on {{ $par->payment_date?->format('d M Y') ?? $par->paid_at?->timezone('Asia/Kolkata')->format('d M Y') }} by {{ $par->paidBy?->name ?? '—' }}</span>
                            @if ($par->bank_reference)<br><span class="small">Ref: {{ $par->bank_reference }}</span>@endif
                            @if ($par->payment_remarks)<br><span class="small">{{ $par->payment_remarks }}</span>@endif
                            @if ($par->getMedia('payment_proof')->isNotEmpty())<br><span class="small">Proof: {{ $par->getMedia('payment_proof')->pluck('file_name')->join(', ') }}</span>@endif
                        @else
                            <span class="small">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted" style="text-align:center; padding: 14px;">No payment approval requests match these filters.</td></tr>
            @endforelse
        </tbody>
        @if ($requests->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="4">Total</td>
                    <td class="text-right">{{ number_format($requests->sum(fn ($r) => (float) $r->amount), 2) }}</td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
