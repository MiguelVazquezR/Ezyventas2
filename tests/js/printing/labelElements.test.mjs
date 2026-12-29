import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    LABEL_BARCODE_TYPE_OPTIONS,
    LABEL_ELEMENT_TYPES,
    barcodeFormatFor,
    createLabelElement,
    elementLabel,
    elementSummary,
    elementTypeMeta,
    isSymbol,
    supportsRotation,
} from '../../../resources/js/Pages/Template/Partials/labelElements.js';

describe('label element catalog', () => {
    test('offers exactly the blocks the TSPL encoder understands', () => {
        assert.deepEqual(
            LABEL_ELEMENT_TYPES.map((type) => type.id),
            ['text', 'barcode', 'qr', 'image', 'local_image'],
        );
    });

    test('a new text block starts with the name of the product', () => {
        const element = createLabelElement('text');

        assert.equal(element.type, 'text');
        assert.equal(element.data.value, '{{p.nombre}}');
        assert.equal(element.data.font_size, 3);
        assert.equal(element.data.x_scale, 1);
        assert.equal(element.data.y_scale, 1);
        assert.ok(element.id.length > 0);
    });

    test('a new barcode encodes the barcode of the product and a QR its SKU', () => {
        const barcode = createLabelElement('barcode');
        const qr = createLabelElement('qr');

        assert.equal(barcode.data.type, '128');
        assert.equal(barcode.data.value, '{{p.codigo_barras}}');
        assert.equal(barcode.data.height, 50);
        assert.equal(qr.data.value, '{{p.sku}}');
        assert.equal(qr.data.magnification, 4);
    });

    test('images start empty, so the label warns instead of printing a blank box', () => {
        assert.equal(createLabelElement('image').data.url, '');
        assert.equal(createLabelElement('local_image').data.url, '');
    });

    test('images start at the full width of the label', () => {
        assert.equal(createLabelElement('image').data.widthPercent, 100);
        assert.equal(createLabelElement('local_image').data.widthPercent, 100);
    });

    test('two blocks of the same type never share an id', () => {
        assert.notEqual(createLabelElement('text').id, createLabelElement('text').id);
    });

    test('a given id is respected, so a saved template keeps its keys', () => {
        assert.equal(createLabelElement('text', 'fixed-id').id, 'fixed-id');
    });

    test('maps the TSPL barcode types to the writer formats', () => {
        assert.deepEqual(
            LABEL_BARCODE_TYPE_OPTIONS.map((type) => type.value),
            ['128', '39', 'EAN13', 'UPCA'],
        );
        assert.equal(barcodeFormatFor('128'), 'CODE128');
        assert.equal(barcodeFormatFor('UPCA'), 'UPC-A');
        assert.equal(barcodeFormatFor('no-existe'), 'CODE128');
    });

    test('knows which blocks carry a code and which ones rotate', () => {
        assert.equal(isSymbol('barcode'), true);
        assert.equal(isSymbol('qr'), true);
        assert.equal(isSymbol('text'), false);
        assert.equal(supportsRotation('text'), true);
        assert.equal(supportsRotation('qr'), true);
        assert.equal(supportsRotation('image'), false);
        assert.equal(supportsRotation('local_image'), false);
    });

    test('names a block, with a fallback for an unknown type', () => {
        assert.equal(elementLabel({ type: 'qr' }), 'Código QR');
        assert.equal(elementLabel({ type: 'no-existe' }), 'Texto');
        assert.equal(elementTypeMeta('barcode').icon, 'pi pi-barcode');
    });

    test('summarizes a block with the sample data', () => {
        assert.equal(elementSummary(createLabelElement('text')), 'Coca-Cola 600 ml');
        assert.equal(elementSummary(createLabelElement('barcode')), 'Code 128 · 7501055300129');
        assert.equal(elementSummary(createLabelElement('qr')), 'REF-COCA-600');
        assert.equal(elementSummary(createLabelElement('image')), 'Sin imagen seleccionada');
    });

    test('an empty text block still has a summary', () => {
        const element = createLabelElement('text');
        element.data.value = '   ';

        assert.equal(elementSummary(element), 'Texto vacío');
    });
});
