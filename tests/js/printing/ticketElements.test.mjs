import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    TICKET_ELEMENT_TYPES,
    createTicketElement,
    elementLabel,
    elementSummary,
    elementTypeMeta,
    supportsAlignment,
} from '../../../resources/js/Pages/Template/Partials/ticketElements.js';

describe('ticket element catalog', () => {
    test('offers exactly the blocks the printer understands', () => {
        assert.deepEqual(
            TICKET_ELEMENT_TYPES.map((type) => type.id),
            ['text', 'sales_table', 'separator', 'line_break', 'barcode', 'qr', 'image', 'local_image'],
        );
    });

    test('a new text block starts with the name of the business', () => {
        const element = createTicketElement('text');

        assert.equal(element.type, 'text');
        assert.equal(element.data.text, '{{negocio.nombre}}');
        assert.equal(element.data.align, 'center');
        assert.ok(element.id.length > 0);
    });

    test('a new barcode encodes the folio and a QR links to the ticket', () => {
        const barcode = createTicketElement('barcode');
        const qr = createTicketElement('qr');

        assert.equal(barcode.data.type, 'CODE128');
        assert.equal(barcode.data.value, '{{v.folio}}');
        assert.equal(barcode.data.height, 80);
        assert.equal(qr.data.value, 'https://ezyventas.com/ticket/{{v.folio}}');
        assert.equal(qr.data.size, 5);
    });

    test('images start empty, so the paper warns instead of showing a broken logo', () => {
        assert.equal(createTicketElement('image').data.url, '');
        assert.equal(createTicketElement('local_image').data.url, '');
    });

    test('images start at the full width of the paper', () => {
        assert.equal(createTicketElement('image').data.widthPercent, 100);
        assert.equal(createTicketElement('local_image').data.widthPercent, 100);
    });

    test('two blocks of the same type never share an id', () => {
        assert.notEqual(createTicketElement('text').id, createTicketElement('text').id);
    });

    test('a given id is respected, so a saved template keeps its keys', () => {
        assert.equal(createTicketElement('separator', 'fixed-id').id, 'fixed-id');
    });

    test('only the blocks the printer aligns offer alignment', () => {
        assert.equal(supportsAlignment('text'), true);
        assert.equal(supportsAlignment('barcode'), true);
        assert.equal(supportsAlignment('qr'), true);
        assert.equal(supportsAlignment('image'), false);
        assert.equal(supportsAlignment('sales_table'), false);
        assert.equal(supportsAlignment('separator'), false);
    });

    test('names a block, with a fallback for an unknown type', () => {
        assert.equal(elementLabel({ type: 'sales_table' }), 'Tabla de productos');
        assert.equal(elementLabel({ type: 'no-existe' }), 'Texto');
        assert.equal(elementTypeMeta('qr').icon, 'pi pi-qrcode');
    });

    test('summarizes a block with the sample data', () => {
        assert.equal(elementSummary(createTicketElement('text')), 'Abarrotes La Esquina');
        assert.equal(elementSummary(createTicketElement('barcode')), 'CODE128 · TK-000184');
        assert.equal(elementSummary(createTicketElement('image')), 'Sin imagen seleccionada');
        assert.equal(elementSummary(createTicketElement('separator')), 'Línea de guiones');
        assert.equal(elementSummary(createTicketElement('line_break')), 'Renglón vacío');
    });

    test('a text block with a blank first line still has a summary', () => {
        const element = createTicketElement('text');
        element.data.text = '\n{{v.folio}}';

        assert.equal(elementSummary(element), 'TK-000184');
    });
});
