<?php

namespace App\Services\GiftCards;

use App\Enums\GiftCardStatus;
use App\Exceptions\GiftCards\GiftCardNotUsableException;
use App\Models\GiftCard;
use App\Models\GiftCardRedemption;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionBrandingService;

/**
 * Business rules of the gift cards: issuing, validating and redeeming them.
 *
 * The service owns the balance of the card and its status. The sale that issues
 * the card lives in SellGiftCardAction; the discount of a sale that spends it
 * lives in TransactionPaymentService, which calls redeem() here.
 */
class GiftCardService
{
    /** Months of validity offered when selling a card (null = no expiry). */
    public const EXPIRY_MONTHS = [6, 12];

    /** Highest amount a single gift card can be sold for. */
    public const MAX_AMOUNT = 10000.00;

    /** Lowest amount a single gift card can be sold for. */
    public const MIN_AMOUNT = 1.00;

    public function __construct(
        private readonly SubscriptionBrandingService $branding,
        private readonly GiftCardDesignService $giftCardDesign,
    ) {}

    /**
     * Creates the card of a sale that was already paid.
     *
     * @param  array<string, mixed>  $data
     */
    public function issue(User $user, array $data, Transaction $transaction): GiftCard
    {
        $amount = round((float) $data['amount'], 2);
        $months = $data['expires_in_months'] ?? null;

        return GiftCard::create([
            'subscription_id' => $user->branch->subscription_id,
            'branch_id' => $user->branch_id,
            'transaction_id' => $transaction->id,
            'user_id' => $user->id,
            'folio' => GiftCard::generateFolio($user->branch_id),
            'code' => $this->uniqueCode(),
            'initial_amount' => $amount,
            'balance' => $amount,
            'currency' => 'MXN',
            'status' => GiftCardStatus::ACTIVE,
            'recipient_name' => $data['recipient_name'] ?? null,
            'recipient_phone' => $data['recipient_phone'] ?? null,
            'sender_name' => $data['sender_name'] ?? null,
            'message' => $data['message'] ?? null,
            'expires_at' => $months ? now()->addMonths((int) $months)->endOfDay() : null,
        ]);
    }

    /**
     * Card of the business that owns the code the cashier typed, if any.
     */
    public function findForSubscription(string $code, int $subscriptionId): ?GiftCard
    {
        return GiftCard::query()
            ->forSubscription($subscriptionId)
            ->where('code', GiftCard::normalizeCode($code))
            ->first();
    }

    /**
     * Guards the card before it pays a sale.
     *
     * @throws GiftCardNotUsableException when the card cannot be spent
     */
    public function assertUsable(GiftCard $giftCard): void
    {
        if ($giftCard->status === GiftCardStatus::CANCELLED) {
            throw GiftCardNotUsableException::cancelled();
        }

        if ($giftCard->status === GiftCardStatus::DEPLETED || (float) $giftCard->balance <= 0) {
            throw GiftCardNotUsableException::depleted();
        }

        if ($giftCard->status === GiftCardStatus::EXPIRED || $giftCard->isExpired()) {
            throw GiftCardNotUsableException::expired(
                $giftCard->expires_at?->format('d/m/Y') ?? ''
            );
        }
    }

    /**
     * Spends the card on a sale: the money is deducted from the balance and the
     * discount is recorded. Never spends more than the card holds.
     *
     * @return GiftCardRedemption the discount booked on the sale
     */
    public function redeem(GiftCard $giftCard, float $amount, Transaction $transaction, User $user): GiftCardRedemption
    {
        $applied = round(min($amount, (float) $giftCard->balance), 2);

        if ($applied <= 0) {
            throw GiftCardNotUsableException::depleted();
        }

        $remaining = round((float) $giftCard->balance - $applied, 2);

        $giftCard->update([
            'balance' => max($remaining, 0),
            'status' => $remaining <= 0.01 ? GiftCardStatus::DEPLETED : $giftCard->status,
            'redeemed_at' => now(),
        ]);

        return $giftCard->redemptions()->create([
            'transaction_id' => $transaction->id,
            'user_id' => $user->id,
            'amount' => $applied,
        ]);
    }

    /**
     * Cancelling the sale that issued the card voids the card: nobody can spend
     * money the customer got back.
     */
    public function voidIssuedCards(Transaction $transaction): void
    {
        GiftCard::where('transaction_id', $transaction->id)->each(
            fn (GiftCard $giftCard) => $giftCard->update([
                'balance' => 0,
                'status' => GiftCardStatus::CANCELLED,
                'cancelled_at' => now(),
            ])
        );
    }

    /**
     * Cancelling a sale that spent a card gives the money back to that card, so
     * the discount is reversed and the balance is usable again.
     */
    public function restoreRedemptions(Transaction $transaction): void
    {
        $redemptions = $transaction->giftCardRedemptions()->with('giftCard')->get();

        foreach ($redemptions as $redemption) {
            $giftCard = $redemption->giftCard;

            if ($giftCard && $giftCard->status !== GiftCardStatus::CANCELLED) {
                $balance = round(min(
                    (float) $giftCard->balance + (float) $redemption->amount,
                    (float) $giftCard->initial_amount,
                ), 2);

                $giftCard->update([
                    'balance' => $balance,
                    'status' => $giftCard->isExpired() ? GiftCardStatus::EXPIRED : GiftCardStatus::ACTIVE,
                ]);
            }

            $redemption->delete();
        }
    }

    /**
     * Everything the POS and the phone need to show a card.
     *
     * @return array<string, mixed>
     */
    public function payload(GiftCard $giftCard): array
    {
        $business = $giftCard->subscription;

        return [
            'id' => $giftCard->id,
            'folio' => $giftCard->folio,
            'code' => $giftCard->code,
            'initial_amount' => (float) $giftCard->initial_amount,
            'balance' => (float) $giftCard->balance,
            'currency' => $giftCard->currency,
            'status' => [
                'value' => $giftCard->status->value,
                'label' => $giftCard->status->label(),
                'color' => $giftCard->status->color(),
            ],
            'recipient_name' => $giftCard->recipient_name,
            'recipient_phone' => $giftCard->recipient_phone,
            'sender_name' => $giftCard->sender_name,
            'message' => $giftCard->message,
            'expires_at' => $giftCard->expires_at?->toIso8601String(),
            'expires_at_label' => $giftCard->expires_at?->format('d/m/Y'),
            'business_name' => $this->branding->name($business),
            'business_logo_url' => $this->branding->logoUrl($business),
            'public_url' => $this->publicUrl($giftCard),
            'whatsapp_url' => $this->whatsappUrl($giftCard),
        ];
    }

    /**
     * Public page of the card: the customer-facing half, with no internal ids
     * and no cashier data.
     *
     * @return array<string, mixed>
     */
    public function publicPayload(GiftCard $giftCard): array
    {
        return [
            'folio' => $giftCard->folio,
            'code' => $giftCard->code,
            'initial_amount' => (float) $giftCard->initial_amount,
            'balance' => (float) $giftCard->balance,
            'currency' => $giftCard->currency,
            'status' => [
                'value' => $giftCard->status->value,
                'label' => $giftCard->status->label(),
                'color' => $giftCard->status->color(),
            ],
            'recipient_name' => $giftCard->recipient_name,
            'sender_name' => $giftCard->sender_name,
            'message' => $giftCard->message,
            'expires_at_label' => $giftCard->expires_at?->format('d/m/Y'),
            'business_name' => $this->branding->name($giftCard->subscription),
            'business_logo_url' => $this->branding->logoUrl($giftCard->subscription),
            'design' => $this->giftCardDesign->forSubscription($giftCard->subscription),
            'public_url' => $this->publicUrl($giftCard),
        ];
    }

    /** Link the customer opens to see the card. */
    public function publicUrl(GiftCard $giftCard): string
    {
        return route('gift-cards.public.show', $giftCard->code);
    }

    /**
     * wa.me link that delivers the card to the recipient. Null when the card has
     * no recipient phone: the cashier then copies the link by hand.
     */
    public function whatsappUrl(GiftCard $giftCard): ?string
    {
        $phone = preg_replace('/\D/', '', (string) $giftCard->recipient_phone) ?? '';

        if ($phone === '') {
            return null;
        }

        if (strlen($phone) === 10) {
            $phone = '52' . $phone;
        }

        return 'https://wa.me/' . $phone . '?text=' . rawurlencode($this->shareMessage($giftCard));
    }

    /**
     * Message the recipient reads in WhatsApp, in Spanish and sentence case.
     */
    public function shareMessage(GiftCard $giftCard): string
    {
        $business = $giftCard->subscription?->commercial_name ?? 'la tienda';
        $greeting = $giftCard->recipient_name ? "¡Hola, {$giftCard->recipient_name}!" : '¡Hola!';
        $sender = $giftCard->sender_name ? "{$giftCard->sender_name} te envía" : 'Te enviamos';

        $lines = [
            $greeting,
            '',
            "{$sender} una tarjeta de regalo de {$business}.",
            '',
            'Monto: $' . number_format((float) $giftCard->initial_amount, 2) . ' ' . $giftCard->currency,
            "Código: {$giftCard->code}",
        ];

        if ($giftCard->expires_at) {
            $lines[] = 'Vence: ' . $giftCard->expires_at->format('d/m/Y');
        }

        if ($giftCard->message) {
            $lines[] = '';
            $lines[] = 'Mensaje: "' . $giftCard->message . '"';
        }

        $lines[] = '';
        $lines[] = 'Ábrela aquí:';
        $lines[] = $this->publicUrl($giftCard);

        return implode("\n", $lines);
    }

    /**
     * A code nobody else has: the alphabet leaves room for collisions, so it
     * loops until it finds a free one.
     */
    private function uniqueCode(): string
    {
        do {
            $code = GiftCard::generateCode();
        } while (GiftCard::where('code', $code)->exists());

        return $code;
    }
}
