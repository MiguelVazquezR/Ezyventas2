import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    SAMPLE_SALE_ITEMS,
    resolveSampleText,
    sampleValue,
} from '../../../resources/js/Support/printing/ticketSamples.js';

describe('ticket samples', () => {
    test('resolves the placeholders a ticket uses', () => {
        assert.equal(resolveSampleText('{{negocio.nombre}}'), 'Abarrotes La Esquina');
        assert.equal(resolveSampleText('Folio: {{v.folio}}'), 'Folio: TK-000184');
        assert.equal(
            resolveSampleText('{{cliente.nombre}} · {{v.fecha}} {{v.hora}}'),
            'María Fernanda López · 08/12/2026 16:05',
        );
    });

    test('keeps the text that is not a placeholder', () => {
        assert.equal(resolveSampleText('Total a pagar'), 'Total a pagar');
        assert.equal(resolveSampleText(''), '');
        assert.equal(resolveSampleText(null), '');
    });

    test('leaves an unknown placeholder visible instead of hiding it', () => {
        assert.equal(resolveSampleText('{{cotizacion.custom.color}}'), '{{cotizacion.custom.color}}');
    });

    test('the keys the encoder resolves by default have a sample', () => {
        [
            'negocio.nombre',
            'negocio.razon_social',
            'negocio.direccion',
            'negocio.telefono',
            'sucursal.nombre',
            'sucursal.direccion',
            'sucursal.telefono',
            'cliente.nombre',
            'cliente.telefono',
            'cliente.email',
            'cliente.direccion',
            'cliente.rfc',
            'v.folio',
            'v.fecha',
            'v.hora',
            'v.subtotal',
            'v.total',
            'v.cambio',
            'v.metodos_pago',
            'vendedor.nombre',
            'os.folio',
            'os.fecha_recepcion',
            'cotizacion.folio',
            'cotizacion.total',
            'p.sku',
        ].forEach((key) => assert.notEqual(sampleValue(key), null, key));
    });

    test('the account tables of the sample keep their line breaks', () => {
        assert.ok(resolveSampleText('{{c.tabla_ventas_pendientes}}').includes('\n'));
    });

    test('the sales table sample has quantities, names and amounts', () => {
        assert.ok(SAMPLE_SALE_ITEMS.length > 1);
        SAMPLE_SALE_ITEMS.forEach((item) => {
            assert.ok(item.quantity > 0);
            assert.ok(item.description.length > 0);
            assert.ok(item.lineTotal > 0);
        });
    });
});
