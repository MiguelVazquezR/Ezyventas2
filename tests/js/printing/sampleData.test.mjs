import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    SAMPLE_RUN_CLASS,
    documentElementUsesSampleData,
    labelElementUsesSampleData,
    plainRuns,
    resolvePreviewText,
    sampleHtml,
    sampleRuns,
    ticketElementUsesSampleData,
    usesSampleData,
} from '../../../resources/js/Support/printing/sampleData.js';
import { wrapRunsToWidth, wrapToWidth } from '../../../resources/js/Support/printing/paperMetrics.js';
import { elementSummary as ticketSummary } from '../../../resources/js/Pages/Template/Partials/ticketElements.js';

/** Values the editor read from the records of the branch. */
const REAL_VALUES = {
    'negocio.nombre': 'Abarrotes Don Pepe',
    'negocio.direccion': 'Calle Hidalgo 12, León, Gto.',
    'sucursal.nombre': 'Sucursal Norte',
    'cliente.nombre': 'Juan Pérez',
    'v.folio': 'TK-000184',
};

/** Rows the editor read from a real sale. */
const REAL_ITEMS = [{ quantity: 2, description: 'Coca-Cola 600 ml', lineTotal: 36 }];

describe('sample data of the previews', () => {
    test('a variable with a record in the branch prints it and is not marked', () => {
        assert.deepEqual(sampleRuns('{{negocio.nombre}}', REAL_VALUES), [
            { text: 'Abarrotes Don Pepe', sample: false },
        ]);
        assert.deepEqual(sampleRuns('Folio: {{v.folio}}', REAL_VALUES), [
            { text: 'Folio: TK-000184', sample: false },
        ]);
        assert.equal(usesSampleData('{{negocio.direccion}}', REAL_VALUES), false);
        assert.equal(usesSampleData('{{cliente.nombre}}', REAL_VALUES), false);
    });

    test('a variable without a record in the branch falls back to the sample, marked', () => {
        assert.deepEqual(sampleRuns('{{negocio.nombre}}', {}), [
            { text: 'Abarrotes La Esquina', sample: true },
        ]);
        assert.deepEqual(sampleRuns('{{negocio.nombre}}', { 'negocio.nombre': '   ' }), [
            { text: 'Abarrotes La Esquina', sample: true },
        ]);
        // The branch has no service order yet, so its folio is an example.
        assert.deepEqual(sampleRuns('{{os.folio}}', REAL_VALUES), [
            { text: 'OS-000912', sample: true },
        ]);
        assert.equal(usesSampleData('{{os.folio}}', REAL_VALUES), true);
        assert.equal(usesSampleData('Total', REAL_VALUES), false);
    });

    test('a text can mix real data, literal text and examples in order', () => {
        const runs = sampleRuns('{{negocio.nombre}} · {{cliente.nombre}} · {{negocio.telefono}}', REAL_VALUES);

        assert.deepEqual(runs, [
            // The literal text merges with the real value: both are printed as they are.
            { text: 'Abarrotes Don Pepe · Juan Pérez · ', sample: false },
            // The branch has no phone recorded, so it prints the sample one.
            { text: '477 123 4567', sample: true },
        ]);
    });

    test('an unknown placeholder stays visible and is not marked as sample', () => {
        assert.deepEqual(sampleRuns('{{cotizacion.custom.color}}', REAL_VALUES), [
            { text: '{{cotizacion.custom.color}}', sample: false },
        ]);
    });

    test('resolving without flags gives the text the paper prints', () => {
        assert.equal(resolvePreviewText('{{negocio.nombre}}: {{v.folio}}', REAL_VALUES), 'Abarrotes Don Pepe: TK-000184');
        assert.equal(resolvePreviewText('{{negocio.nombre}}: {{v.folio}}', {}), 'Abarrotes La Esquina: TK-000184');
        assert.equal(resolvePreviewText('', REAL_VALUES), '');
        assert.equal(resolvePreviewText(null, REAL_VALUES), '');
        assert.deepEqual(plainRuns('Hola'), [{ text: 'Hola', sample: false }]);
        assert.deepEqual(plainRuns(''), []);
    });

    test('rich text keeps its tags and marks the values without a record inside', () => {
        const html = sampleHtml(
            '<p><strong>{{negocio.nombre}}</strong><br>{{cliente.nombre}}</p>',
            { 'negocio.nombre': 'Abarrotes Don Pepe' },
        );

        assert.equal(
            html,
            `<p><strong>Abarrotes Don Pepe</strong><br><span class="${SAMPLE_RUN_CLASS}">María Fernanda López</span></p>`,
        );
    });

    test('a value with special characters never breaks the HTML of a rich text', () => {
        const html = sampleHtml('<p>{{negocio.nombre}}</p>', { 'negocio.nombre': 'Abarrotes & Cía <MX>' });

        assert.equal(html, '<p>Abarrotes &amp; Cía &lt;MX&gt;</p>');
    });
});

describe('which blocks of a preview are sample data', () => {
    const preview = { values: REAL_VALUES, items: REAL_ITEMS };

    test('a ticket block is sample when it reads a variable without a record', () => {
        assert.equal(ticketElementUsesSampleData({ type: 'text', data: { text: '{{negocio.nombre}}' } }, preview), false);
        assert.equal(ticketElementUsesSampleData({ type: 'text', data: { text: '{{os.folio}}' } }, preview), true);
        assert.equal(ticketElementUsesSampleData({ type: 'barcode', data: { value: '{{v.folio}}' } }, preview), false);
        assert.equal(ticketElementUsesSampleData({ type: 'qr', data: { value: '{{os.folio}}' } }, preview), true);
        assert.equal(ticketElementUsesSampleData({ type: 'separator', data: {} }, preview), false);
    });

    test('the products table is sample only when the branch has no rows to draw', () => {
        assert.equal(ticketElementUsesSampleData({ type: 'sales_table', data: {} }, preview), false);
        assert.equal(
            ticketElementUsesSampleData({ type: 'sales_table', data: {} }, { values: REAL_VALUES, items: [] }),
            true,
        );
        assert.equal(ticketElementUsesSampleData({ type: 'sales_table', data: {} }, {}), true);
    });

    test('a label block is sample when it reads a variable without a record', () => {
        assert.equal(labelElementUsesSampleData({ type: 'text', data: { value: '{{p.nombre}}' } }, preview), true);
        assert.equal(labelElementUsesSampleData({ type: 'barcode', data: { value: '{{p.codigo_barras}}' } }, preview), true);
        assert.equal(labelElementUsesSampleData({ type: 'text', data: { value: '{{sucursal.nombre}}' } }, preview), false);
        assert.equal(labelElementUsesSampleData({ type: 'image', data: { url: '/logo.png' } }, preview), false);
        assert.equal(
            labelElementUsesSampleData(
                { type: 'text', data: { value: '{{p.nombre}}' } },
                { values: { 'p.nombre': 'Coca-Cola 600 ml' } },
            ),
            false,
        );
    });

    test('a block of a quote is sample when it reads a variable without a record', () => {
        const columns = [{ content: '<p>{{cliente.nombre}}</p>', label: 'Firma' }];

        assert.equal(
            documentElementUsesSampleData({ type: 'rich_text', data: { content: '<p>{{cliente.nombre}}</p>' } }, preview),
            false,
        );
        assert.equal(
            documentElementUsesSampleData({ type: 'rich_text', data: { content: '<p>{{cotizacion.folio}}</p>' } }, preview),
            true,
        );
        assert.equal(documentElementUsesSampleData({ type: 'signature', data: { label: 'Firma' } }, preview), false);
        assert.equal(documentElementUsesSampleData({ type: 'columns', data: {} }, preview, columns), false);
        assert.equal(
            documentElementUsesSampleData({ type: 'columns', data: {} }, preview, [{ content: '{{cotizacion.folio}}' }]),
            true,
        );
        assert.equal(documentElementUsesSampleData({ type: 'quote_table', data: {} }, preview), false);
        assert.equal(
            documentElementUsesSampleData({ type: 'quote_table', data: {} }, { values: REAL_VALUES, items: [] }),
            true,
        );
    });

    test('the elements list describes a block with the real data of the branch', () => {
        const element = { id: 'one', type: 'text', data: { text: '{{negocio.nombre}}' } };

        assert.equal(ticketSummary(element, REAL_VALUES), 'Abarrotes Don Pepe');
        assert.equal(ticketSummary(element, {}), 'Abarrotes La Esquina');
    });
});

describe('wrapping of the runs', () => {
    const textOf = (lines) => lines.map((line) => line.map((run) => run.text).join(''));

    test('the lines are exactly the ones of the printer wrap', () => {
        const text = '{{negocio.nombre}}\n\nAv. Juárez 145, Col. Centro, León, Gto. Total: 214.02';

        assert.deepEqual(
            textOf(wrapRunsToWidth(sampleRuns(text, REAL_VALUES), 20)),
            wrapToWidth(resolvePreviewText(text, REAL_VALUES), 20),
        );
    });

    test('a sample run that crosses a line break keeps its flag on both lines', () => {
        const lines = wrapRunsToWidth([{ text: 'aaaaaa', sample: false }, { text: 'bbbbbb', sample: true }], 5);

        assert.deepEqual(lines, [
            [{ text: 'aaaaa', sample: false }],
            [{ text: 'a', sample: false }, { text: 'bbbb', sample: true }],
            [{ text: 'bb', sample: true }],
        ]);
    });

    test('an empty text is one empty line, as in the printer wrap', () => {
        assert.deepEqual(wrapRunsToWidth(plainRuns(''), 32), [[]]);
        assert.deepEqual(wrapRunsToWidth([], 32), [[]]);
    });
});
