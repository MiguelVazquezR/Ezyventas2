import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    COLUMN_KIND_OPTIONS,
    DOCUMENT_ALIGN_OPTIONS,
    DOCUMENT_COLUMN_COUNT_OPTIONS,
    DOCUMENT_ELEMENT_TYPES,
    MAX_DOCUMENT_COLUMNS,
    SHAPE_OPTIONS,
    columnItems,
    createDocumentElement,
    documentElementMeta,
    elementLabel,
    elementSummary,
    isAbsoluteElement,
    normalizeDocumentElement,
    resizeColumnItems,
    sampleQuoteBreakdown,
    sampleQuoteRows,
    stripHtml,
} from '../../../resources/js/Pages/Template/Partials/documentElements.js';
import { SAMPLE_SALE_ITEMS } from '../../../resources/js/Support/printing/ticketSamples.js';

describe('document element catalog', () => {
    test('offers exactly the blocks the print views render', () => {
        assert.deepEqual(
            DOCUMENT_ELEMENT_TYPES.map((type) => type.id),
            [
                'rich_text',
                'quote_table',
                'columns',
                'separator',
                'spacer',
                'signature',
                'image',
                'shape',
            ],
        );
    });

    test('marks which blocks flow with the text and which ones float', () => {
        const flow = DOCUMENT_ELEMENT_TYPES.filter((type) => type.positionType === 'flow').map((type) => type.id);
        const absolute = DOCUMENT_ELEMENT_TYPES
            .filter((type) => type.positionType === 'absolute')
            .map((type) => type.id);

        assert.deepEqual(flow, ['rich_text', 'quote_table', 'columns', 'separator', 'spacer', 'signature']);
        assert.deepEqual(absolute, ['image', 'shape']);
    });

    test('a new text block starts with the business data', () => {
        const element = createDocumentElement('rich_text');

        assert.equal(element.data.positionType, 'flow');
        assert.ok(element.data.content.includes('{{negocio.nombre}}'));
        assert.equal(isAbsoluteElement(element), false);
    });

    test('a new concept table keeps the colors the print view expects', () => {
        const element = createDocumentElement('quote_table');

        assert.equal(element.data.headerColor, '#f3f4f6');
        assert.equal(element.data.headerTextColor, '#111827');
        assert.equal(element.data.showImages, false);
        assert.equal(element.data.showBreakdown, true);
    });

    test('a signature and a separator carry their own geometry', () => {
        assert.equal(createDocumentElement('signature').data.lineWidth, '200px');
        assert.equal(createDocumentElement('signature').data.align, 'center');
        assert.equal(createDocumentElement('separator').data.height, 2);
        assert.equal(createDocumentElement('spacer').data.height, 20);
    });

    test('floating blocks land slightly apart instead of on top of each other', () => {
        const first = createDocumentElement('image', { absoluteIndex: 0 });
        const second = createDocumentElement('image', { absoluteIndex: 1 });

        assert.equal(isAbsoluteElement(first), true);
        assert.equal(first.data.x, 50);
        assert.equal(second.data.x, 70);
        assert.equal(second.data.y, 70);
    });

    test('two blocks of the same type never share an id, and a given id is kept', () => {
        assert.notEqual(createDocumentElement('spacer').id, createDocumentElement('spacer').id);
        assert.equal(createDocumentElement('spacer', { id: 'fixed-id' }).id, 'fixed-id');
    });

    test('names a block, with a fallback for an unknown type', () => {
        assert.equal(elementLabel({ type: 'quote_table' }), 'Tabla de conceptos');
        assert.equal(elementLabel({ type: 'no-existe' }), 'Texto');
        assert.equal(documentElementMeta('shape').positionType, 'absolute');
    });

    test('strips the HTML of a rich text block', () => {
        assert.equal(stripHtml('<p>Hola <strong>mundo</strong></p><p>Adiós</p>'), 'Hola mundo\nAdiós');
        assert.equal(stripHtml('<p>a<br>b</p>'), 'a b');
        assert.equal(stripHtml(null), '');
    });

    test('summarizes a block with the sample data', () => {
        assert.equal(elementSummary(createDocumentElement('rich_text')), 'Abarrotes La Esquina');
        assert.equal(elementSummary(createDocumentElement('columns')), '2 columnas');
        assert.equal(elementSummary(createDocumentElement('quote_table')), 'Cantidad · Descripción · Total');
        assert.equal(elementSummary(createDocumentElement('spacer')), '20 px de espacio');
        assert.equal(elementSummary(createDocumentElement('signature')), 'Firma');
        assert.equal(elementSummary(createDocumentElement('image')), 'Sin imagen seleccionada');
        assert.equal(elementSummary(createDocumentElement('shape')), 'Rectángulo');
    });

    test('a text block without content still has a summary', () => {
        const element = createDocumentElement('rich_text');
        element.data.content = '<p></p>';

        assert.equal(elementSummary(element), 'Sin contenido');
    });

    test('offers the shapes and alignments of the print view', () => {
        assert.deepEqual(SHAPE_OPTIONS.map((shape) => shape.value), ['rectangle', 'circle', 'star']);
        assert.deepEqual(DOCUMENT_ALIGN_OPTIONS.map((option) => option.value), ['start', 'center', 'end']);
    });
});

describe('columns block', () => {
    test('a new block starts with two text columns', () => {
        const element = createDocumentElement('columns');

        assert.equal(element.type, 'columns');
        assert.equal(element.data.gap, '20px');
        assert.equal(element.data.positionType, 'flow');
        assert.equal(element.data.items.length, 2);
        assert.deepEqual(element.data.items.map((column) => column.kind), ['text', 'text']);
        assert.equal(columnItems(element).length, 2);
    });

    test('every column can hold a signature instead of a text', () => {
        const element = createDocumentElement('columns');
        const [first] = element.data.items;

        assert.equal(first.label, 'Firma');
        assert.equal(first.align, 'center');
        assert.equal(first.lineWidth, '100%');
        assert.deepEqual(COLUMN_KIND_OPTIONS.map((option) => option.value), ['text', 'signature']);
    });

    test('grows and shrinks without dropping the content already written', () => {
        const items = createDocumentElement('columns').data.items;
        items[1] = { ...items[1], kind: 'signature', label: 'Recibí' };

        const wide = resizeColumnItems(items, 4);

        assert.equal(wide.length, 4);
        assert.equal(wide[1].kind, 'signature');
        assert.equal(wide[1].label, 'Recibí');
        assert.equal(wide[3].kind, 'text');

        const narrow = resizeColumnItems(wide, 1);

        assert.equal(narrow.length, 1);
        assert.ok(narrow[0].content.includes('{{negocio.nombre}}'));
    });

    test('never goes past twelve columns nor below one', () => {
        assert.equal(resizeColumnItems([], 30).length, MAX_DOCUMENT_COLUMNS);
        assert.equal(resizeColumnItems([], 0).length, 1);
        assert.equal(resizeColumnItems([], 'no es un número').length, 1);
        assert.deepEqual(DOCUMENT_COLUMN_COUNT_OPTIONS.map((option) => option.value), [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]);
    });

    test('reads the texts of a template saved with the old two-column block', () => {
        const legacy = {
            id: 'legacy',
            type: 'columns_2',
            data: { positionType: 'flow', gap: '10px', col1: '<p>Uno</p>', col2: '<p>Dos</p>' },
        };

        assert.deepEqual(columnItems(legacy).map((column) => column.content), ['<p>Uno</p>', '<p>Dos</p>']);

        const normalized = normalizeDocumentElement(legacy);

        assert.equal(normalized.type, 'columns');
        assert.equal(normalized.data.gap, '10px');
        assert.equal(normalized.data.positionType, 'flow');
        assert.equal(normalized.data.items.length, 2);
        assert.equal(elementSummary(normalized), '2 columnas');
        // The stored element is never mutated, the editor keeps working on a copy.
        assert.equal(legacy.type, 'columns_2');
        assert.equal(legacy.data.items, undefined);
    });

    test('a block that is not the old two-column one is left untouched', () => {
        const element = createDocumentElement('columns');

        assert.equal(normalizeDocumentElement(element), element);
        assert.equal(normalizeDocumentElement(null), null);
    });
});

describe('sample document', () => {
    test('the concept table shows unit prices and line totals', () => {
        const rows = sampleQuoteRows();

        assert.equal(rows.length, SAMPLE_SALE_ITEMS.length);
        assert.equal(rows[0].quantity, 2);
        assert.equal(rows[0].unitPrice, 18);
        assert.equal(rows[0].lineTotal, 36);
    });

    test('the breakdown adds the tax of the sample sale', () => {
        const breakdown = sampleQuoteBreakdown();

        assert.equal(breakdown.subtotal, 151.5);
        assert.ok(Math.abs(breakdown.tax - 24.24) < 0.001);
        assert.ok(Math.abs(breakdown.total - 175.74) < 0.001);
    });

    test('an empty document breaks down to zero', () => {
        assert.deepEqual(sampleQuoteBreakdown([]), { subtotal: 0, tax: 0, total: 0 });
    });
});
