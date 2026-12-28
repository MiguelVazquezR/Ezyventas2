<?php

namespace App\Enums;

/**
 * Lifecycle of a gift card.
 *
 * A card is active while it still holds balance; it stops being usable when it
 * runs out, when the expiry date passes or when the sale that issued it is
 * cancelled. The status is kept in sync by the GiftCardService.
 */
enum GiftCardStatus: string
{
    case ACTIVE = 'activa';
    case DEPLETED = 'agotada';
    case EXPIRED = 'vencida';
    case CANCELLED = 'cancelada';

    /**
     * Spanish label shown in the UI (sentence case).
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Activa',
            self::DEPLETED => 'Agotada',
            self::EXPIRED => 'Vencida',
            self::CANCELLED => 'Cancelada',
        };
    }

    /**
     * PrimeVue severity of the badge that renders the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::ACTIVE => 'success',
            self::DEPLETED => 'secondary',
            self::EXPIRED => 'warn',
            self::CANCELLED => 'danger',
        };
    }
}
