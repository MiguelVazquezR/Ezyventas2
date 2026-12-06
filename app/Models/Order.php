<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Order extends Model
{
    use HasFactory;

    /**
     * Columns exposed for server-side sorting on the orders index.
     */
    public const SORTABLE_COLUMNS = [
        'order_number',
        'created_at',
        'total',
        'customer_name',
    ];

    protected $fillable = [
        'subscription_id',
        'store_config_id',
        'transaction_id',
        'order_number',
        'status',
        'delivery_type',
        'payment_method',
        'customer_name',
        'customer_phone',
        'customer_email',
        'delivery_address',
        'customer_notes',
        'subtotal',
        'delivery_fee',
        'total',
        'delivered_at',
    ];

    protected $appends = [
        'formatted_order_number',
        'whats_app_link',
    ];

    protected $casts = [
        'status' => OrderStatus::class,
        'subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'total' => 'decimal:2',
        'delivered_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if (empty($order->order_number)) {
                $lastNumber = static::where('subscription_id', $order->subscription_id)->max('order_number') ?? 0;
                $order->order_number = $lastNumber + 1;
            }
        });
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function storeConfig(): BelongsTo
    {
        return $this->belongsTo(StoreConfig::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * The Transaction that was automatically created for this online store order.
     * Uses the polymorphic transactionable relation on the Transaction model.
     */
    public function saleTransaction(): MorphOne
    {
        return $this->morphOne(Transaction::class, 'transactionable');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->latest();
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('status', OrderStatus::Pending);
    }

    /**
     * Orders of a business that nobody has reviewed yet: they are the ones the
     * POS terminal announces until a cashier moves them out of "pendiente".
     */
    public static function pendingReviewCount(int $subscriptionId): int
    {
        return static::query()
            ->where('subscription_id', $subscriptionId)
            ->pending()
            ->count();
    }

    public function scopeInProgress($query)
    {
        return $query->whereIn('status', [OrderStatus::Reviewed, OrderStatus::InPreparation]);
    }

    public function scopeByStatus($query, OrderStatus $status)
    {
        return $query->where('status', $status);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $query) use ($term) {
            $query->where('customer_name', 'LIKE', "%{$term}%")
                ->orWhere('customer_phone', 'LIKE', "%{$term}%")
                ->orWhere('customer_email', 'LIKE', "%{$term}%");

            if (ctype_digit($term)) {
                $query->orWhere('order_number', (int) $term);
            }
        });
    }

    /**
     * Applies a whitelisted sort, falling back to the newest orders first.
     */
    public function scopeSorted(Builder $query, ?string $field, ?string $direction = 'desc'): Builder
    {
        $column = in_array($field, self::SORTABLE_COLUMNS, true) ? $field : 'created_at';
        $sortDirection = $direction === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($column, $sortDirection);
    }

    // Helpers
    /**
     * Money already collected for the order, read from the sale transaction that
     * mirrors it in the sales history.
     *
     * The payment endpoint settles a sale by summing every payment row, so the
     * card has to read the same total: that way it never offers a collection the
     * server would refuse.
     */
    public function paidAmount(): float
    {
        $transaction = $this->transaction;

        if (! $transaction) {
            return 0.0;
        }

        // The orders board eager loads the payments: summing them avoids one
        // query per card.
        return (float) ($transaction->relationLoaded('payments')
            ? $transaction->payments->sum('amount')
            : $transaction->total_paid);
    }

    /** Money still owed on the order, never negative. */
    public function remainingDue(): float
    {
        return max(0.0, round((float) $this->total - $this->paidAmount(), 2));
    }

    public function isPaid(): bool
    {
        return $this->remainingDue() <= 0.01;
    }

    /** A brand new order nobody has looked at yet: it has to be reviewed. */
    public function needsReview(): bool
    {
        return $this->status === OrderStatus::Pending;
    }

    /** Payment method as the cashier reads it on the POS card. */
    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            'mercadopago' => 'Mercado Pago',
            'cash' => 'Efectivo',
            default => ucfirst((string) $this->payment_method),
        };
    }

    public function getFormattedOrderNumberAttribute(): string
    {
        $digits = $this->order_number < 10000 ? 4 : strlen((string) $this->order_number);
        return str_pad((string) $this->order_number, $digits, '0', STR_PAD_LEFT);
    }

    public function getIsPendingAttribute(): bool
    {
        return $this->status === OrderStatus::Pending;
    }

    public function getCanBeCancelledAttribute(): bool
    {
        return !in_array($this->status, [OrderStatus::Delivered, OrderStatus::Cancelled]);
    }

    public function getWhatsAppLinkAttribute(): string
    {
        $phone = preg_replace('/[^0-9]/', '', $this->customer_phone);
        $message = urlencode("Hola {$this->customer_name}, gracias por tu pedido {$this->formatted_order_number} en " . ($this->storeConfig?->store_name ?? 'nuestra tienda') . ". ");
        return "https://wa.me/{$phone}?text={$message}";
    }

    public function logStatusChange(OrderStatus $from, OrderStatus $to, ?string $note = null, ?int $userId = null): void
    {
        $this->statusLogs()->create([
            'from_status' => $from->value,
            'to_status' => $to->value,
            'note' => $note,
            'user_id' => $userId,
        ]);

        // If transitioning to delivered, set delivered_at
        if ($to === OrderStatus::Delivered) {
            $this->update(['delivered_at' => now()]);
        }
    }
}
