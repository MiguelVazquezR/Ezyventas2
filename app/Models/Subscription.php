<?php

namespace App\Models;

use App\Enums\BillingPeriod;
use App\Enums\PlanItemType;
use App\Enums\SubscriptionPaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Billing\FiscalProfile;
use App\Models\Billing\PacAccount;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Subscription extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $fillable = [
        'business_name',
        'business_type_id',
        'commercial_name',
        'status',
        'contact_phone',
        'contact_email',
        'tax_id',
        'address',
        'slug',
        'onboarding_completed_at',
        'inactivity_warned_at',
        'data_purged_at',
        'demo_mode_enabled',
        'demo_mode_started_at',
        'demo_mode_disabled_at',
        'referrer_discount_active',
        // LEGACY: la facturación se deriva del módulo module_billing (billingEnabled()).
        // Columna conservada por compatibilidad; ya no se usa como gate.
        'facturacion_habilitada',
    ];

    protected $casts = [
        'address' => 'array',
        'onboarding_completed_at' => 'datetime',
        'inactivity_warned_at' => 'datetime',
        'data_purged_at' => 'datetime',
        'demo_mode_enabled' => 'boolean',
        'demo_mode_started_at' => 'datetime',
        'demo_mode_disabled_at' => 'datetime',
        'referrer_discount_active' => 'boolean',
        'facturacion_habilitada' => 'boolean', // LEGACY — ya no se usa como gate (ver billingEnabled())
        'status' => SubscriptionStatus::class,
    ];

    /**
     * Builds a slug no other account is using.
     *
     * The column is unique over the whole table and it is also the route key
     * (getRouteKeyName), so two businesses with the same name cannot share it:
     * the second signup would fail with an integrity error.
     */
    public static function generateUniqueSlug(string $businessName, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($businessName) ?: 'negocio';
        $slug = $baseSlug;
        $counter = 1;

        $query = static::query();

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        while ($query->clone()->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        return $slug;
    }

    /**
     * Whether the account is still showing the onboarding trial with demo
     * records. Every row created meanwhile is flagged as demo.
     */
    public function demoModeEnabled(): bool
    {
        return (bool) $this->demo_mode_enabled;
    }

    /**
     * Starts the trial. It can only happen once per account: after it has been
     * disabled the timestamp keeps it closed for good.
     */
    public function enableDemoMode(): bool
    {
        if ($this->demo_mode_enabled || $this->demo_mode_disabled_at !== null) {
            return false;
        }

        $this->update([
            'demo_mode_enabled' => true,
            'demo_mode_started_at' => now(),
        ]);

        return true;
    }

    /**
     * Closes the trial. One way on purpose: the demo data is purged, so there is
     * nothing left to show if it were turned on again.
     */
    public function markDemoModeDisabled(): void
    {
        $this->update([
            'demo_mode_enabled' => false,
            'demo_mode_disabled_at' => now(),
        ]);
    }
    
    protected $appends = [
        'computed_status',
    ];

    /**
     * Evalúa el estado real al vuelo basado en la vigencia de la suscripción.
     */
    public function getComputedStatusAttribute(): string
    {
        // A) Evitar N+1: Verificamos si existe la propiedad inyectada por subconsulta en los listados (Index)
        if (array_key_exists('latest_version_end_date', $this->attributes)) {
            if (!$this->latest_version_end_date) {
                return SubscriptionStatus::SUSPENDED->value;
            }
            $endDate = Carbon::parse($this->latest_version_end_date)->startOfDay();
            return $endDate->isPast() ? SubscriptionStatus::EXPIRED->value : SubscriptionStatus::ACTIVE->value;
        }

        // B) Fallback: Si se consulta un modelo individual (Ej: Detalles / Show)
        $latestVersion = $this->relationLoaded('versions') 
            ? $this->versions->sortByDesc('id')->first() 
            : $this->versions()->latest('id')->first();

        if (!$latestVersion) {
            return SubscriptionStatus::SUSPENDED->value;
        }

        $endDate = Carbon::parse($latestVersion->end_date)->startOfDay();
        return $endDate->isPast() ? SubscriptionStatus::EXPIRED->value : SubscriptionStatus::ACTIVE->value;
    }
    /*
    |--------------------------------------------------------------------------
    | LÓGICA DE NEGOCIO Y HELPERS (REFACTOR)
    |--------------------------------------------------------------------------
    */

    public function currentVersion()
    {
        return $this->versions()
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now()->startOfDay())
            ->latest('id')
            ->first();
    }

    public function getAvailableModuleNames(): array
    {
        $subscribedModuleKeys = $this->getActiveModuleKeys();

        return PlanItem::whereIn('key', $subscribedModuleKeys)
            ->where('type', PlanItemType::MODULE)
            ->pluck('name')
            ->all();
    }

    /**
     * Obtiene las claves de los módulos activos desde la última versión
     * que tenga items (contratada en la renovación/mejora más reciente).
     */
    public function getActiveModuleKeys(): array
    {
        $latestVersion = $this->versions()
            ->whereHas('items')
            ->latest('id')
            ->first();

        if (!$latestVersion) {
            $currentVersion = $this->currentVersion();
            if (!$currentVersion) return [];
            $latestVersion = $currentVersion;
        }

        return $latestVersion->items()
            ->where('item_type', 'module')
            ->pluck('item_key')
            ->all();
    }

    /**
     * Determina si la facturación está habilitada para esta suscripción.
     *
     * La facturación es un módulo adicional (module_billing): se activa
     * automáticamente cuando el suscriptor tiene contratado el módulo en
     * su versión activa. Reemplaza al antiguo flag manual
     * `facturacion_habilitada` (legacy).
     */
    public function billingEnabled(): bool
    {
        return in_array('module_billing', $this->getActiveModuleKeys(), true);
    }

    public function hasReachedProductLimit(int $additionalItems = 0): bool
    {
        $currentVersion = $this->currentVersion();
        $limitItem = $currentVersion ? $currentVersion->items()->where('item_key', 'limit_products')->first() : null;
        $limitProducts = $limitItem ? $limitItem->quantity : 50;

        if ($limitProducts === -1) return false;

        return ($this->products_count + $additionalItems) > $limitProducts;
    }

    /**
     * Determina si la suscripción ha alcanzado el límite de servicios.
     */
    public function hasReachedServiceLimit(int $additionalItems = 0): bool
    {
        $currentVersion = $this->currentVersion();
        $limitItem = $currentVersion ? $currentVersion->items()->where('item_key', 'limit_services')->first() : null;
        $limitServices = $limitItem ? $limitItem->quantity : 100;

        if ($limitServices === -1) {
            return false; // -1 significa ilimitado
        }

        return ($this->services_count + $additionalItems) > $limitServices;
    }

    /**
     * Obtiene los datos de límite y uso de usuarios para la suscripción actual.
     */
    public function getUserLimitData(): array
    {
        $currentVersion = $this->versions()->latest('start_date')->first();
        $limit = -1; // -1 significa ilimitado
        
        if ($currentVersion) {
            $limitItem = $currentVersion->items()->where('item_key', 'limit_users')->first();
            if ($limitItem) {
                $limit = $limitItem->quantity;
            }
        }
        
        $usage = $this->users()->count();
        
        return ['limit' => $limit, 'usage' => $usage];
    }

    /**
     * Determina si la suscripción ha alcanzado el límite de usuarios.
     */
    public function hasReachedUserLimit(): bool
    {
        $data = $this->getUserLimitData();
        
        if ($data['limit'] === -1) {
            return false;
        }

        return $data['usage'] >= $data['limit'];
    }

    /**
     * Calcula y devuelve las advertencias de expiración del plan para la interfaz.
     */
    public function getWarningData(): ?array
    {
        $currentVersionAll = $this->versions()->latest('id')->first();

        if (!$currentVersionAll) {
            return null;
        }

        $endDate = \Carbon\Carbon::parse($currentVersionAll->end_date)->startOfDay();
        $today = now()->startOfDay();
        $daysRemaining = $today->diffInDays($endDate, false);
        $warningThreshold = 5;

        if ($daysRemaining < 0) {
            return [
                'daysRemaining' => $daysRemaining,
                'endDate' => $endDate->translatedFormat('d \d\e F \d\e\l Y'),
                'message' => "La suscripción expiró el " . $endDate->translatedFormat('d \d\e F'),
                'isExpired' => true
            ];
        } 
        
        if ($daysRemaining <= $warningThreshold) {
            $message = $daysRemaining == 0
                ? "La suscripción vence hoy"
                : "La suscripción vence en {$daysRemaining} " . ($daysRemaining === 1 ? 'día' : 'días');

            return [
                'daysRemaining' => $daysRemaining,
                'endDate' => $endDate->translatedFormat('d \d\e F \d\e\l Y'),
                'message' => $message,
                'isExpired' => false
            ];
        }

        return null;
    }

    /**
     * Devuelve el estado actual de la suscripción (usado en el controlador Show)
     */
    public function getStatusData(): array
    {
        $currentVersion = $this->versions->first(); // Asumiendo que la relación ya viene ordenada
        $isExpired = true;
        $daysUntilExpiry = 0;
        $currentBillingPeriod = BillingPeriod::ANNUALLY;

        if ($currentVersion) {
            $endDate = Carbon::parse($currentVersion->end_date);
            $isExpired = $endDate->isPast();
            $daysUntilExpiry = !$isExpired ? now()->startOfDay()->diffInDays($endDate->startOfDay(), false) : 0;

            $firstItem = $currentVersion->items->first();
            if ($firstItem && $firstItem->billing_period) {
                $currentBillingPeriod = $firstItem->billing_period;
            }
        }

        return [
            'isExpired' => $isExpired,
            'daysUntilExpiry' => $daysUntilExpiry,
            'currentBillingPeriod' => $currentBillingPeriod,
        ];
    }

    public function getPendingPayment()
    {
        // Solo pagos por transferencia requieren revisión manual.
        // Los de MercadoPago se aprueban automáticamente vía webhook o paymentReturn.
        return $this->payments()
            ->where('status', SubscriptionPaymentStatus::PENDING)
            ->where('payment_method', '!=', 'mercadopago')
            ->latest('created_at')
            ->first();
    }

    public function getLastRejectedPayment()
    {
        $lastPayment = $this->payments()->latest('created_at')->first();
        return ($lastPayment && $lastPayment->status === SubscriptionPaymentStatus::REJECTED) ? $lastPayment : null;
    }

    /**
     * Calcula el costo mensual actual de la suscripción basado en la versión vigente.
     * Respeta el meta->quantity de cada plan item (precio por paquete de X unidades).
     */
    public function getCurrentMonthlyCost(): float
    {
        $currentVersion = $this->currentVersion();
        if (!$currentVersion) return 0;

        // Cargar items relacionados con sus plan items para obtener meta->quantity
        $items = $currentVersion->items;
        $planItems = PlanItem::whereIn('key', $items->pluck('item_key'))->get()->keyBy('key');

        $total = 0;
        foreach ($items as $item) {
            $planItem = $planItems->get($item->item_key);
            $packageSize = (int) (($planItem->meta['quantity'] ?? 1));

            // unit_price está en el período facturado (mensual o anual)
            $unitPrice = $item->billing_period?->value === BillingPeriod::ANNUALLY->value
                ? (float) $item->unit_price / 12
                : (float) $item->unit_price;

            // Para items por paquete, calcular precio por unidad
            $pricePerUnit = $unitPrice / max($packageSize, 1);

            $total += $pricePerUnit * (int) $item->quantity;
        }

        return round($total, 2);
    }

    /**
     * Compara los items de todas las versiones para determinar si hubo upgrades/downgrades.
     */
    public function getVersionsWithComparison()
    {
        $versions = $this->versions;

        // Cargar todos los PlanItem para obtener el meta (package size, etc.)
        $planItems = PlanItem::whereIn('key', $versions->flatMap(fn($v) => $v->items->pluck('item_key'))->unique())
            ->get()
            ->keyBy('key');

        return $versions->map(function ($version, $index) use ($versions, $planItems) {
            $previousVersion = $versions->get($index + 1);
            $previousItemsMap = $previousVersion ? $previousVersion->items->keyBy('item_key') : collect();

            $version->processed_items = $version->items->map(function ($newItem) use ($previousItemsMap, $planItems) {
                $previousItem = $previousItemsMap->get($newItem->item_key);
                $previousQuantity = $previousItem ? $previousItem->quantity : 0;
                $newQuantity = $newItem->quantity;
                
                $status = 'unchanged'; 
                if (!$previousItem) $status = 'new';
                elseif ($newQuantity > $previousQuantity) $status = 'upgraded';
                elseif ($newQuantity < $previousQuantity) $status = 'downgraded';

                $planItem = $planItems->get($newItem->item_key);
                $meta = $planItem ? $planItem->meta : [];
                $packageSize = (int) ($meta['quantity'] ?? 1);

                // unit_price es por paquete. Si meta.quantity > 1, calculamos precio por unidad individual
                $pricePerUnit = $newItem->unit_price / max($packageSize, 1);

                return [
                    'name' => $newItem->name,
                    'quantity' => $newQuantity,
                    'billing_period' => $newItem->billing_period,
                    'unit_price' => $newItem->unit_price,
                    'status' => $status,
                    'previous_quantity' => $previousQuantity,
                    'item_key' => $newItem->item_key,
                    'item_type' => $newItem->item_type,
                    'meta' => $meta,
                    'package_size' => $packageSize,
                    'price_per_unit' => round($pricePerUnit, 4),
                ];
            });

            return $version;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | RELACIONES Y MEDIA
    |--------------------------------------------------------------------------
    */

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('fiscal-documents')->singleFile();

        $this->addMediaCollection('logo')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * Convenience accessor for the subscription logo URL.
     */
    public function getLogoUrlAttribute(): ?string
    {
        return $this->getFirstMediaUrl('logo') ?: null;
    }

    public function printTemplates(): HasMany { return $this->hasMany(PrintTemplate::class); }
    public function bankAccounts(): HasMany { return $this->hasMany(BankAccount::class); }
    public function fiscalProfiles(): HasMany { return $this->hasMany(FiscalProfile::class); }

    /**
     * PAC login accounts belonging to this subscription.
     */
    public function pacAccounts(): HasMany { return $this->hasMany(PacAccount::class); }
    public function getRouteKeyName(): string { return 'slug'; }
    public function users(): HasManyThrough { return $this->hasManyThrough(User::class, Branch::class); }
    public function cashRegisters(): HasManyThrough { return $this->hasManyThrough(CashRegister::class, Branch::class); }
    public function products(): HasManyThrough { return $this->hasManyThrough(Product::class, Branch::class); }
    
    public function getProductsCountAttribute()
    {
        $simpleProducts = $this->products()->doesntHave('productAttributes')->count();
        $variantsCount = ProductAttribute::whereIn('product_id', $this->products()->pluck('products.id'))->count();
        return $simpleProducts + $variantsCount;
    }

    public function services(): HasManyThrough { return $this->hasManyThrough(Service::class, Branch::class); }
    
    public function getServicesCountAttribute()
    {
        $simpleServices = $this->services()->doesntHave('variants')->count();
        $variantsCount = ServiceVariant::whereIn('service_id', $this->services()->pluck('services.id'))->count();
        return $simpleServices + $variantsCount;
    }

    public function branches(): HasMany { return $this->hasMany(Branch::class, 'subscription_id'); }
    public function storeConfig(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(StoreConfig::class, 'subscription_id'); }
    public function versions(): HasMany { return $this->hasMany(SubscriptionVersion::class, 'subscription_id'); }
    
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(SubscriptionPayment::class, SubscriptionVersion::class, 'subscription_id', 'subscription_version_id');
    }

    public function expenses(): HasManyThrough { return $this->hasManyThrough(Expense::class, Branch::class); }
    public function settings(): MorphMany { return $this->morphMany(SettingValue::class, 'configurable'); }

    public function referralUsageAsReferred(): HasOne
    {
        return $this->hasOne(ReferralUsage::class, 'referred_subscription_id');
    }

    /**
     * Cupón de referido que todavía no produce premio válido:
     *  - guardado al registrarse ('trial'/'expired') sin ningún pago aún, o
     *  - cuyo primer pago fue rechazado y puede reintentarse (se re-aplica).
     * Se hace definitivamente válido cuando la suscripción logra su primer pago.
     */
    public function pendingRegistrationReferral(): ?ReferralUsage
    {
        return $this->referralUsageAsReferred()
            ->where(function ($query) {
                $query->whereIn('reward_status', [ReferralUsage::STATUS_TRIAL, ReferralUsage::STATUS_EXPIRED])
                    ->whereNull('subscription_payment_id')
                    ->orWhere(function ($rejected) {
                        $rejected->where('reward_status', ReferralUsage::STATUS_PENDING)
                            ->whereHas('payment', fn($payment) =>
                                $payment->where('status', \App\Enums\SubscriptionPaymentStatus::REJECTED)
                            );
                    });
            })
            ->latest('id')
            ->first();
    }

    public function hasPendingRegistrationReferral(): bool
    {
        return $this->pendingRegistrationReferral() !== null;
    }

    /**
     * Calcula dinámicamente el % total de descuento continuo que esta suscripción
     * recibe por todos sus referidos activos. Acumula el % de cada referido activo.
     */
    public function getReferrerActiveDiscountPct(): float
    {
        $userIds = $this->users()->pluck('users.id');

        if ($userIds->isEmpty()) {
            return 0;
        }

        return (float) ReferralUsage::whereIn('referral_code_id', function ($query) use ($userIds) {
                $query->select('id')
                    ->from('referral_codes')
                    ->whereIn('user_id', $userIds);
            })
            ->whereIn('reward_status', [ReferralUsage::STATUS_PENDING, ReferralUsage::STATUS_PAID])
            ->whereHas('referredSubscription', fn($q) =>
                $q->whereHas('versions', fn($v) => $v->where('end_date', '>=', now()->startOfDay()))
            )
            ->sum('referrer_ongoing_discount_pct');
    }

    /**
     * Obtiene el límite y uso de tokens de IA para el mes actual.
     * Solo aplica si la suscripción tiene activo el módulo module_ai_agent.
     * El límite se lee de la configuración por suscripción (ai.token_limit), con fallback a 2,000,000.
     */
    public function getAiCreditLimitData(): array
    {
        $activeModules = $this->getActiveModuleKeys();

        if (! in_array('module_ai_agent', $activeModules)) {
            return [
                'limit'      => 0,
                'usage'      => 0,
                'remaining'  => 0,
                'percentage' => 0,
            ];
        }

        $limit = (int) (\App\Models\SettingDefinition::where('key', 'ai.token_limit')->value('default_value')
            ?: config('ai-agent.default_monthly_tokens', 2_000_000));

        $usage = \App\Models\AiUsageMonthly::where('subscription_id', $this->id)
            ->where('year', now()->year)
            ->where('month', now()->month)
            ->first();

        $usedTokens = (int) ($usage?->total_tokens ?? 0);

        return [
            'limit'      => $limit,
            'usage'      => $usedTokens,
            'remaining'  => max(0, $limit - $usedTokens),
            'percentage' => $limit > 0 ? min(100, round(($usedTokens / $limit) * 100, 1)) : 0,
        ];
    }

    /**
     * Get a setting value for this subscription, falling back to the definition default.
     */
    public function getSettingValue(string $key, mixed $default = null): mixed
    {
        $definition = \App\Models\SettingDefinition::where('key', $key)->first();

        if (! $definition) {
            return $default;
        }

        $value = $this->settings()
            ->where('setting_definition_id', $definition->id)
            ->value('value');

        return $value ?? $definition->default_value ?? $default;
    }

    /**
     * Check if this subscription has the AI Agent module active.
     */
    public function hasAiAgentModule(): bool
    {
        return in_array('module_ai_agent', $this->getActiveModuleKeys());
    }
}