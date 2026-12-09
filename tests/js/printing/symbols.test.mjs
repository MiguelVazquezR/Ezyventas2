import test, { describe } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

import { prepareZXingModule as prepareReader, readBarcodes } from 'zxing-wasm/reader';
import { prepareZXingModule as prepareWriter, writeBarcode } from 'zxing-wasm/writer';

import {
    BARCODE_TYPE_OPTIONS,
    normalizeSymbolSvg,
    placeholderModules,
    placeholderSymbol,
    renderSymbol,
    writerOptionsFor,
} from '../../../resources/js/Support/printing/symbolImages.js';

/**
 * The wasm builds are read from disk because Node cannot fetch a `file://` URL.
 * They are prepared before the module under test runs its first encoding.
 */
prepareWriter({
    overrides: {
        wasmBinary: readFileSync(new URL('../../../node_modules/zxing-wasm/dist/writer/zxing_writer.wasm', import.meta.url)),
    },
});

prepareReader({
    overrides: {
        wasmBinary: readFileSync(new URL('../../../node_modules/zxing-wasm/dist/reader/zxing_reader.wasm', import.meta.url)),
    },
});

/** Expands the one channel symbol into the RGBA pixels the reader accepts. */
const toRgba = ({ data, width, height }, scale = 4) => {
    const outWidth = width * scale;
    const outHeight = height * scale;
    const pixels = new Uint8ClampedArray(outWidth * outHeight * 4);

    for (let y = 0; y < outHeight; y++) {
        for (let x = 0; x < outWidth; x++) {
            const value = data[Math.floor(y / scale) * width + Math.floor(x / scale)];
            const index = (y * outWidth + x) * 4;

            pixels[index] = value;
            pixels[index + 1] = value;
            pixels[index + 2] = value;
            pixels[index + 3] = 255;
        }
    }

    return { data: pixels, width: outWidth, height: outHeight };
};

describe('symbol svg', () => {
    test('drops the xml declaration and stretches the svg to its box', () => {
        const source = '<?xml version="1.0"?>\n<svg width="112" height="50"><rect x="0" /></svg>';
        const svg = normalizeSymbolSvg(source, 112, 50);

        assert.ok(!svg.includes('<?xml'));
        assert.ok(svg.includes('viewBox="0 0 112 50"'));
        assert.ok(svg.includes('preserveAspectRatio="none"'));
        assert.ok(svg.includes('<rect x="0" />'));
    });

    test('an empty document is not a svg', () => {
        assert.equal(normalizeSymbolSvg(null, 10, 10), '');
    });
});

describe('symbol encoding', () => {
    test('offers the four symbologies the encoder supports', () => {
        assert.deepEqual(BARCODE_TYPE_OPTIONS, ['CODE128', 'CODE39', 'EAN13', 'UPC-A']);
    });

    test('maps the editor types to the writer formats', () => {
        assert.equal(writerOptionsFor({ kind: 'barcode', barcodeType: 'CODE128' }).format, 'Code128');
        assert.equal(writerOptionsFor({ kind: 'barcode', barcodeType: 'UPC-A' }).format, 'UPCA');
        assert.equal(writerOptionsFor({ kind: 'qr' }).format, 'QRCode');
    });

    test('one module is one pixel and the quiet zone is not counted', () => {
        const options = writerOptionsFor({ kind: 'barcode', barcodeType: 'CODE128' });

        assert.equal(options.scale, 1);
        assert.equal(options.addQuietZones, false);
        assert.equal(options.addHRT, false);
    });

    test('a barcode is drawn with the module count of the symbol', async () => {
        const result = await renderSymbol({ kind: 'barcode', value: 'TK-000184' });

        assert.equal(result.error, null);
        assert.equal(result.isPlaceholder, false);
        assert.ok(result.modules > 0);
        assert.ok(result.svg.includes(`viewBox="0 0 ${result.modules} 50"`));
    });

    test('a qr is a square of modules', async () => {
        const result = await renderSymbol({ kind: 'qr', value: 'https://ezyventas.com/ticket/TK-000184' });

        assert.equal(result.error, null);
        assert.equal(result.isPlaceholder, false);
        assert.ok(result.svg.includes(`viewBox="0 0 ${result.modules} ${result.modules}"`));
    });

    test('an empty value is reported instead of drawn', async () => {
        const result = await renderSymbol({ kind: 'barcode', value: '   ' });

        assert.equal(result.svg, null);
        assert.equal(result.isPlaceholder, false);
        assert.match(result.error, /Escribe el valor/);
    });

    test('an unknown symbology is reported instead of drawn', async () => {
        const result = await renderSymbol({ kind: 'barcode', value: 'ABC', barcodeType: 'PDF417' });

        assert.equal(result.svg, null);
        assert.equal(result.isPlaceholder, false);
        assert.match(result.error, /no está disponible/);
    });

    // A template never shows an empty box: the value is wrong, but the paper
    // still needs the symbol to show where the code lands.
    test('an invalid EAN13 is explained and drawn as a placeholder', async () => {
        const result = await renderSymbol({ kind: 'barcode', value: '7501055300123', barcodeType: 'EAN13' });

        assert.equal(result.isPlaceholder, true);
        assert.equal(result.modules, 95);
        assert.match(result.error, /dígito verificador/);
        assert.ok(result.svg.includes('viewBox="0 0 95 50"'));
    });
});

describe('placeholder symbols', () => {
    const requests = [
        [{ kind: 'barcode', barcodeType: 'CODE128', value: 'TK-000184' }, 112],
        [{ kind: 'barcode', barcodeType: 'CODE39', value: 'ABC123' }, 103],
        [{ kind: 'barcode', barcodeType: 'EAN13', value: '7501055300123' }, 95],
        [{ kind: 'barcode', barcodeType: 'UPC-A', value: '01234567890' }, 95],
    ];

    requests.forEach(([request, modules]) => {
        test(`the ${request.barcodeType} placeholder takes the modules of the real code`, () => {
            const symbol = placeholderSymbol(request, 'motivo');

            assert.equal(symbol.modules, modules);
            assert.equal(symbol.modules, placeholderModules(request));
            assert.equal(symbol.isPlaceholder, true);
            assert.equal(symbol.error, 'motivo');
            assert.ok(symbol.svg.includes(`viewBox="0 0 ${modules} 50"`));
            // Bars only: nothing else is inked on the paper.
            assert.ok(symbol.svg.includes('<rect'));
        });
    });

    test('the qr placeholder is a square matrix of the version the value needs', () => {
        const short = placeholderSymbol({ kind: 'qr', value: 'a' }, 'motivo');
        const long = placeholderSymbol({ kind: 'qr', value: 'https://ezyventas.com/ticket/TK-000184' }, 'motivo');

        // Version 1 is 21 modules and each version adds four.
        assert.equal(short.modules, 21);
        assert.equal(short.modules % 4, 1);
        assert.ok(long.modules >= 25);
        assert.equal(long.modules, placeholderModules({ kind: 'qr', value: 'https://ezyventas.com/ticket/TK-000184' }));
        assert.ok(long.svg.includes(`viewBox="0 0 ${long.modules} ${long.modules}"`));
    });

    test('the qr placeholder carries its three locators', () => {
        const { svg, modules } = placeholderSymbol({ kind: 'qr', value: 'TK-000184' }, 'motivo');
        const corner = modules - 7;

        // The top border of each seven module locator is one run of ink.
        assert.ok(svg.includes('<rect x="0" y="0" width="7" height="1"'));
        assert.ok(svg.includes(`<rect x="${corner}" y="0" width="7" height="1"`));
        assert.ok(svg.includes(`<rect x="0" y="${corner}" width="7" height="1"`));
    });

    test('the same value always draws the same placeholder', () => {
        const first = placeholderSymbol({ kind: 'barcode', value: 'TK-000184' }, 'motivo');
        const second = placeholderSymbol({ kind: 'barcode', value: 'TK-000184' }, 'motivo');
        const other = placeholderSymbol({ kind: 'barcode', value: 'TK-000185' }, 'motivo');

        assert.equal(first.svg, second.svg);
        assert.notEqual(first.svg, other.svg);
    });

    // The placeholder replaces a symbol that could not be encoded, so it has to
    // take the same millimetres on the paper as the real one.
    const widths = [
        ['barcode', 'CODE128', 'TK-000184'],
        ['barcode', 'CODE128', 'ABC'],
        ['barcode', 'CODE128', '1234567890'],
        ['barcode', 'CODE39', 'ABC123'],
        ['barcode', 'EAN13', '7501055300129'],
        ['barcode', 'UPC-A', '012345678905'],
        ['qr', 'CODE128', 'https://ezyventas.com/ticket/TK-000184'],
    ];

    widths.forEach(([kind, barcodeType, value]) => {
        test(`the ${barcodeType} placeholder is as wide as the real code of ${value}`, async () => {
            const { symbol } = await writeBarcode(value, writerOptionsFor({ kind, barcodeType }));
            const drawn = placeholderSymbol({ kind, value, barcodeType }, 'motivo');

            assert.equal(placeholderModules({ kind, value, barcodeType }), symbol.width);
            // The drawn symbol is measured with the modules it was painted with.
            assert.equal(drawn.modules, symbol.width);
        });
    });
});

describe('symbols scan', () => {
    // The codes drawn on the paper have to be readable codes: this is the same
    // encoder and decoder pair the POS uses to read products at the counter.
    const cases = [
        ['barcode', 'CODE128', 'TK-000184', 'Code128'],
        ['barcode', 'CODE39', 'ABC123', 'Code39'],
        ['barcode', 'EAN13', '7501055300129', 'EAN13'],
        ['qr', 'CODE128', 'https://ezyventas.com/ticket/TK-000184', 'QRCode'],
    ];

    cases.forEach(([kind, barcodeType, value, readerFormat]) => {
        test(`the ${readerFormat} of ${value} reads back with the same options`, async () => {
            const { error, symbol } = await writeBarcode(value, writerOptionsFor({ kind, barcodeType }));

            assert.equal(error, '');

            const results = await readBarcodes(toRgba(symbol), { formats: [readerFormat], tryHarder: true });

            assert.equal(results[0]?.text, value);
        });
    });
});
