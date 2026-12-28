/**
 * Sample document of the template editor preview.
 *
 * A template stores placeholders (`{{v.folio}}`), not values, so a raw preview
 * would only show the placeholders. The editor resolves them with the records of
 * the branch (`TemplatePreviewDataService`); this module is the last resort for
 * a branch that has no record yet: the preview still shows the ticket the
 * customer will get —the folio in the barcode, the prices of the sales table—
 * painted in the violet of the sample data so it reads as an example.
 *
 * The keys mirror `PrintEncoderService` and `useTemplateVariables`, and the
 * values keep its format (plain numbers, `dd/mm/yyyy` dates).
 */

/** Sample values per placeholder key, without the braces. */
export const SAMPLE_VALUES = {
    // Business and branch
    'negocio.nombre': 'Abarrotes La Esquina',
    'negocio.razon_social': 'Comercial La Esquina SA de CV',
    'negocio.direccion': 'Av. Juárez 145, Col. Centro, León, Gto.',
    'negocio.telefono': '477 123 4567',
    'sucursal.nombre': 'Sucursal Centro',
    'sucursal.direccion': 'Av. Juárez 145, León, Gto.',
    'sucursal.telefono': '477 123 4567',
    'empresa.nombre': 'Abarrotes La Esquina',

    // Customer
    'cliente.nombre': 'María Fernanda López',
    'cliente.telefono': '477 555 0198',
    'cliente.email': 'maria.lopez@correo.com',
    'cliente.empresa': 'Particular',
    'cliente.direccion': 'Calle Reforma 22, León, Gto.',
    'cliente.rfc': 'XAXX010101000',

    // Customer account
    'c.saldo_actual': '1,250.00',
    'c.credito_disponible': '750.00',
    'c.limite_credito': '2,000.00',
    'c.total_deuda': '0.00',
    'c.conteo_ventas_pendientes': '2',
    'c.ultimo_abono': '500.00',
    'c.tabla_ultimo_pago': '12/11/2026   Efectivo       500.00\nSaldo anterior            1,750.00',
    'c.tabla_ventas_pendientes': 'TK-000171   05/11/2026    320.00\nTK-000178   07/11/2026    430.00',

    // Quote
    'cotizacion.folio': 'COT-000245',
    'cotizacion.fecha_creacion': '08/12/2026',
    'cotizacion.fecha_vencimiento': '22/12/2026',
    'cotizacion.subtotal': '184.50',
    'cotizacion.impuestos': '29.52',
    'cotizacion.envio': '0.00',
    'cotizacion.descuento': '0.00',
    'cotizacion.total': '214.02',
    'cotizacion.notas': 'Precios válidos por 15 días.',

    // Sale
    'v.folio': 'TK-000184',
    'v.pedido_comanda': 'Mesa 4',
    'v.fecha': '08/12/2026',
    'v.hora': '16:05',
    'v.fecha_hora': '08/12/2026 16:05',
    'v.subtotal': '184.50',
    'v.descuentos': '0.00',
    'v.impuestos': '29.52',
    'v.total': '214.02',
    'v.total_pagado': '250.00',
    'v.ultimo_pago': '250.00',
    'v.restante_por_pagar': '0.00',
    'v.cambio': '35.98',
    'v.metodos_pago': 'Efectivo',
    'v.notas_venta': 'Gracias por su compra.',
    'v.fecha_vencimiento_apartado': 'No aplica',
    'vendedor.nombre': 'Luis Ramírez',

    // Service order
    'os.folio': 'OS-000912',
    'os.fecha_recepcion': '05/12/2026',
    'os.hora_recepcion': '10:20',
    'os.fecha_hora_recepcion': '05/12/2026 10:20',
    'os.subtotal': '850.00',
    'os.descuento': '0.00',
    'os.total': '986.00',
    'os.item_description': 'Laptop Lenovo IdeaPad 3',
    'os.problemas_reportados': 'No enciende, la luz de carga parpadea.',
    'os.diagnostico': 'Fuente de poder dañada, se reemplazó.',
    'os.fecha_promesa': '12/12/2026',

    // Product
    'p.nombre': 'Coca-Cola 600 ml',
    'p.descripcion': 'Refresco de cola, botella de 600 ml.',
    'p.precio': '18.00',
    'p.sku': 'REF-COCA-600',
    'p.codigo_barras': '7501055300129',
};

/** Items of the sale shown by the `sales_table` element. */
export const SAMPLE_SALE_ITEMS = [
    { quantity: 2, description: 'Coca-Cola 600 ml', lineTotal: 36 },
    { quantity: 1, description: 'Sabritas Original 45 g', lineTotal: 18.5 },
    { quantity: 2, description: 'Leche Entera 1 L', lineTotal: 51 },
    { quantity: 1, description: 'Pan Blanco Grande', lineTotal: 46 },
];

/**
 * Value of a single placeholder, or `null` when it is not part of the sample.
 */
export function sampleValue(key) {
    const normalized = String(key ?? '').trim();

    return normalized in SAMPLE_VALUES ? SAMPLE_VALUES[normalized] : null;
}

/**
 * Replaces every placeholder of a text with its sample value. Placeholders the
 * sample does not know stay as they are, so the preview never hides a variable
 * that will not resolve.
 */
export function resolveSampleText(text) {
    return String(text ?? '').replace(/{{(.*?)}}/g, (placeholder, key) => {
        const value = sampleValue(key);

        return value === null ? placeholder : value;
    });
}
