import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import { buildSalesTableLines, formatAmount } from '../../../resources/js/Support/printing/salesTable.js';

const items = [
    { quantity: 2, description: 'Coca-Cola 600 ml', lineTotal: 36 },
    { quantity: 1, description: 'Sabritas Original 45 g', lineTotal: 18.5 },
];

describe('sales table lines', () => {
    test('every line of the 58 mm paper is exactly 32 characters', () => {
        const { lines } = buildSalesTableLines(items, 32);

        assert.ok(lines.length > 0);
        lines.forEach((line) => assert.equal(line.text.length, 32, line.text));
    });

    test('every line of the 80 mm paper is exactly 48 characters', () => {
        const { lines } = buildSalesTableLines(items, 48);

        lines.forEach((line) => assert.equal(line.text.length, 48, line.text));
    });

    test('the header has the quantity, the concept and the total right aligned', () => {
        const { header } = buildSalesTableLines(items, 32);

        assert.ok(header.startsWith('Cant'));
        assert.equal(header.slice(5, 22).trim(), 'Concepto');
        assert.ok(header.endsWith('Total'));
        assert.equal(header.slice(22), '     Total');
    });

    test('an item prints its quantity, its concept and its amount', () => {
        const { rows } = buildSalesTableLines(items, 32);

        assert.equal(rows[0], '2    Coca-Cola 600 ml     $36.00');
        assert.equal(rows[1], '1    Sabritas Original    $18.50');
    });

    test('a long concept is cut, never wrapped', () => {
        const { rows } = buildSalesTableLines(items, 32);

        // 17 characters of room: the rest of the name is dropped.
        assert.equal(rows[1].slice(5, 22), 'Sabritas Original');
    });

    test('the room of the concept grows on the 80 mm paper', () => {
        const { rows } = buildSalesTableLines(items, 48);

        assert.equal(rows[1].slice(5, 38), 'Sabritas Original 45 g'.padEnd(33, ' '));
    });

    test('amounts carry thousands separators like number_format', () => {
        const { rows } = buildSalesTableLines([{ quantity: 1, description: 'Pantalla', lineTotal: 1234.5 }], 32);

        assert.ok(rows[0].endsWith(' $1,234.50'));
    });

    test('the dashes surround the header and the items', () => {
        const { lines } = buildSalesTableLines(items, 32);

        assert.equal(lines[0].text, '-'.repeat(32));
        assert.equal(lines[2].text, '-'.repeat(32));
        assert.equal(lines.at(-1).text, '-'.repeat(32));
    });

    test('only the header is bold', () => {
        const { lines } = buildSalesTableLines(items, 32);

        assert.deepEqual(
            lines.map((line) => line.bold),
            [false, true, false, false, false, false],
        );
    });

    test('a sale without items prints nothing, like the encoder', () => {
        assert.deepEqual(buildSalesTableLines([], 32).lines, []);
        assert.deepEqual(buildSalesTableLines(undefined, 32).lines, []);
    });

    test('amounts are formatted with two decimals', () => {
        assert.equal(formatAmount(36), '36.00');
        assert.equal(formatAmount('18.5'), '18.50');
        assert.equal(formatAmount(null), '0.00');
        assert.equal(formatAmount(1234.5), '1,234.50');
    });
});
