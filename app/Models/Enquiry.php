<?php

namespace App\Models;

use App\Models\Concerns\HasSequenceNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Enquiry extends Model
{
    use HasFactory, HasSequenceNumber, HasUuids, LogsActivity, SoftDeletes;

    protected $sequencePrefix = 'ENQ';

    protected $sequenceColumn = 'enquiry_no';

    /** status => label, in pipeline order. */
    public const STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'site_visit_scheduled' => 'Site Visit Scheduled',
        'quoted' => 'Quoted',
        'converted' => 'Converted',
        'lost' => 'Lost',
    ];

    /**
     * Status-wise visibility: one tickbox per status
     * (enquiry_status.new, enquiry_status.contacted, ...), granted per role
     * and/or per individual user like any other permission. A user only
     * ever sees enquiries in the statuses they hold - in the list, the
     * detail page, search, the dashboard and a client's enquiry list -
     * e.g. Marketing: New only; Sales: Contacted/Site Visit/Quoted;
     * Project Manager: Converted only.
     */
    public static function statusPermission(string $status): string
    {
        return 'enquiry_status.'.$status;
    }

    /**
     * @return array<int, string>
     */
    public static function visibleStatusesFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::STATUSES),
            fn (string $status) => $user->can(self::statusPermission($status))
        ));
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->whereIn($this->qualifyColumn('status'), self::visibleStatusesFor($user));
    }

    public function isVisibleTo(?User $user): bool
    {
        return $user !== null && $user->can(self::statusPermission((string) $this->status));
    }

    protected $fillable = [
        'enquiry_no', 'client_id', 'contact_name', 'contact_phone', 'contact_email',
        'address', 'city', 'source', 'service_type', 'description', 'status',
        'assigned_to', 'follow_up_date', 'lost_reason', 'created_by',
    ];

    protected function casts(): array
    {
        return ['follow_up_date' => 'date'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(EnquiryFollowUp::class);
    }

    public function siteVisits(): HasMany
    {
        return $this->hasMany(SiteVisit::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }
}
