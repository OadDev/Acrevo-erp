{{-- Bills, and once paid, the transaction details recorded on Mark as Paid. --}}
@if ($par->getMedia('bills')->isNotEmpty())
    <p class="mt-1 text-[11px] text-gray-400">
        Bills:
        @foreach ($par->getMedia('bills') as $bill)
            <a href="{{ $bill->getUrl() }}" target="_blank" class="text-indigo-600 hover:underline">{{ $bill->file_name }}</a>@if (! $loop->last), @endif
        @endforeach
    </p>
@endif
@if ($par->status === 'paid')
    <div class="mt-1 rounded-md bg-blue-50 px-2 py-1 text-[11px] text-blue-900 dark:bg-blue-500/10 dark:text-blue-200" data-payment-details>
        <p><span class="font-semibold">{{ $par->paymentModeLabel() ?? 'Paid' }}</span>@if ($par->transaction_ref) &middot; Txn/UTR: {{ $par->transaction_ref }}@endif</p>
        <p>Paid on {{ $par->payment_date?->format('d M Y') ?? $par->paid_at?->timezone('Asia/Kolkata')->format('d M Y') }} by {{ $par->paidBy?->name ?? '—' }}</p>
        @if ($par->bank_reference)<p>Ref: {{ $par->bank_reference }}</p>@endif
        @if ($par->payment_remarks)<p>{{ $par->payment_remarks }}</p>@endif
        @if ($par->getMedia('payment_proof')->isNotEmpty())
            <p>
                Proof:
                @foreach ($par->getMedia('payment_proof') as $proof)
                    <a href="{{ $proof->getUrl() }}" target="_blank" class="underline">{{ $proof->file_name }}</a>@if (! $loop->last), @endif
                @endforeach
            </p>
        @endif
    </div>
@endif
