import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    TICKET_FOOTER_TEXT,
    imageWidthPercent,
    normalizeAlign,
    ticketFromServer,
    ticketLayout,
} from '../../../resources/js/Support/printing/ticketLayout.js';

const textOp = (id, text, align = 'left') => ({
    id,
    type: 'text',
    data: { text, align },
});

describe('ticket layout', () => {
    test('cuts the text at the characters of the roll', () => {
        const ops = ticketLayout({
            paperWidth: '58mm',
            elements: [textOp('a', 'x'.repeat(40))],
        });

        assert.equal(ops[0].text, 'x'.repeat(32));
        assert.equal(ops[1].text, 'x'.repeat(8));
    });

    test('keeps the alignment of every line of a text', () => {
        const ops = ticketLayout({
            elements: [textOp('a', 'Gracias por su compra', 'center')],
        });

        assert.equal(ops[0].align, 'center');
        assert.equal(ops[0].type, 'text');
    });

    test('draws the separator as wide as the paper', () => {
        const ops = ticketLayout({ paperWidth: '80mm', elements: [{ id: 's', type: 'separator' }] });

        assert.equal(ops[0].text, '-'.repeat(48));
    });

    test('a blank line advances one row', () => {
        const ops = ticketLayout({ elements: [{ id: 'b', type: 'line_break' }] });

        assert.deepEqual(ops[0], { type: 'blank' });
    });

    test('the sales table is printed with the real items, and not at all when there are none', () => {
        const items = [
            { quantity: 2, description: 'Filtro de aceite', lineTotal: 270 },
            { quantity: 1, description: 'Balata delantera', lineTotal: 380 },
        ];

        const withItems = ticketLayout({
            paperWidth: '80mm',
            elements: [{ id: 't', type: 'sales_table' }],
            items,
        });

        assert.equal(withItems[0].text, '-'.repeat(48));
        assert.equal(withItems[1].bold, true);
        assert.ok(withItems[1].text.startsWith('Cant'));
        assert.equal(withItems[2].text, '-'.repeat(48));
        assert.ok(withItems[3].text.includes('Filtro de aceite'));
        assert.ok(withItems[3].text.trimEnd().endsWith('$270.00'));
        assert.ok(withItems[4].text.includes('Balata delantera'));
        assert.equal(withItems[5].text, '-'.repeat(48));

        const withoutItems = ticketLayout({
            paperWidth: '80mm',
            elements: [{ id: 't', type: 'sales_table' }],
            items: [],
        });

        assert.ok(withoutItems.every((op) => op.type !== 'text' || op.text === TICKET_FOOTER_TEXT));
    });

    test('an image is measured against the printable width of the paper', () => {
        const ops = ticketLayout({
            paperWidth: '80mm',
            elements: [
                { id: 'i', type: 'image', data: { url: '/storage/logo.png', widthPercent: 50 } },
            ],
        });

        assert.equal(ops[0].type, 'image');
        assert.equal(ops[0].widthMm, 36);
        assert.equal(ops[0].url, '/storage/logo.png');
        assert.ok(ops[0].maxHeightMm > ops[0].widthMm);
    });

    test('the codes carry their value and their real size', () => {
        const ops = ticketLayout({
            elements: [
                { id: 'b', type: 'barcode', data: { value: 'V-001', type: 'CODE128', height: 100 } },
                { id: 'q', type: 'qr', data: { value: 'https://ezyventas.com/v/1', size: 6 } },
            ],
        });

        assert.equal(ops[0].type, 'symbol');
        assert.equal(ops[0].kind, 'barcode');
        assert.equal(ops[0].moduleDots, 2);
        assert.equal(ops[0].heightDots, 100);

        assert.equal(ops[1].kind, 'qr');
        assert.equal(ops[1].moduleDots, 6);
        assert.equal(ops[1].value, 'https://ezyventas.com/v/1');
    });

    test('the brand line closes the ticket and the feed lines come after it', () => {
        const ops = ticketLayout({ elements: [textOp('a', 'Total')], feedLines: 2 });

        assert.deepEqual(ops.at(-3), {
            type: 'text',
            text: TICKET_FOOTER_TEXT,
            align: 'center',
            bold: true,
        });
        assert.deepEqual(ops.at(-2), { type: 'blank' });
        assert.deepEqual(ops.at(-1), { type: 'blank' });
    });

    test('an unknown alignment prints on the left', () => {
        assert.equal(normalizeAlign('justify'), 'left');
        assert.equal(normalizeAlign(undefined), 'left');
        assert.equal(normalizeAlign('right'), 'right');
    });

    test('the width of an image never leaves the 10–100 range of the encoder', () => {
        assert.equal(imageWidthPercent({ data: { widthPercent: 0 } }), 10);
        assert.equal(imageWidthPercent({ data: { widthPercent: 250 } }), 100);
        assert.equal(imageWidthPercent({ data: {} }), 100);
    });

    test('the ticket of the server carries its own roll and feed lines', () => {
        const ticket = ticketFromServer({
            paper_width: '58mm',
            feed_lines: 3,
            elements: [{ id: 'a', type: 'separator' }],
            items: [],
        });

        assert.equal(ticket.paperWidth, '58mm');
        assert.equal(ticket.feedLines, 3);
        assert.equal(ticket.elements.length, 1);
    });

    test('a roll of 58 mm keeps the 32 characters of its paper', () => {
        const ops = ticketLayout({ paperWidth: '58mm', elements: [{ type: 'separator' }] });

        assert.equal(ops[0].text, '-'.repeat(32));
    });
});
