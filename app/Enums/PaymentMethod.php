<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case CASH = 'efectivo';
    case CARD = 'tarjeta';
    case TRANSFER = 'transferencia';
    case BALANCE = 'saldo';
    case EXCHANGE = 'intercambio';

    /**
     * Label shown to the customer on tickets and previews (sentence case).
     */
    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Efectivo',
            self::CARD => 'Tarjeta',
            self::TRANSFER => 'Transferencia',
            self::BALANCE => 'Saldo a favor',
            self::EXCHANGE => 'Intercambio',
        };
    }
}