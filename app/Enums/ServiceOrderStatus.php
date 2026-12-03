<?php

namespace App\Enums;

enum ServiceOrderStatus: string
{
    case PENDING = 'pendiente';
    case IN_PROGRESS = 'en_progreso';
    case WAITING_FOR_PARTS = 'esperando_refaccion';
    case FINISHED = 'terminado';
    case DELIVERED = 'entregado';
    case CANCELLED = 'cancelado';

    /**
     * Customer-facing label of the order status (sentence case).
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Recibido',
            self::IN_PROGRESS => 'En reparación',
            self::WAITING_FOR_PARTS => 'Esperando refacciones',
            self::FINISHED => 'Listo para entregar',
            self::DELIVERED => 'Entregado',
            self::CANCELLED => 'Cancelado',
        };
    }
}