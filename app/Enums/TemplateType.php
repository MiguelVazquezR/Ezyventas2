<?php

namespace App\Enums;

enum TemplateType: string
{
    case SALE_TICKET = 'ticket_venta';
    case LABEL = 'etiqueta';
    case QUOTE = 'cotizacion';
    case SERVICE_RECEIPT = 'recibo_servicio';
    case GIFT_CARD = 'tarjeta_regalo';
}
