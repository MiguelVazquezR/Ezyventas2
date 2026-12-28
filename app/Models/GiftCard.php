<?php

namespace App\Models;

use App\Enums\GiftCardStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gift card sold from the POS.
 *
 * The card holds a balance the customer spends as a discount on a later sale.
 * It belongs to the business (subscription), so any of its branches can redeem
 * it, and it remembers the branch and the sale that issued it.
 */
class GiftCard extends Model
{
    /**
     * Alphabet of the code: digits and consonants, so nobody confuses an O with
     * a 0 or an I with a 1 when reading the card aloud or typing it.
     */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Characters of a code, dashes excluded. */
    private const CODE_LENGTH = 16;

    protected $fillable = [
        'subscription_id',
        'branch_id',
        'transaction_id',
        'user_id',
        'folio',
        'code',
        'initial_amount',
        'balance',
        'currency',
        'status',
        'recipient_name',
        'recipient_phone',
        'sender_name',
        'message',
        'expires_at',
        'redeemed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'initial_amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'status' => GiftCardStatus::class,
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | GENERATORS
    |--------------------------------------------------------------------------
    */

    /**
     * Folio of the card on its own series, so it never mixes with the sale
     * folios (V-###) of the branch.
     */
    public static function generateFolio(int $branchId): string
    {
        $lastGiftCard = self::where('branch_id', $branchId)
            ->where('folio', 'LIKE', 'TR-%')
            ->orderBy('id', 'desc')
            ->first();

        $sequence = $lastGiftCard ? ((int) substr($lastGiftCard->folio, 3)) + 1 : 1;

        return 'TR-' . str_pad($sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Unguessable code the card shows and the POS validates.
     *
     * 16 symbols of a 32 character alphabet (80 bits) grouped in fours, so it
     * can be typed by hand without reaching for the QR.
     */
    public static function generateCode(): string
    {
        $groups = [];

        for ($group = 0; $group < self::CODE_LENGTH / 4; $group++) {
            $characters = '';

            for ($index = 0; $index < self::CODE_LENGTH / 4; $index++) {
                $characters .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }

            $groups[] = $characters;
        }

        return implode('-', $groups);
    }

    /**
     * Canonical form of a code the cashier typed: uppercase, dashes removed and
     * regrouped in fours. A value that does not have the code length keeps only
     * its alphanumeric characters, so the lookup simply finds nothing.
     */
    public static function normalizeCode(string $code): string
    {
        $clean = preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) ?? '';

        if (strlen($clean) !== self::CODE_LENGTH) {
            return $clean;
        }

        return implode('-', str_split($clean, 4));
    }

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(GiftCardRedemption::class);
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    /**
     * Cards of one business: a gift card is redeemed in any of its branches.
     */
    public function scopeForSubscription(Builder $query, int $subscriptionId): Builder
    {
        return $query->where('subscription_id', $subscriptionId);
    }

    /**
     * Cards that can still pay a sale: active balance and not past its expiry.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('status', GiftCardStatus::ACTIVE)
            ->where('balance', '>', 0)
            ->where(fn (Builder $expiry) => $expiry
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', now()));
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%' . trim($term) . '%';

        return $query->where(fn (Builder $search) => $search
            ->where('code', 'like', $like)
            ->orWhere('folio', 'like', $like)
            ->orWhere('recipient_name', 'like', $like)
            ->orWhere('recipient_phone', 'like', $like));
    }

    /*
    |--------------------------------------------------------------------------
    | DOMAIN HELPERS
    |--------------------------------------------------------------------------
    */

    /** True when the card still holds money and has not expired. */
    public function isUsable(): bool
    {
        return $this->status === GiftCardStatus::ACTIVE
            && (float) $this->balance > 0
            && !$this->isExpired();
    }

    /** True when the card reached its expiry date without being used up. */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
