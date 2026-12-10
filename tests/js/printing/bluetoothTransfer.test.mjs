import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    WRITE_BLOCK_SIZES,
    base64ToBytes,
    writeInBlocks,
} from '../../../resources/js/Support/printing/bluetoothTransfer.js';

const METHOD = 'writeValueWithoutResponse';

/** Ticket bytes of a 58 mm printer: 48 bytes per row of a 200 row logo. */
const TICKET_BYTES = 48 * 200;

function ticketPayload(size = TICKET_BYTES) {
    const bytes = new Uint8Array(size);

    for (let i = 0; i < size; i++) {
        bytes[i] = i % 256;
    }

    return bytes;
}

/**
 * A characteristic that refuses blocks larger than `maxBlock` the way a printer
 * with a small attribute length does, and that keeps every accepted block.
 */
function characteristic({ maxBlock = Infinity, failAfter = Infinity } = {}) {
    const accepted = [];

    return {
        accepted,
        [METHOD]: async (block) => {
            if (accepted.length >= failAfter) {
                throw new Error('GATT Server is disconnected.');
            }

            if (block.byteLength > maxBlock) {
                throw new Error(`Value is longer than max attribute length (${maxBlock}).`);
            }

            accepted.push(Uint8Array.from(block));
        },
        joined: () => Buffer.concat(accepted.map((block) => Buffer.from(block))),
    };
}

describe('bluetooth transfer', () => {
    test('the base64 payload keeps every byte in order', () => {
        const bytes = ticketPayload(1000);
        const encoded = Buffer.from(bytes).toString('base64');

        assert.deepEqual(Array.from(base64ToBytes(encoded)), Array.from(bytes));
    });

    test('a logo travels in a handful of blocks, not in 20 byte slices', async () => {
        const bytes = ticketPayload();
        const printer = characteristic();

        const result = await writeInBlocks(printer, METHOD, bytes);

        assert.equal(result.blockSize, WRITE_BLOCK_SIZES[0]);
        assert.equal(result.writes, Math.ceil(bytes.byteLength / 512));
        assert.ok(result.writes <= 19, `demasiados bloques: ${result.writes}`);
        assert.deepEqual(Array.from(printer.joined()), Array.from(bytes));
    });

    test('the ticket arrives with no pause between blocks', async () => {
        const bytes = ticketPayload();
        const started = Date.now();

        await writeInBlocks(characteristic(), METHOD, bytes);

        // 480 blocks of the old 20 byte loop waited 25 ms each: 12 seconds.
        assert.ok(Date.now() - started < 500, 'la transferencia sigue esperando entre bloques');
    });

    test('a printer that refuses big blocks still gets the whole ticket', async () => {
        const bytes = ticketPayload();
        const printer = characteristic({ maxBlock: 244 });
        const fallbacks = [];

        const result = await writeInBlocks(printer, METHOD, bytes, (info) => fallbacks.push(info));

        assert.equal(result.blockSize, 244);
        assert.equal(fallbacks.length, 1);
        assert.equal(fallbacks[0].from, 512);
        assert.equal(fallbacks[0].to, 244);
        assert.deepEqual(Array.from(printer.joined()), Array.from(bytes));
    });

    test('the ladder ends on one BLE packet for the strictest printer', async () => {
        const bytes = ticketPayload();
        const printer = characteristic({ maxBlock: 20 });

        const result = await writeInBlocks(printer, METHOD, bytes);

        assert.equal(result.blockSize, 20);
        assert.equal(printer.accepted.length, Math.ceil(bytes.byteLength / 20));
        assert.deepEqual(Array.from(printer.joined()), Array.from(bytes));
    });

    test('a link that drops mid ticket fails instead of printing half of it', async () => {
        const printer = characteristic({ failAfter: 3 });

        await assert.rejects(
            () => writeInBlocks(printer, METHOD, ticketPayload()),
            /Error al enviar datos: GATT Server is disconnected/,
        );
        assert.equal(printer.accepted.length, 3);
    });

    test('a printer that takes no block at all reports the failure', async () => {
        const printer = characteristic({ maxBlock: 4 });

        await assert.rejects(
            () => writeInBlocks(printer, METHOD, ticketPayload()),
            /Error al enviar datos/,
        );
    });
});
