<?php

namespace App\Models;

use App\Traits\HasSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Smart checkout preferences of one subscription (tenant): the bulk scale and
 * the voice product entry.
 *
 * Business level: one row per subscription. A missing row must always be read as
 * "every feature disabled", so consumers go through SmartPosSettingsService
 * instead of querying this model directly.
 */
class SmartPosSetting extends Model
{
    use HasSubscription;

    protected $table = 'smartpos_settings';

    protected $fillable = [
        'subscription_id',
        'scale_enabled',
        'scale_settings',
        'voice_enabled',
    ];

    protected function casts(): array
    {
        return [
            'scale_enabled' => 'boolean',
            'scale_settings' => 'array',
            'voice_enabled' => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | RELACIONES
    |--------------------------------------------------------------------------
    */

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES / HELPERS
    |--------------------------------------------------------------------------
    */

    /**
     * Scopes the query to the row of a given subscription.
     */
    public function scopeForSubscription(Builder $query, int $subscriptionId): Builder
    {
        return $query->where('subscription_id', $subscriptionId);
    }

    /**
     * Scale (bulk weighing) enabled for this business.
     */
    public function hasScaleEnabled(): bool
    {
        return (bool) $this->scale_enabled;
    }

    /**
     * Voice product entry (hands-free dictation) enabled for this business.
     */
    public function hasVoiceEnabled(): bool
    {
        return (bool) $this->voice_enabled;
    }
}
