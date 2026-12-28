<?php

namespace App\Http\Controllers\Pos;

use App\Actions\GiftCards\SellGiftCardAction;
use App\Exceptions\GiftCards\GiftCardNotUsableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\GiftCards\StoreGiftCardRequest;
use App\Http\Requests\GiftCards\ValidateGiftCardRequest;
use App\Services\GiftCards\GiftCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;

/**
 * Gift cards of the point of sale: selling one and validating a code the
 * customer wants to spend. The discount itself is applied by the checkout.
 */
class GiftCardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:pos.sell_gift_cards', only: ['store']),
            new Middleware('can:pos.redeem_gift_cards', only: ['validateCode']),
        ];
    }

    public function __construct(
        private readonly SellGiftCardAction $sellGiftCardAction,
        private readonly GiftCardService $giftCardService,
    ) {}

    /** Sells a gift card: its own sale, paid in cash inside the open session. */
    public function store(StoreGiftCardRequest $request): RedirectResponse
    {
        $user = Auth::user();

        try {
            $giftCard = $this->sellGiftCardAction->execute($user, $request->validated());
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo vender la tarjeta de regalo: ' . $e->getMessage());
        }

        return redirect()->route('pos.index')
            ->with('success', "Tarjeta de regalo vendida. Folio: {$giftCard->folio}")
            ->with('gift_card', $this->giftCardService->payload($giftCard));
    }

    /**
     * Checks a code before the cart applies it, so the cashier sees the balance
     * and why a card cannot be used.
     */
    public function validateCode(ValidateGiftCardRequest $request): JsonResponse
    {
        $user = Auth::user();

        $giftCard = $this->giftCardService->findForSubscription(
            (string) $request->input('code'),
            (int) $user->branch->subscription_id,
        );

        if (!$giftCard) {
            return response()->json([
                'message' => GiftCardNotUsableException::notFound()->getMessage(),
            ], 422);
        }

        try {
            $this->giftCardService->assertUsable($giftCard);
        } catch (GiftCardNotUsableException $e) {
            // The card travels along so the cart can show its status even when
            // it cannot pay this sale.
            return response()->json([
                'message' => $e->getMessage(),
                'gift_card' => $this->giftCardService->payload($giftCard),
            ], 422);
        }

        return response()->json([
            'gift_card' => $this->giftCardService->payload($giftCard),
        ]);
    }
}
