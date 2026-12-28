import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import { TICKET_FOOTER_TEXT } from '../../../resources/js/Support/printing/ticketLayout.js';
import { ticketToText } from '../../../resources/js/Support/printing/ticketText.js';

describe('ticket as plain text', () => {
    test('keeps the lines of the ticket in order', () => {
        const text = ticketToText({
            paperWidth: '80mm',
            elements: [
                { id: 'a', type: 'text', data: { text: 'Abarrotes La Esquina', align: 'center' } },
                { id: 's', type: 'separator' },
                { id: 'b', type: 'text', data: { text: 'Folio: V-001' } },
            ],
        });

        assert.equal(
            text,
            [
                'Abarrotes La Esquina',
                '-'.repeat(48),
                'Folio: V-001',
                TICKET_FOOTER_TEXT,
            ].join('\n'),
        );
    });

    test('the sales table travels with the real items', () => {
        const text = ticketToText({
            paperWidth: '58mm',
            elements: [{ id: 't', type: 'sales_table' }],
            items: [{ quantity: 1, description: 'Aceite 5W-30', lineTotal: 320 }],
        });

        assert.ok(text.includes('Aceite 5W-30'));
        assert.ok(text.includes('$320.00'));
    });

    test('codes are written as their value so a link stays tappable', () => {
        const text = ticketToText({
            elements: [{ id: 'q', type: 'qr', data: { value: 'https://ezyventas.com/v/1' } }],
        });

        assert.ok(text.includes('https://ezyventas.com/v/1'));
    });

    test('images and the blank lines fed before the cut are not part of the message', () => {
        const text = ticketToText({
            elements: [
                { id: 'a', type: 'text', data: { text: 'Total $270.00' } },
                { id: 'i', type: 'image', data: { url: '/storage/logo.png' } },
                { id: 'b', type: 'line_break' },
            ],
            feedLines: 4,
        });

        // The blank line is a row of the paper, so the message keeps it; the
        // lines fed before the cut are not part of the message.
        assert.equal(text, `Total $270.00\n\n${TICKET_FOOTER_TEXT}`);
        assert.ok(!text.endsWith('\n'));
    });

    test('an empty template still closes with the brand line', () => {
        assert.equal(ticketToText({ elements: [] }), TICKET_FOOTER_TEXT);
        assert.equal(ticketToText(), TICKET_FOOTER_TEXT);
    });
});
