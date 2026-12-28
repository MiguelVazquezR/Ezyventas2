<?php

namespace App\Models;

use App\Traits\HasSubscription;
use App\Traits\TracksDemoMode;
use App\Enums\TransactionChannel;
use App\Enums\TransactionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Transaction extends Model
{
    use HasFactory, LogsActivity, HasSubscription, TracksDemoMode;

    protected $fillable = [
        'folio', 'customer_id', 'contact_info', 'branch_id', 'user_id',
        'cash_register_session_id', 'transactionable_id', 'transactionable_type',
        'status', 'delivery_status', 'channel', 'subtotal', 'shipping_cost', 
        'total_discount', 'total_tax', 'currency', 'notes', 'shipping_address', 
        'status_changed_at', 'invoiced', 'layaway_expiration_date', 'delivery_date', 
        'refund_amount', 'refunded_at', 'refunded_by',
        'is_demo', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TransactionStatus::class,
            'channel' => TransactionChannel::class,
            'subtotal' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'total_discount' => 'decimal:2',
            'total_tax' => 'decimal:2',
            'status_changed_at' => 'datetime',
            'refund_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'invoiced' => 'boolean',
            'is_demo' => 'boolean',
            'layaway_expiration_date' => 'date',
            'delivery_date' => 'datetime',
            'contact_info' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'delivery_status'])
            ->setDescriptionForEvent(fn(string $eventName) => "La transacción ha sido {$this->translateEventName($eventName)}")
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    private function translateEventName(string $eventName): string
    {
        return ['created' => 'creada', 'updated' => 'actualizada', 'deleted' => 'eliminada'][$eventName] ?? $eventName;
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESORES Y MUTADORES (REFACTOR)
    |--------------------------------------------------------------------------
    */
    protected $appends = ['total', 'total_paid', 'remaining_due'];

    protected function total(): Attribute
    {
        return Attribute::make(
            get: fn() => ($this->subtotal - $this->total_discount) + $this->total_tax + ($this->shipping_cost ?? 0),
        );
    }

    // NUEVO: Calcula cuánto se ha pagado en total
    protected function totalPaid(): Attribute
    {
        return Attribute::make(
            get: fn() => (float) $this->payments()->sum('amount'),
        );
    }

    // NUEVO: Calcula cuánto falta por pagar. A voided sale (cancelled or
    // refunded) owes nothing, so its pending balance is zero.
    protected function remainingDue(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->isVoided() ? 0.0 : max(0, $this->total - $this->total_paid),
        );
    }

    /**
     * Voided sale: cancelled or refunded. Neither the pending balance nor the
     * customer debt counts for it.
     */
    public function isVoided(): bool
    {
        return in_array($this->status, [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED], true);
    }

    // NUEVO: Método helper de estado
    public function isFullyPaid(): bool
    {
        return $this->remaining_due <= 0.01;
    }

    /**
     * The goods still have to be handed to the customer. A paid order keeps this
     * true: paying settles the money, it does not deliver the order, so the sale
     * stays on the board until someone marks it as delivered.
     */
    public function isAwaitingDelivery(): bool
    {
        if (in_array($this->status, [TransactionStatus::TO_DELIVER, TransactionStatus::IN_TRANSIT], true)) {
            return true;
        }

        return $this->status === TransactionStatus::COMPLETED
            && $this->delivery_status !== null
            && $this->delivery_status !== 'delivered';
    }

    /**
     * Indica si la transacción es un PEDIDO (creado en el POS con entrega).
     * Todo pedido exige delivery_date, por lo que es un discriminador confiable.
     */
    public function isOrder(): bool
    {
        return $this->delivery_date !== null
            || in_array($this->status, [TransactionStatus::TO_DELIVER, TransactionStatus::IN_TRANSIT, TransactionStatus::DELIVERED_UNPAID], true);
    }

    /*
    |--------------------------------------------------------------------------
    | GENERADORES DE FOLIO (Movidos desde el Service)
    |--------------------------------------------------------------------------
    */
    public static function generateFolio(int $branchId): string
    {
        $lastTransaction = self::where('branch_id', $branchId)
            ->where('folio', 'LIKE', 'V-%')
            ->orderBy('id', 'desc')
            ->first();

        $sequence = $lastTransaction ? ((int) substr($lastTransaction->folio, 2)) + 1 : 1;
        return 'V-' . str_pad($sequence, 3, '0', STR_PAD_LEFT);
    }

    public static function generateBalancePaymentFolio(int $branchId): string
    {
        $lastTransaction = self::where('branch_id', $branchId)
            ->where('folio', 'like', 'ABONO-%')
            ->orderByRaw('CAST(SUBSTRING(folio, 7) AS UNSIGNED) DESC')
            ->first();

        $sequence = $lastTransaction ? ((int) substr($lastTransaction->folio, 6)) + 1 : 1;
        return 'ABONO-' . str_pad($sequence, 3, '0', STR_PAD_LEFT);
    }

    /*
    |--------------------------------------------------------------------------
    | RELACIONES
    |--------------------------------------------------------------------------
    */
    public function transactionable(): MorphTo { return $this->morphTo(); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function refundedBy(): BelongsTo { return $this->belongsTo(User::class, 'refunded_by'); }
    public function cashRegisterSession(): BelongsTo { return $this->belongsTo(CashRegisterSession::class); }
    public function items(): HasMany { return $this->hasMany(TransactionItem::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
    public function invoice(): HasOne {
        // latestOfMany: si hay varias facturas ligadas a la venta (p. ej. una
        // prefactura abandonada + la definitiva), se toma la más reciente.
        return $this->hasOne(\App\Models\Billing\Invoice::class, 'transaction_id')->latestOfMany();
    }
    public function promotions(): BelongsToMany {
        return $this->belongsToMany(Promotion::class, 'promotion_transaction')
            ->withPivot('discount_applied')->withTimestamps();
    }
    public function customerBalanceMovements(): HasMany { return $this->hasMany(CustomerBalanceMovement::class); }

    /** Gift cards this sale issued (a gift card sale issues exactly one). */
    public function giftCards(): HasMany { return $this->hasMany(GiftCard::class); }

    /** Gift cards that paid part of this sale. */
    public function giftCardRedemptions(): HasMany { return $this->hasMany(GiftCardRedemption::class); }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    /**
     * Sales still available for invoicing (no linked invoice).
     */
    public function scopeUninvoiced(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('invoiced', false)->orWhereNull('invoiced'));
    }

    /**
     * Orders nobody has handed over yet: the delivery flow of the counter plus the
     * orders that were paid in advance and are still waiting for the customer. A
     * completed plain sale carries no delivery status, so it never lands here.
     *
     * @param  array<int, string>|null  $statuses  Delivery statuses to narrow the board.
     */
    public function scopeAwaitingDelivery(Builder $query, ?array $statuses = null): Builder
    {
        if ($statuses !== null) {
            return $query->whereIn('status', $statuses);
        }

        $flowValues = array_map(fn (TransactionStatus $status) => $status->value, TransactionStatus::deliveryFlow());

        return $query->where(function (Builder $query) use ($flowValues) {
            $query->whereIn('status', $flowValues)
                ->orWhere(fn (Builder $paid) => $paid
                    ->where('status', TransactionStatus::COMPLETED)
                    ->whereNotNull('delivery_status')
                    ->where('delivery_status', '!=', 'delivered'));
        });
    }
}