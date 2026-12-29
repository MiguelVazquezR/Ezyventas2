<?php

namespace App\Enums;

enum TemplateContextType: string
{
    case POS = 'pos'; //solo mostrar en punto de venta
    case TRANSACTION = 'transaction'; //registro de transaccion
    case PRODUCT = 'product'; //registro de producto
    case SERVICE_ORDER = 'service_order';
    case QUOTE = 'quote';
    case CUSTOMER = 'customer';
    case CASH_REGISTER = 'cash_register'; // corte y cierre de caja
    case GIFT_CARD = 'gift_card'; // diseño de la tarjeta de regalo del punto de venta
    case GENERAL = 'general'; // Para plantillas sin variables específicas (ej. solo logo y texto fijo)
}
