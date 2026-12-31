<?php

namespace App\Http\Controllers;

use App\Models\VendorQuotation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Supplier & Contractor Quotations: Material Suppliers, Labour
 * Contractors and Service Providers in one menu, with a rate comparison.
 * Action permissions: vendor_quotations.view/create/edit/delete; which
 * categories a user works with: vendor_quotations.material/labour/service.
 */
class VendorQuotationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $categories = VendorQuotation::categoriesFor($user);
        abort_if($categories === [], 403, 'You have not been given access to any quotation category.');

        $category = in_array($request->get('category'), $categories, true) ? $request->get('category') : null;

        $quotations = $this->filtered($request, $categories, $category)
            ->with('media')
            ->latest('quotation_date')->latest('id')
            ->paginate(25)->withQueryString();

        $cities = VendorQuotation::visibleTo($user)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city');
        $counts = VendorQuotation::visibleTo($user)->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');

        return view('vendor-quotations.index', compact('quotations', 'categories', 'category', 'cities', 'counts'));
    }

    public function create(Request $request): View
    {
        $categories = VendorQuotation::categoriesFor($request->user());
        abort_if($categories === [], 403);
        $quotation = new VendorQuotation([
            'category' => in_array($request->get('category'), $categories, true) ? $request->get('category') : $categories[0],
            'quotation_date' => today(),
            'status' => 'received',
            'rate_unit' => 'per_unit',
        ]);

        return view('vendor-quotations.form', compact('quotation', 'categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $quotation = VendorQuotation::create($data + ['created_by' => $request->user()->id]);

        if ($error = $this->attachDocuments($quotation, $request)) {
            return redirect()->route('vendor-quotations.show', $quotation)->withErrors(['documents' => $error]);
        }

        return redirect()->route('vendor-quotations.show', $quotation)->with('success', "Quotation {$quotation->quotation_no} saved.");
    }

    public function show(Request $request, VendorQuotation $vendorQuotation): View
    {
        $this->authorizeCategory($request, $vendorQuotation->category);
        $vendorQuotation->load(['media', 'creator']);

        // Other quotations for the same trade/item, for a quick comparison.
        $similar = VendorQuotation::where('category', $vendorQuotation->category)
            ->whereKeyNot($vendorQuotation->id)
            ->where(fn ($q) => $q->when($vendorQuotation->trade, fn ($q2) => $q2->where('trade', $vendorQuotation->trade))
                ->orWhere('item_name', 'like', '%'.$vendorQuotation->item_name.'%'))
            ->orderBy('rate')
            ->limit(10)
            ->get();

        return view('vendor-quotations.show', ['quotation' => $vendorQuotation, 'similar' => $similar]);
    }

    public function edit(Request $request, VendorQuotation $vendorQuotation): View
    {
        $this->authorizeCategory($request, $vendorQuotation->category);
        $categories = VendorQuotation::categoriesFor($request->user());

        return view('vendor-quotations.form', ['quotation' => $vendorQuotation, 'categories' => $categories]);
    }

    public function update(Request $request, VendorQuotation $vendorQuotation): RedirectResponse
    {
        $this->authorizeCategory($request, $vendorQuotation->category);
        $data = $this->validated($request);

        $vendorQuotation->update($data);

        if ($error = $this->attachDocuments($vendorQuotation, $request)) {
            return back()->withErrors(['documents' => $error]);
        }

        return redirect()->route('vendor-quotations.show', $vendorQuotation)->with('success', 'Quotation updated.');
    }

    public function destroy(Request $request, VendorQuotation $vendorQuotation): RedirectResponse
    {
        $this->authorizeCategory($request, $vendorQuotation->category);
        $vendorQuotation->delete();

        return redirect()->route('vendor-quotations.index', ['category' => $vendorQuotation->category])->with('success', "Quotation {$vendorQuotation->quotation_no} removed.");
    }

    public function uploadDocuments(Request $request, VendorQuotation $vendorQuotation): RedirectResponse
    {
        $this->authorizeCategory($request, $vendorQuotation->category);
        $request->validate($this->documentRules(true), $this->documentMessages());

        if ($error = $this->attachDocuments($vendorQuotation, $request)) {
            return back()->withErrors(['documents' => $error]);
        }

        return back()->with('success', 'Document(s) uploaded.');
    }

    public function destroyDocument(Request $request, VendorQuotation $vendorQuotation, Media $media): RedirectResponse
    {
        $this->authorizeCategory($request, $vendorQuotation->category);
        abort_unless($media->model_type === $vendorQuotation->getMorphClass() && (string) $media->model_id === (string) $vendorQuotation->id, 404);

        $media->delete();

        return back()->with('success', 'Document removed.');
    }

    /**
     * Compare material rates, labour charges or service costs: either the
     * quotations ticked on the list (side by side), or everything matching
     * the filters, grouped by trade + unit with the lowest rate marked.
     */
    public function compare(Request $request): View
    {
        $user = $request->user();
        $categories = VendorQuotation::categoriesFor($user);
        abort_if($categories === [], 403);

        $category = in_array($request->get('category'), $categories, true) ? $request->get('category') : null;
        $ids = collect($request->input('ids', []))->filter()->map(fn ($id) => (int) $id)->values();

        $query = $ids->isNotEmpty()
            ? VendorQuotation::visibleTo($user)->whereIn('id', $ids)
            : $this->filtered($request, $categories, $category);

        $quotations = $query->get();

        $groups = $quotations
            ->groupBy(fn (VendorQuotation $q) => $q->category.'|'.($q->trade ?: $q->item_name).'|'.$q->rate_unit)
            ->map(function (Collection $items) {
                $sorted = $items->sortBy(fn (VendorQuotation $q) => $q->rateWithGst())->values();
                $first = $sorted->first();

                return (object) [
                    'category' => $first->category,
                    'label' => $first->trade ?: $first->item_name,
                    'unit' => $first->unitLabel(),
                    'items' => $sorted,
                    'min' => $sorted->min(fn ($q) => $q->rateWithGst()),
                    'max' => $sorted->max(fn ($q) => $q->rateWithGst()),
                    'avg' => round($sorted->avg(fn ($q) => $q->rateWithGst()), 2),
                ];
            })
            ->sortBy(fn ($g) => $g->category.$g->label)
            ->values();

        $sideBySide = $ids->isNotEmpty() ? $quotations->sortBy(fn ($q) => $q->rateWithGst())->values() : collect();
        $cities = VendorQuotation::visibleTo($user)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city');

        return view('vendor-quotations.compare', compact('groups', 'sideBySide', 'categories', 'category', 'cities'));
    }

    private function filtered(Request $request, array $categories, ?string $category)
    {
        return VendorQuotation::query()
            ->whereIn('category', $category ? [$category] : $categories)
            ->when($request->get('q'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('vendor_name', 'like', "%{$s}%")
                ->orWhere('item_name', 'like', "%{$s}%")
                ->orWhere('trade', 'like', "%{$s}%")
                ->orWhere('brand', 'like', "%{$s}%")
                ->orWhere('contact_person', 'like', "%{$s}%")
                ->orWhere('quotation_no', 'like', "%{$s}%")))
            ->when($request->get('city'), fn ($q, $v) => $q->where('city', $v))
            ->when($request->get('source'), fn ($q, $v) => $q->where('source', $v))
            ->when($request->get('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->get('validity') === 'valid', fn ($q) => $q->where(fn ($w) => $w->whereNull('valid_until')->orWhereDate('valid_until', '>=', today())))
            ->when($request->get('validity') === 'expired', fn ($q) => $q->whereDate('valid_until', '<', today()))
            ->when($request->get('from'), fn ($q, $v) => $q->whereDate('quotation_date', '>=', $v))
            ->when($request->get('to'), fn ($q, $v) => $q->whereDate('quotation_date', '<=', $v));
    }

    private function validated(Request $request): array
    {
        $categories = VendorQuotation::categoriesFor($request->user());

        $data = $request->validate([
            'category' => ['required', Rule::in($categories)],
            'vendor_name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'gst_number' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'trade' => ['nullable', 'string', 'max:120'],
            'item_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'brand' => ['nullable', 'string', 'max:120'],
            'team_size' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'rate' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'rate_unit' => ['required', Rule::in(array_keys(VendorQuotation::RATE_UNITS))],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'gst_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'inclusions' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'quotation_date' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quotation_date'],
            'source' => ['nullable', Rule::in(array_keys(VendorQuotation::SOURCES))],
            'source_detail' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(VendorQuotation::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:5000'],
        ] + $this->documentRules(false), [
            'category.in' => 'You do not have access to that quotation category.',
            'valid_until.after_or_equal' => 'Validity must be on or after the quotation date.',
        ] + $this->documentMessages());

        unset($data['documents']);

        return $data;
    }

    private function documentRules(bool $required): array
    {
        return [
            'documents' => [$required ? 'required' : 'nullable', 'array', 'max:10'],
            'documents.*' => ['file', 'max:51200', 'mimes:'.VendorQuotation::DOCUMENT_MIMES],
        ];
    }

    private function documentMessages(): array
    {
        return [
            'documents.*.mimes' => 'Quotation documents must be PDF, image, Excel/CSV or Word files.',
            'documents.*.max' => 'Each document can be up to 50 MB.',
        ];
    }

    private function attachDocuments(VendorQuotation $quotation, Request $request): ?string
    {
        try {
            foreach ($request->file('documents', []) as $file) {
                $quotation->addMedia($file)->toMediaCollection('documents');
            }
        } catch (FileIsTooBig) {
            return 'One of the documents is too large (max 50 MB).';
        }

        return null;
    }

    private function authorizeCategory(Request $request, string $category): void
    {
        abort_unless($request->user()->can("vendor_quotations.{$category}"), 403, 'You do not have access to '.(VendorQuotation::CATEGORIES[$category] ?? 'this category').' quotations.');
    }
}
