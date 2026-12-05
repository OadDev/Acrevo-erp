@php
    $modalName = 'mark-paid-'.$par->id;
    $reopen = $errors->markPaid->isNotEmpty() && old('_mark_paid_id') === $par->id;
@endphp
<div x-data>
    <button type="button" x-on:click.prevent="$dispatch('open-modal', @js($modalName))" class="rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-500">Mark as Paid</button>

    <x-modal :name="$modalName" :show="$reopen" max-width="lg">
        <form method="POST" action="{{ route('payment-approval-requests.mark-paid', $par) }}" enctype="multipart/form-data" class="space-y-3 p-6 text-left" x-data="{ mode: @js($reopen ? old('payment_mode', '') : '') }">
            @csrf
            <input type="hidden" name="_mark_paid_id" value="{{ $par->id }}">
            <div>
                <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">Mark {{ $par->request_no }} as Paid</h2>
                <p class="text-sm text-gray-500">₹{{ number_format($par->amount, 2) }} &middot; {{ $par->purpose }}@if ($par->beneficiary) &middot; {{ $par->beneficiary }}@endif</p>
            </div>
            @if ($reopen)
                <div class="rounded-md bg-rose-50 p-2 text-xs text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">
                    @foreach ($errors->markPaid->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <x-input-label :for="'payment_mode_'.$par->id" value="Payment Mode *" />
                    <x-select-input :id="'payment_mode_'.$par->id" name="payment_mode" class="mt-1 w-full" x-model="mode" required>
                        <option value="">Select…</option>
                        @foreach (\App\Models\PaymentApprovalRequest::PAYMENT_MODES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div>
                    <x-input-label :for="'payment_date_'.$par->id" value="Payment Date *" />
                    <x-text-input :id="'payment_date_'.$par->id" type="date" name="payment_date" class="mt-1 w-full" value="{{ $reopen ? old('payment_date') : now('Asia/Kolkata')->toDateString() }}" required />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label :for="'transaction_ref_'.$par->id" value="Transaction ID / UTR Number" />
                    <x-text-input :id="'transaction_ref_'.$par->id" name="transaction_ref" class="mt-1 w-full" value="{{ $reopen ? old('transaction_ref') : '' }}" x-bind:required="mode !== '' && mode !== 'cash'" />
                    <p class="mt-1 text-[11px] text-gray-400" x-show="mode === 'cash'">Optional for cash payments.</p>
                </div>
                <div class="sm:col-span-2">
                    <x-input-label :for="'bank_reference_'.$par->id" value="Bank / Reference Details" />
                    <x-text-input :id="'bank_reference_'.$par->id" name="bank_reference" class="mt-1 w-full" placeholder="e.g. HDFC A/c ...1234, Cheque No." value="{{ $reopen ? old('bank_reference') : '' }}" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label :for="'payment_remarks_'.$par->id" value="Remarks" />
                    <x-textarea-input :id="'payment_remarks_'.$par->id" name="payment_remarks" rows="2" class="mt-1 w-full">{{ $reopen ? old('payment_remarks') : '' }}</x-textarea-input>
                </div>
                <div class="sm:col-span-2">
                    <x-input-label :for="'payment_proof_'.$par->id" value="Payment Proof Attachment" />
                    <input id="payment_proof_{{ $par->id }}" type="file" name="payment_proof[]" multiple accept=".jpg,.jpeg,.png,.pdf" class="mt-1 block w-full text-xs">
                    <p class="mt-1 text-[11px] text-gray-400">Screenshot or PDF of the transfer (JPG, PNG, PDF, max 20MB each).</p>
                </div>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <x-secondary-button x-on:click="$dispatch('close')">Cancel</x-secondary-button>
                <x-primary-button>Confirm Payment</x-primary-button>
            </div>
        </form>
    </x-modal>
</div>
