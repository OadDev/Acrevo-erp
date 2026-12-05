<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * WFH enabled for one individual user for a set number of days - see the
 * user_wfh_grants migration. Dates are IST calendar days, inclusive.
 */
class UserWfhGrant extends Model
{
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * Same connection as User - WFH decides session behaviour, so it must
     * resolve the same way during a Demo-role request (see User).
     */
    public function getConnectionName(): ?string
    {
        return config('database.main_connection');
    }

    protected $fillable = ['user_id', 'start_date', 'end_date', 'days', 'remarks', 'granted_by', 'revoked_at', 'revoked_by'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'integer',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public static function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    /** Grants covering today that haven't been revoked. */
    public function scopeActive(Builder $query): Builder
    {
        $today = self::today();

        return $query->whereNull('revoked_at')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today);
    }

    public function status(): string
    {
        if ($this->revoked_at) {
            return 'revoked';
        }

        $today = self::today();

        return match (true) {
            $this->start_date->toDateString() > $today => 'upcoming',
            $this->end_date->toDateString() < $today => 'expired',
            default => 'active',
        };
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status());
    }
}
