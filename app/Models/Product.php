<?php

namespace App\Models;

use App\Traits\HasSubscription;
use App\Traits\TracksDemoMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Product extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, LogsActivity, HasSubscription, TracksDemoMode;

    protected $fillable = [
        'name', 'description', 'sku', 'sat_product_code', 'sat_unit_code', 'selling_price', 'price_tiers', 'cost_price',
        'category_id', 'provider_id', 'brand_id', 'branch_id', 'global_product_id',
        'measure_unit', 'currency', 'show_online', 'online_price', 'show_in_pos',
        'slug', 'delivery_days', 'tags', 'is_featured', 'is_on_sale', 'sale_price',
        'sale_start_date', 'sale_end_date', 'weight', 'length', 'width', 'height',
        'requires_shipping', 'view_count', 'purchase_count', 'is_bulk',
        'is_demo', 'created_at'
    ];

   protected function casts(): array
{
        return [
            'selling_price' => 'decimal:2',
            'price_tiers' => 'array', // <-- ESTA LÍNEA ES LA CLAVE
            'cost_price' => 'decimal:2',
            'online_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'show_in_pos' => 'boolean',
            'show_online' => 'boolean',
            'is_featured' => 'boolean',
            'is_on_sale' => 'boolean',
            'is_demo' => 'boolean',
            'requires_shipping' => 'boolean',
            'sale_start_date' => 'datetime',
            'sale_end_date' => 'datetime',
            'tags' => 'array',
            'weight' => 'decimal:2',
            'length' => 'decimal:2',
            'width' => 'decimal:2',
            'height' => 'decimal:2',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'sku', 'selling_price', 'show_in_pos', 'created_at'])
            ->setDescriptionForEvent(fn(string $eventName) => "El producto ha sido {$this->translateEventName($eventName)}")
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    private function translateEventName(string $eventName): string
    {
        return match($eventName) {
            'created' => 'creado',
            'updated' => 'actualizado',
            'deleted' => 'eliminado',
            default => $eventName,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | MEDIA COLLECTIONS
    |--------------------------------------------------------------------------
    */

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('product-general-images');
        $this->addMediaCollection('product-variant-images');
    }

    /*
    |--------------------------------------------------------------------------
    | LÓGICA DE NEGOCIO: GESTIÓN DE STOCK (REFACTOR)
    |--------------------------------------------------------------------------
    */

    /**
     * Punto de entrada principal. Determina si aplica el stock a sí mismo o a sus componentes (Kit).
     */
    public function processStockChange(int $branchId, float $quantity, string $action, ?User $user, string $logNote, ?array $extraContext = null): void
    {
        $this->loadMissing('components.componentable');
        
        $isComposite = $this->components && $this->components->isNotEmpty();

        if ($isComposite) {
            foreach ($this->components as $component) {
                // Cantidad total a descontar/reservar del componente
                $qtyToProcess = $quantity * $component->quantity;
                // Polimorfismo: Llama al mismo método, ya sea en un Product simple o ProductAttribute
                if($component->componentable) {
                    $component->componentable->applyDirectStockChange($branchId, $qtyToProcess, $action, $user, $logNote . " (Componente)", $extraContext);
                }
            }
        } else {
            // Producto Simple (Sin Kit)
            $this->applyDirectStockChange($branchId, $quantity, $action, $user, $logNote, $extraContext);
        }
    }

    /**
     * Aplica el cambio físico en la BD a la tabla pivote de sucursales.
     */
    public function applyDirectStockChange(int $branchId, float $quantity, string $action, ?User $user, string $logNote, ?array $extraContext = null): void
    {
        $query = DB::table('branch_product')
            ->where('product_id', $this->id)
            ->where('branch_id', $branchId);

        // Determine which stock field is being modified
        $stockField = match ($action) {
            'reserve', 'release_reserve' => 'reserved_stock',
            default => 'current_stock',
        };

        // Capture "before" values
        $beforeRecord = DB::table('branch_product')
            ->where('product_id', $this->id)
            ->where('branch_id', $branchId)
            ->first();
        $stockBefore = $beforeRecord ? (float) $beforeRecord->{$stockField} : 0;
        $currentBefore = $beforeRecord ? (float) $beforeRecord->current_stock : 0;
        $reservedBefore = $beforeRecord ? (float) $beforeRecord->reserved_stock : 0;
        $availableBefore = max(0, $currentBefore - $reservedBefore);

        $qtyChangedLog = 0;

        switch ($action) {
            case 'reserve':
                $query->increment('reserved_stock', $quantity);
                $qtyChangedLog = $quantity;
                break;
            case 'deduct': // Venta directa
                $query->decrement('current_stock', $quantity);
                $qtyChangedLog = -$quantity;
                break;
            case 'restock': // Devoluciones
                $query->increment('current_stock', $quantity);
                $qtyChangedLog = $quantity;
                break;
            case 'finalize_reserve': // Cuando el apartado se liquida
                $query->decrement('reserved_stock', $quantity);
                $query->decrement('current_stock', $quantity);
                $qtyChangedLog = -$quantity;
                break;
            case 'release_reserve': // Cancelar apartado
                $query->decrement('reserved_stock', $quantity);
                $qtyChangedLog = -$quantity; // Log registra que la reserva bajó
                break;
        }

        // Capture "after" values
        $afterRecord = DB::table('branch_product')
            ->where('product_id', $this->id)
            ->where('branch_id', $branchId)
            ->first();
        $stockAfter = $afterRecord ? (float) $afterRecord->{$stockField} : 0;
        $currentAfter = $afterRecord ? (float) $afterRecord->current_stock : 0;
        $reservedAfter = $afterRecord ? (float) $afterRecord->reserved_stock : 0;
        $availableAfter = max(0, $currentAfter - $reservedAfter);

        if ($qtyChangedLog != 0) {
            $properties = [
                'quantity_changed' => $qtyChangedLog,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'stock_field' => $stockField,
                'current_before' => $currentBefore,
                'current_after' => $currentAfter,
                'reserved_before' => $reservedBefore,
                'reserved_after' => $reservedAfter,
                'available_before' => $availableBefore,
                'available_after' => $availableAfter,
            ];

            if (!empty($extraContext)) {
                $properties = array_merge($properties, $extraContext);
            }

            activity()->performedOn($this)
                ->causedBy($user)
                ->event('stock_update')
                ->withProperties($properties)
                ->log($logNote);
        }
    }

    // Wrappers semánticos para el Servicio de Transacciones
    public function reserveStock(int $branchId, float $qty, ?User $user, string $note, ?array $extraContext = null) { $this->processStockChange($branchId, $qty, 'reserve', $user, $note, $extraContext); }
    public function deductStock(int $branchId, float $qty, ?User $user, string $note, ?array $extraContext = null) { $this->processStockChange($branchId, $qty, 'deduct', $user, $note, $extraContext); }
    public function restock(int $branchId, float $qty, ?User $user, string $note, ?array $extraContext = null) { $this->processStockChange($branchId, $qty, 'restock', $user, $note, $extraContext); }
    public function finalizeLayawayStock(int $branchId, float $qty, ?User $user, string $note, ?array $extraContext = null) { $this->processStockChange($branchId, $qty, 'finalize_reserve', $user, $note, $extraContext); }
    public function releaseLayawayStock(int $branchId, float $qty, ?User $user, string $note, ?array $extraContext = null) { $this->processStockChange($branchId, $qty, 'release_reserve', $user, $note, $extraContext); }


    /* -----------------------------------------------------------------
     | RELACIONES
     | ----------------------------------------------------------------- */
    
    public function promotionRules(): MorphToMany { return $this->morphToMany(Promotion::class, 'itemable', 'promotion_rules'); }
    public function promotionEffects(): MorphToMany { return $this->morphToMany(Promotion::class, 'itemable', 'promotion_effects'); }
    public function getPromotionsAttribute() { return $this->promotionRules->merge($this->promotionEffects)->unique('id')->values(); }
    public function globalProduct(): BelongsTo { return $this->belongsTo(GlobalProduct::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function provider(): BelongsTo { return $this->belongsTo(Provider::class); }
    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function reviews(): HasMany { return $this->hasMany(ProductReview::class); }
    public function transactionItems(): MorphMany { return $this->morphMany(TransactionItem::class, 'itemable'); }
    public function productAttributes(): HasMany { return $this->hasMany(ProductAttribute::class); }
    
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_product')
            ->using(BranchProduct::class)
            ->withPivot(['current_stock', 'reserved_stock', 'min_stock', 'max_stock', 'location'])
            ->withTimestamps();
    }

    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class, 'composite_product_id');
    }

    /* -----------------------------------------------------------------
     | SCOPES DE LISTADO (filtros compartidos con la vista Index)
     | ----------------------------------------------------------------- */

    /**
     * Available stock of a product in one branch, expressed as SQL so it can be
     * compared inside WHERE clauses:
     * - Products with variants: sum of (current - reserved) of their variants.
     * - Plain products: (current - reserved) of the branch_product pivot.
     *
     * Expects the branch id as a binding for both sub-queries.
     */
    public static function availableStockSql(): string
    {
        return "CASE WHEN EXISTS (
                    SELECT 1 FROM product_attributes pa2 WHERE pa2.product_id = products.id
                )
                THEN COALESCE((
                    SELECT SUM(bpa.current_stock - bpa.reserved_stock)
                    FROM product_attributes pa
                    JOIN branch_product_attribute bpa
                        ON bpa.product_attribute_id = pa.id AND bpa.branch_id = ?
                    WHERE pa.product_id = products.id
                ), 0)
                ELSE COALESCE((
                    SELECT bp.current_stock - bp.reserved_stock
                    FROM branch_product bp
                    WHERE bp.product_id = products.id AND bp.branch_id = ?
                ), 0)
                END";
    }

    /**
     * Filters by stock level in the given branch: `low` (above zero but at or
     * below the minimum) or `out` (zero or negative available stock).
     */
    public function scopeStockLevel(Builder $query, int $branchId, string $level): Builder
    {
        $available = self::availableStockSql();

        if ($level === 'out') {
            return $query->whereRaw("{$available} <= 0", [$branchId, $branchId]);
        }

        if ($level === 'low') {
            $minStock = "(SELECT bp3.min_stock FROM branch_product bp3
                WHERE bp3.product_id = products.id AND bp3.branch_id = ?)";

            return $query->whereRaw(
                "{$available} > 0 AND {$available} <= COALESCE({$minStock}, 0)",
                [$branchId, $branchId, $branchId, $branchId, $branchId]
            );
        }

        return $query;
    }

    /** Products that currently have reserved stock in the branch. */
    public function scopeWithReservedStock(Builder $query, int $branchId): Builder
    {
        return $query->where(function ($q) use ($branchId) {
            $q->whereExists(function ($sub) use ($branchId) {
                $sub->selectRaw('1')
                    ->from('branch_product')
                    ->whereColumn('branch_product.product_id', 'products.id')
                    ->where('branch_product.branch_id', $branchId)
                    ->where('branch_product.reserved_stock', '>', 0);
            })->orWhereExists(function ($sub) use ($branchId) {
                $sub->selectRaw('1')
                    ->from('product_attributes')
                    ->join('branch_product_attribute', 'branch_product_attribute.product_attribute_id', '=', 'product_attributes.id')
                    ->whereColumn('product_attributes.product_id', 'products.id')
                    ->where('branch_product_attribute.branch_id', $branchId)
                    ->where('branch_product_attribute.reserved_stock', '>', 0);
            });
        });
    }

    /** Products without reserved stock in the branch. */
    public function scopeWithoutReservedStock(Builder $query, int $branchId): Builder
    {
        return $query->where(function ($q) use ($branchId) {
            $q->whereNotExists(function ($sub) use ($branchId) {
                $sub->selectRaw('1')
                    ->from('branch_product')
                    ->whereColumn('branch_product.product_id', 'products.id')
                    ->where('branch_product.branch_id', $branchId)
                    ->where('branch_product.reserved_stock', '>', 0);
            })->whereNotExists(function ($sub) use ($branchId) {
                $sub->selectRaw('1')
                    ->from('product_attributes')
                    ->join('branch_product_attribute', 'branch_product_attribute.product_attribute_id', '=', 'product_attributes.id')
                    ->whereColumn('product_attributes.product_id', 'products.id')
                    ->where('branch_product_attribute.branch_id', $branchId)
                    ->where('branch_product_attribute.reserved_stock', '>', 0);
            });
        });
    }

    /* -----------------------------------------------------------------
     | LOGICA DE NEGOCIO Y ACCESORES (REFACTORIZADA)
     | ----------------------------------------------------------------- */

    /**
     * Extrae el stock de la sucursal indicada desde la tabla pivote 
     * y lo asigna como atributos dinámicos del modelo.
     */
    public function loadStockForBranch(int $branchId): self
    {
        $branchPivot = $this->branches->where('id', $branchId)->first()?->pivot;

        $this->current_stock = $branchPivot ? $branchPivot->current_stock : 0;
        $this->reserved_stock = $branchPivot ? $branchPivot->reserved_stock : 0;
        $this->available_stock = max(0, $this->current_stock - $this->reserved_stock);
        $this->min_stock = $branchPivot ? $branchPivot->min_stock : null;
        $this->max_stock = $branchPivot ? $branchPivot->max_stock : null;
        $this->location = $branchPivot ? $branchPivot->location : null;

        // Propagar a variantes si están cargadas
        if ($this->relationLoaded('productAttributes')) {
            $this->productAttributes->each(fn($variant) => $variant->loadStockForBranch($branchId));
        }

        return $this;
    }

    /**
     * Accesor para entregar los componentes (Kits/Combos) formateados
     * listos para ser consumidos por el Frontend (Vue).
     */
    public function getFormattedComponentsAttribute(): \Illuminate\Support\Collection
    {
        return $this->components->map(function ($component) {
            $itemable = $component->componentable;

            if ($component->componentable_type === ProductAttribute::class) {
                // Es una variante
                $parent = $itemable->product;
                $name = $parent->name . ' - ' . implode(' ', array_values($itemable->attributes ?? []));
                $sku = $itemable->sku_suffix ?: $parent->sku;
                $price = $parent->selling_price + $itemable->selling_price_modifier;
            } else {
                // Es un producto simple
                $name = $itemable->name;
                $sku = $itemable->sku;
                $price = $itemable->selling_price;
            }

            return [
                'id' => $component->componentable_id,
                'type' => $component->componentable_type,
                'name' => $name,
                'sku' => $sku,
                'price' => (float) $price,
                'quantity' => (float) $component->quantity,
            ];
        });
    }

    /**
     * Sincroniza los elementos que componen un producto Kit/Composite.
     */
    public function syncComponents(array $compositeItems = []): void
    {
        $this->components()->delete();
        
        if (empty($compositeItems)) {
            return;
        }

        $componentsData = array_map(fn($item) => [
            'componentable_id' => $item['id'],
            'componentable_type' => $item['type'],
            'quantity' => $item['quantity'],
        ], $compositeItems);

        $this->components()->createMany($componentsData);
    }
}