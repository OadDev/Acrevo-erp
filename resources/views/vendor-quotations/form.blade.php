@php
    use App\Models\VendorQuotation as VQ;
    $editing = $quotation->exists;
    $v = fn ($field, $default = null) => old($field, $quotation->{$field} ?? $default);
    $dateV = fn ($field) => old($field, $quotation->{$field}?->format('Y-m-d'));
    $labels = [
        'material' => ['vendor' => 'Supplier Name', 'item' => 'Material', 'itemPh' => 'e.g. OPC 53 Grade Cement', 'trade' => 'Material Type', 'desc' => 'Material specification / description'],
        'labour' => ['vendor' => 'Contractor Name', 'item' => 'Work', 'itemPh' => 'e.g. Brickwork & plastering', 'trade' => 'Labour Type', 'desc' => 'Scope of work / description'],
        'service' => ['vendor' => 'Service Provider Name', 'item' => 'Service', 'itemPh' => 'e.g. JCB rental with operator', 'trade' => 'Service Type', 'desc' => 'Service / equipment description'],
    ];
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$editing ? 'Edit '.$quotation->quotation_no : 'Add Supplier / Contractor Quotation'" subtitle="Material suppliers, labour contractors and service providers - one form, fields adjust to the category." />
    </x-slot>

    <form method="POST" action="{{ $editing ? route('vendor-quotations.update', $quotation) : route('vendor-quotations.store') }}" enctype="multipart/form-data"
          x-data="{ category: @js($v('category')), labels: @js($labels), rate: @js((float) $v('rate', 0)), qty: @js($v('quantity') !== null ? (float) $v('quantity') : null), gst: @js($v('gst_percent') !== null ? (float) $v('gst_percent') : null),
                    get base() { return (Number(this.rate) || 0) * ((Number(this.qty) || 0) > 0 ? Number(this.qty) : 1) },
                    get gstAmt() { return this.base * (Number(this.gst) || 0) / 100 },
                    fmt(n) { return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }"
          class="mx-auto max-w-5xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-card>
            <x-input-label value="Category" />
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                @foreach ($categories as $cat)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border p-3 text-sm" :class="category === '{{ $cat }}' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-500/10' : 'border-gray-200 dark:border-gray-700'">
                        <input type="radio" name="category" value="{{ $cat }}" x-model="category" class="text-indigo-600">
                        <span class="font-medium">{{ VQ::CATEGORIES[$cat] }}</span>
                    </label>
                @endforeach
            </div>
        </x-card>

        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Supplier / Contractor</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <x-input-label for="vendor_name"><span x-text="labels[category].vendor">Name</span> *</x-input-label>
                    <x-text-input id="vendor_name" name="vendor_name" value="{{ $v('vendor_name') }}" class="mt-1 w-full" required />
                </div>
                <div><x-input-label for="contact_person" value="Contact Person" /><x-text-input id="contact_person" name="contact_person" value="{{ $v('contact_person') }}" class="mt-1 w-full" /></div>
                <div><x-input-label for="phone" value="Phone" /><x-text-input id="phone" name="phone" value="{{ $v('phone') }}" class="mt-1 w-full" /></div>
                <div><x-input-label for="email" value="Email" /><x-text-input id="email" type="email" name="email" value="{{ $v('email') }}" class="mt-1 w-full" /></div>
                <div><x-input-label for="gst_number" value="GSTIN" /><x-text-input id="gst_number" name="gst_number" value="{{ $v('gst_number') }}" class="mt-1 w-full" /></div>
                <div><x-input-label for="city" value="City" /><x-text-input id="city" name="city" value="{{ $v('city') }}" class="mt-1 w-full" /></div>
                <div class="sm:col-span-2"><x-input-label for="location" value="Location / Address" /><x-text-input id="location" name="location" value="{{ $v('location') }}" class="mt-1 w-full" /></div>
            </div>
        </x-card>

        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Quotation Details</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <x-input-label for="trade"><span x-text="labels[category].trade">Type</span></x-input-label>
                    <x-text-input id="trade" name="trade" value="{{ $v('trade') }}" x-bind:list="'trades-' + category" class="mt-1 w-full" placeholder="Pick or type" />
                    @foreach (VQ::TRADES as $cat => $trades)
                        <datalist id="trades-{{ $cat }}">@foreach ($trades as $t)<option value="{{ $t }}">@endforeach</datalist>
                    @endforeach
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="item_name"><span x-text="labels[category].item">Item</span> *</x-input-label>
                    <x-text-input id="item_name" name="item_name" value="{{ $v('item_name') }}" x-bind:placeholder="labels[category].itemPh" class="mt-1 w-full" required />
                </div>
                <div class="sm:col-span-3">
                    <x-input-label for="description"><span x-text="labels[category].desc">Description</span></x-input-label>
                    <x-textarea-input id="description" name="description" rows="3" class="mt-1 w-full">{{ $v('description') }}</x-textarea-input>
                </div>
                <div x-show="category === 'material'"><x-input-label for="brand" value="Brand" /><x-text-input id="brand" name="brand" value="{{ $v('brand') }}" class="mt-1 w-full" /></div>
                <div x-show="category === 'labour'"><x-input-label for="team_size" value="Team Size (workers)" /><x-text-input id="team_size" type="number" min="1" name="team_size" value="{{ $v('team_size') }}" class="mt-1 w-full" /></div>
                <div class="sm:col-span-2">
                    <x-input-label for="inclusions" value="Inclusions (transport, material, operator, fuel, tools...)" />
                    <x-text-input id="inclusions" name="inclusions" value="{{ $v('inclusions') }}" class="mt-1 w-full" />
                </div>
            </div>
        </x-card>

        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Rate, GST &amp; Total</h3>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-5">
                <div><x-input-label for="rate" value="Rate (₹) *" /><x-text-input id="rate" type="number" step="0.01" min="0" name="rate" x-model="rate" class="mt-1 w-full" required /></div>
                <div>
                    <x-input-label for="rate_unit" value="Rate Basis *" />
                    <x-select-input id="rate_unit" name="rate_unit" class="mt-1 w-full">
                        @foreach (VQ::RATE_UNITS as $key => $label)<option value="{{ $key }}" @selected($v('rate_unit') === $key)>{{ $label }}</option>@endforeach
                    </x-select-input>
                </div>
                <div><x-input-label for="quantity" value="Quantity (optional)" /><x-text-input id="quantity" type="number" step="0.01" min="0" name="quantity" x-model="qty" class="mt-1 w-full" /></div>
                <div><x-input-label for="gst_percent" value="GST %" /><x-text-input id="gst_percent" type="number" step="0.01" min="0" max="100" name="gst_percent" x-model="gst" class="mt-1 w-full" placeholder="e.g. 18" /></div>
                <div class="rounded-lg bg-gray-50 p-3 text-sm dark:bg-gray-800/50">
                    <div class="flex justify-between text-xs text-gray-500"><span>Subtotal</span><span x-text="fmt(base)"></span></div>
                    <div class="flex justify-between text-xs text-gray-500"><span>GST</span><span x-text="fmt(gstAmt)"></span></div>
                    <div class="mt-1 flex justify-between font-semibold"><span>Total</span><span x-text="fmt(base + gstAmt)"></span></div>
                </div>
            </div>
            <p class="mt-2 text-xs text-gray-400">Total = rate × quantity (or the rate alone when no quantity is given) + GST. Calculated automatically.</p>
        </x-card>

        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Date, Validity &amp; Source</h3>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div><x-input-label for="quotation_date" value="Quotation Date" /><x-text-input id="quotation_date" type="date" name="quotation_date" value="{{ $dateV('quotation_date') }}" class="mt-1 w-full" /></div>
                <div><x-input-label for="valid_until" value="Valid Until" /><x-text-input id="valid_until" type="date" name="valid_until" value="{{ $dateV('valid_until') }}" class="mt-1 w-full" /></div>
                <div>
                    <x-input-label for="source" value="Source" />
                    <x-select-input id="source" name="source" class="mt-1 w-full">
                        <option value="">—</option>
                        @foreach (VQ::SOURCES as $key => $label)<option value="{{ $key }}" @selected($v('source') === $key)>{{ $label }}</option>@endforeach
                    </x-select-input>
                </div>
                <div><x-input-label for="source_detail" value="Source Details" /><x-text-input id="source_detail" name="source_detail" value="{{ $v('source_detail') }}" class="mt-1 w-full" placeholder="e.g. Chennai Builders Expo 2026" /></div>
                <div>
                    <x-input-label for="status" value="Status" />
                    <x-select-input id="status" name="status" class="mt-1 w-full">
                        @foreach (VQ::STATUSES as $key => $label)<option value="{{ $key }}" @selected($v('status', 'received') === $key)>{{ $label }}</option>@endforeach
                    </x-select-input>
                </div>
                <div class="sm:col-span-3"><x-input-label for="terms" value="Payment / Delivery Terms" /><x-text-input id="terms" name="terms" value="{{ $v('terms') }}" class="mt-1 w-full" /></div>
                <div class="col-span-2 sm:col-span-4"><x-input-label for="remarks" value="Remarks" /><x-textarea-input id="remarks" name="remarks" rows="2" class="mt-1 w-full">{{ $v('remarks') }}</x-textarea-input></div>
            </div>
        </x-card>

        <x-card>
            <h3 class="mb-2 text-sm font-semibold text-gray-500">Quotation Documents</h3>
            <input type="file" name="documents[]" multiple accept=".{{ str_replace(',', ',.', VQ::DOCUMENT_MIMES) }}" class="block w-full text-sm">
            <p class="mt-1 text-xs text-gray-400">PDF, images, Excel/CSV or Word · up to 50 MB each · up to 10 at a time{{ $editing ? ' · existing documents are kept' : '' }}.</p>
        </x-card>

        <div class="flex justify-end gap-3">
            <a href="{{ $editing ? route('vendor-quotations.show', $quotation) : route('vendor-quotations.index') }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 dark:border-gray-700 dark:text-gray-300">Cancel</a>
            <x-primary-button>{{ $editing ? 'Save Changes' : 'Save Quotation' }}</x-primary-button>
        </div>
    </form>
</x-app-layout>
