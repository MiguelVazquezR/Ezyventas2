<?php

namespace App\Services\SmartCheckout;

use App\Models\SmartPosSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Reads and writes the smart checkout preferences of a subscription: the bulk
 * scale settings and the on/off flags of the module (scale, voice product entry).
 *
 * Two rules shape this service:
 *
 * 1. **Everything is off by default.** No row means "every feature disabled";
 *    the fallback object is never persisted.
 * 2. **A pending migration must not break the POS.** On an installation where
 *    `smartpos_settings` does not exist yet, every read logs a warning and
 *    returns the disabled defaults instead of throwing (see forSubscription()).
 */
class SmartPosSettingsService
{
    /**
     * Units the bulk scale can weigh. Compared normalised (trim + lowercase),
     * because `products.measure_unit` is free text: "Kg", "kg ", "KGS" all mean
     * the same. Matches decision D3 (Kg / Grs) plus the usual abbreviations.
     */
    public const WEIGHT_UNITS = ['kg', 'kgs', 'g', 'gr', 'grs'];

    /** Readings averaged before a weight is considered stable. */
    public const DEFAULT_STABILITY_READINGS = 5;

    /** Allowed deviation, in grams, between consecutive readings. */
    public const DEFAULT_STABILITY_TOLERANCE_G = 3;

    /** Unit the scale reports. */
    public const DEFAULT_SCALE_UNIT = 'kg';

    /** Driver used until a profile configures Web Serial. */
    public const DEFAULT_SCALE_DRIVER = 'simulated';

    /**
     * True once a read found the table missing. Keeps a single request from
     * hammering the database (and the log) with the same failing query.
     */
    private bool $tableUnavailable = false;

    /*
    |--------------------------------------------------------------------------
    | LECTURA
    |--------------------------------------------------------------------------
    */

    /**
     * Preferences of the subscription, or the disabled defaults when there is no
     * row yet (or the table is not migrated on this installation).
     */
    public function forSubscription(int $subscriptionId): SmartPosSetting
    {
        if ($subscriptionId <= 0) {
            return $this->defaults(0);
        }

        if ($this->tableUnavailable) {
            return $this->defaults($subscriptionId);
        }

        try {
            $settings = SmartPosSetting::query()
                ->forSubscription($subscriptionId)
                ->first();
        } catch (QueryException $exception) {
            // Deployment where the migration is pending: the POS must keep
            // working with the features turned off.
            $this->tableUnavailable = true;

            Log::warning('No se pudo leer la configuración de la báscula; se usan los valores por defecto (todo apagado).', [
                'subscription_id' => $subscriptionId,
                'error' => $exception->getMessage(),
            ]);

            return $this->defaults($subscriptionId);
        }

        return $settings ?? $this->defaults($subscriptionId);
    }

    /**
     * Whether the bulk scale is enabled for the business of this user.
     */
    public function scaleEnabledFor(?User $user): bool
    {
        return $this->flagFor($user, 'scale_enabled');
    }

    /**
     * Whether the voice product entry is enabled for the business of this user.
     */
    public function voiceEnabledFor(?User $user): bool
    {
        return $this->flagFor($user, 'voice_enabled');
    }

    /**
     * Scale settings of the user's business, always complete: stored values are
     * merged over the defaults so the frontend never has to guess a threshold.
     *
     * @return array<string, mixed>
     */
    public function scaleSettingsFor(?User $user): array
    {
        $subscriptionId = $this->subscriptionIdFor($user);

        if ($subscriptionId === null) {
            return $this->defaultScaleSettings();
        }

        return $this->scaleSettingsForSubscription($subscriptionId);
    }

    /**
     * @return array<string, mixed>
     */
    public function scaleSettingsForSubscription(int $subscriptionId): array
    {
        return $this->normalizeScaleSettings(
            $this->forSubscription($subscriptionId)->scale_settings,
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ESCRITURA
    |--------------------------------------------------------------------------
    */

    /**
     * Persists the scale settings of one subscription.
     *
     * The subscription comes from the authenticated user (never from the
     * payload), so a tenant can only ever write its own row.
     *
     * @param  array<string, mixed>  $data  Either the settings themselves or `['scale_settings' => [...]]`.
     */
    public function updateScale(int $subscriptionId, array $data): SmartPosSetting
    {
        if ($subscriptionId <= 0) {
            throw new InvalidArgumentException('Se requiere una suscripción válida para guardar la configuración de la báscula.');
        }

        // Never trust a subscription id coming from the payload.
        unset($data['subscription_id']);

        $settingsData = is_array($data['scale_settings'] ?? null)
            ? $data['scale_settings']
            : $data;

        $attributes = [
            'scale_settings' => $this->normalizeScaleSettings($settingsData),
        ];

        // Optional: lets the same call switch the feature on/off once the
        // business has enabled it from the settings panel.
        if (array_key_exists('scale_enabled', $data)) {
            $attributes['scale_enabled'] = (bool) $data['scale_enabled'];
        }

        return SmartPosSetting::query()->updateOrCreate(
            ['subscription_id' => $subscriptionId],
            $attributes,
        );
    }

    /**
     * Turns the scale and/or the voice product entry on/off ("activar o desactivar
     * en cualquier momento desde el módulo Punto de venta", decision D2).
     *
     * Only the flags present in the payload are written: `scale_settings` is
     * preserved, a flag left out keeps its stored value, and a row that does not
     * exist yet is created with the rest of the columns on their defaults.
     *
     * @param  array{scale_enabled?: bool, voice_enabled?: bool}  $preferences
     */
    public function updatePreferences(int $subscriptionId, array $preferences): SmartPosSetting
    {
        if ($subscriptionId <= 0) {
            throw new InvalidArgumentException('Se requiere una suscripción válida para guardar las preferencias.');
        }

        // Never trust a subscription id coming from the payload.
        unset($preferences['subscription_id']);

        $attributes = [];

        foreach (['scale_enabled', 'voice_enabled'] as $flag) {
            if (array_key_exists($flag, $preferences)) {
                $attributes[$flag] = (bool) $preferences[$flag];
            }
        }

        return SmartPosSetting::query()
            ->updateOrCreate(
                ['subscription_id' => $subscriptionId],
                $attributes,
            )
            // Read back the row so the response also carries the column defaults
            // when the preferences are stored for the first time.
            ->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | DEFAULTS / NORMALIZACIÓN
    |--------------------------------------------------------------------------
    */

    /**
     * Scale settings every tenant has before configuring anything:
     *
     * ```json
     * {
     *   "active_profile_id": null,
     *   "profiles": [],
     *   "stability": { "readings": 5, "tolerance_g": 3 },
     *   "unit": "kg",
     *   "driver": "simulated"
     * }
     * ```
     *
     * @return array<string, mixed>
     */
    public function defaultScaleSettings(): array
    {
        return [
            'active_profile_id' => null,
            'profiles' => [],
            'stability' => [
                'readings' => self::DEFAULT_STABILITY_READINGS,
                'tolerance_g' => self::DEFAULT_STABILITY_TOLERANCE_G,
            ],
            'unit' => self::DEFAULT_SCALE_UNIT,
            'driver' => self::DEFAULT_SCALE_DRIVER,
        ];
    }

    /**
     * Completes (and orders) whatever is stored so the API contract never
     * changes shape, even if an old row lacks one of the keys.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, mixed>
     */
    public function normalizeScaleSettings(?array $stored): array
    {
        $defaults = $this->defaultScaleSettings();
        $stored = $stored ?? [];

        $storedStability = is_array($stored['stability'] ?? null) ? $stored['stability'] : [];
        $storedProfiles = is_array($stored['profiles'] ?? null) ? $stored['profiles'] : [];

        return [
            'active_profile_id' => $stored['active_profile_id'] ?? $defaults['active_profile_id'],
            'profiles' => array_values($storedProfiles),
            'stability' => [
                'readings' => (int) ($storedStability['readings'] ?? $defaults['stability']['readings']),
                'tolerance_g' => (int) ($storedStability['tolerance_g'] ?? $defaults['stability']['tolerance_g']),
            ],
            'unit' => $stored['unit'] ?? $defaults['unit'],
            'driver' => $stored['driver'] ?? $defaults['driver'],
        ];
    }

    /**
     * A non-persisted settings object with every feature off.
     */
    private function defaults(int $subscriptionId): SmartPosSetting
    {
        $settings = new SmartPosSetting([
            'scale_enabled' => false,
            'voice_enabled' => false,
        ]);

        if ($subscriptionId > 0) {
            $settings->subscription_id = $subscriptionId;
        }

        $settings->scale_settings = $this->defaultScaleSettings();

        return $settings;
    }

    /**
     * Business of the user: always resolved from the authenticated user, never
     * from the request.
     */
    private function subscriptionIdFor(?User $user): ?int
    {
        $subscriptionId = $user?->branch?->subscription_id;

        return $subscriptionId ? (int) $subscriptionId : null;
    }

    private function flagFor(?User $user, string $flag): bool
    {
        $subscriptionId = $this->subscriptionIdFor($user);

        if ($subscriptionId === null) {
            return false;
        }

        return (bool) $this->forSubscription($subscriptionId)->getAttribute($flag);
    }

    /*
    |--------------------------------------------------------------------------
    | UNIDADES
    |--------------------------------------------------------------------------
    */

    /**
     * Whether a `products.measure_unit` value is a weight unit (case/space
     * insensitive), i.e. whether the product can be weighed on the scale.
     */
    public static function isWeightUnit(?string $unit): bool
    {
        if ($unit === null) {
            return false;
        }

        return in_array(strtolower(trim($unit)), self::WEIGHT_UNITS, true);
    }
}
