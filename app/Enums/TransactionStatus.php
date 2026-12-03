<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case COMPLETED = 'completado';
    case PENDING = 'pendiente'; // Pendiente de pago (crédito)
    case CANCELLED = 'cancelado';
    case REFUNDED = 'reembolsado';
    case ON_LAYAWAY = 'apartado';
    case CHANGED = 'cambiado';
    
    // Nuevos estatus logísticos
    case TO_DELIVER = 'por_entregar'; // Pedido recibido, stock reservado, esperando envío
    case IN_TRANSIT = 'en_ruta';      // En manos del repartidor
    case DELIVERED_UNPAID = 'entregado_por_pagar'; // Se entregó pero no se ha liquidado (crédito contra entrega)

    /**
     * Spanish label shown in the UI (sentence case).
     */
    public function label(): string
    {
        return match ($this) {
            self::COMPLETED => 'Completado',
            self::PENDING => 'Pendiente',
            self::CANCELLED => 'Cancelado',
            self::REFUNDED => 'Reembolsado',
            self::ON_LAYAWAY => 'Apartado',
            self::CHANGED => 'Cambiado',
            self::TO_DELIVER => 'Por entregar',
            self::IN_TRANSIT => 'En ruta',
            self::DELIVERED_UNPAID => 'Entregado por pagar',
        };
    }

    /**
     * PrimeVue severity of the badge that renders the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::COMPLETED => 'success',
            self::PENDING, self::TO_DELIVER => 'warn',
            self::ON_LAYAWAY, self::IN_TRANSIT => 'info',
            self::CANCELLED => 'danger',
            self::REFUNDED, self::CHANGED, self::DELIVERED_UNPAID => 'secondary',
        };
    }

    /**
     * Statuses a counter order still has to go through: they are the ones the
     * orders modal lists, because the rest already closed the flow.
     *
     * @return array<int, self>
     */
    public static function deliveryFlow(): array
    {
        return [self::TO_DELIVER, self::IN_TRANSIT, self::DELIVERED_UNPAID];
    }
}