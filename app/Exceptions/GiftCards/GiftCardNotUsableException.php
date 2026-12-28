<?php

namespace App\Exceptions\GiftCards;

use RuntimeException;

/**
 * The gift card cannot pay the sale: it does not exist for the business, it ran
 * out of balance, it expired or the sale that issued it was cancelled.
 *
 * The message is already in Spanish, because it is shown to the cashier as is.
 */
class GiftCardNotUsableException extends RuntimeException
{
    public static function make(string $message): self
    {
        return new self($message);
    }

    public static function notFound(): self
    {
        return new self('No encontramos esa tarjeta de regalo en este negocio.');
    }

    public static function cancelled(): self
    {
        return new self('Esta tarjeta de regalo fue cancelada.');
    }

    public static function depleted(): self
    {
        return new self('Esta tarjeta de regalo ya no tiene saldo disponible.');
    }

    public static function expired(string $date): self
    {
        return new self("Esta tarjeta de regalo venció el {$date}.");
    }
}
