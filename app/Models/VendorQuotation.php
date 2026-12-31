<?php

namespace App\Models;

use App\Models\Concerns\HasSequenceNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A rate quotation from a material supplier, labour contractor or service
 * provider (Supplier & Contractor Quotations menu).
 */
class VendorQuotation extends Model implements HasMedia
{
    use HasSequenceNumber, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected $sequencePrefix = 'VQ';

    protected $sequenceColumn = 'quotation_no';

    public const CATEGORIES = [
        'material' => 'Material Suppliers',
        'labour' => 'Labour Contractors',
        'service' => 'Service Providers / Other Contractors',
    ];

    public const CATEGORY_SHORT = ['material' => 'Material', 'labour' => 'Labour', 'service' => 'Service'];

    /** Suggestions only - any trade can be typed in. */
    public const TRADES = [
        'material' => ['Cement', 'Steel', 'Sand', 'Aggregates', 'Bricks / Blocks', 'Electrical Materials', 'Plumbing Materials', 'Tiles', 'Paint', 'Wood / Plywood', 'Hardware', 'Glass', 'Waterproofing'],
        'labour' => ['Mason Team', 'Painting Contractor', 'Electrical Workers', 'Plumbing Team', 'Fabrication Workers', 'Carpentry', 'Tiling Team', 'Helpers', 'Waterproofing Team', 'POP / False Ceiling'],
        'service' => ['Transport', 'Machinery Rental', 'Scaffolding', 'Equipment Rental', 'Crane / Hydra', 'JCB / Excavator', 'Concrete Pump', 'Debris Removal', 'Testing / Survey'],
    ];

    public const RATE_UNITS = [
        'per_unit' => 'Per Unit', 'per_nos' => 'Per Nos', 'per_bag' => 'Per Bag', 'per_kg' => 'Per Kg', 'per_ton' => 'Per Ton',
        'per_cft' => 'Per CFT', 'per_cum' => 'Per Cubic Metre', 'per_load' => 'Per Load', 'per_sqft' => 'Per Sq.ft', 'per_rft' => 'Per Running ft',
        'per_litre' => 'Per Litre', 'per_day' => 'Per Day', 'per_shift' => 'Per Shift', 'per_hour' => 'Per Hour', 'per_trip' => 'Per Trip',
        'per_month' => 'Per Month', 'lump_sum' => 'Lump Sum',
    ];

    public const SOURCES = [
        'city_visit' => 'City Visit', 'builder_expo' => 'Builder Expo', 'exhibition' => 'Exhibition', 'direct_contact' => 'Direct Contact',
        'reference' => 'Reference', 'online' => 'Online / Website', 'phone_call' => 'Phone Call', 'other' => 'Other',
    ];

    public const STATUSES = ['received' => 'Received', 'shortlisted' => 'Shortlisted', 'selected' => 'Selected', 'rejected' => 'Rejected'];

    public const DOCUMENT_MIMES = 'pdf,jpg,jpeg,png,webp,xlsx,xls,csv,doc,docx';

    protected $fillable = [
        'quotation_no', 'category', 'vendor_name', 'contact_person', 'phone', 'email', 'gst_number', 'city', 'location',
        'trade', 'item_name', 'description', 'brand', 'team_size', 'rate', 'rate_unit', 'quantity', 'gst_percent',
        'subtotal', 'gst_amount', 'total_amount', 'inclusions', 'terms', 'quotation_date', 'valid_until',
        'source', 'source_detail', 'status', 'remarks', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2', 'quantity' => 'decimal:2', 'gst_percent' => 'decimal:2',
            'subtotal' => 'decimal:2', 'gst_amount' => 'decimal:2', 'total_amount' => 'decimal:2',
            'quotation_date' => 'date', 'valid_until' => 'date', 'team_size' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents');
    }

    protected static function booted(): void
    {
        // Amounts are always derived from rate x quantity (+ GST), so the
        // comparison never relies on a hand-typed total.
        static::saving(function (self $q) {
            $base = (float) $q->rate * ($q->quantity !== null && (float) $q->quantity > 0 ? (float) $q->quantity : 1);
            $q->subtotal = round($base, 2);
            $q->gst_amount = round($base * ((float) ($q->gst_percent ?? 0)) / 100, 2);
            $q->total_amount = round($q->subtotal + $q->gst_amount, 2);
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Rate including GST, per the quoted unit - what the comparison ranks by. */
    public function rateWithGst(): float
    {
        return round((float) $this->rate * (1 + ((float) ($this->gst_percent ?? 0)) / 100), 2);
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(today());
    }

    public function unitLabel(): string
    {
        return self::RATE_UNITS[$this->rate_unit] ?? $this->rate_unit;
    }

    /** Categories this user may see (vendor_quotations.material / labour / service). */
    public static function categoriesFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return array_values(array_filter(array_keys(self::CATEGORIES), fn ($c) => $user->can("vendor_quotations.{$c}")));
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->whereIn('category', self::categoriesFor($user));
    }
}
