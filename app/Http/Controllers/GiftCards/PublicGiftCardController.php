<?php

namespace App\Http\Controllers\GiftCards;

use App\Enums\GiftCardStatus;
use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Services\GiftCards\GiftCardService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public page of a gift card: the link the recipient opens (or scans) to see the
 * card, its balance and its code. No session is required, so the code itself is
 * the only key and it is unguessable.
 */
class PublicGiftCardController extends Controller
{
    public function __construct(private readonly GiftCardService $giftCardService) {}

    public function show(string $code): Response
    {
        $giftCard = GiftCard::with('subscription')
            ->where('code', GiftCard::normalizeCode($code))
            ->first();

        if (!$giftCard) {
            return Inertia::render('GiftCards/Public/Show', ['giftCard' => null]);
        }

        // A card that passed its expiry date while still marked active is shown
        // (and kept) as expired.
        if ($giftCard->status === GiftCardStatus::ACTIVE && $giftCard->isExpired()) {
            $giftCard->update(['status' => GiftCardStatus::EXPIRED]);
        }

        return Inertia::render('GiftCards/Public/Show', [
            'giftCard' => $this->giftCardService->publicPayload($giftCard),
        ]);
    }
}
