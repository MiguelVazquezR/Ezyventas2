/**
 * Barcodes and QR codes for the template preview.
 *
 * They are drawn by `zxing-wasm`, the encoder of the library the POS already
 * ships to *read* codes, so the preview shows the real symbol —not a drawing—
 * and the size shown on screen is the size the printer will produce:
 *
 *  - a linear symbol exposes its width in modules; each module is
 *    `BARCODE_MODULE_DOTS` dots wide (see paperMetrics);
 *  - a QR code exposes its side in modules, and each module is as many dots as
 *    the `size` of the element says.
 *
 * The wasm build is downloaded on demand the first time a template has a code,
 * exactly like the scanner does. When it cannot be loaded, or when the encoder
 * rejects the value (an EAN13 with a wrong check digit, for instance), the
 * preview still shows a placeholder with the structure and the millimetres of
 * the real code —see `placeholderSymbol`— instead of an empty box, and the
 * editor tells the merchant what is wrong with the value.
 */

/** Editor barcode types mapped to the writer formats. */
export const BARCODE_FORMATS = {
    CODE128: 'Code128',
    CODE39: 'Code39',
    EAN13: 'EAN13',
    'UPC-A': 'UPCA',
};

/** Barcode types offered by the editor. */
export const BARCODE_TYPE_OPTIONS = Object.keys(BARCODE_FORMATS);

/**
 * Barcode names of TSPL (`BARCODE x,y,"128",...`, what a label printer
 * receives) mapped to the writer formats, so a label template and a ticket
 * template draw their codes with the same encoder.
 */
export const TSPL_BARCODE_FORMATS = {
    128: 'CODE128',
    39: 'CODE39',
    EAN13: 'EAN13',
    UPCA: 'UPC-A',
};

/** Writer format of a TSPL barcode type; an unknown type is read as Code 128. */
export function barcodeFormatFor(tsplType) {
    return TSPL_BARCODE_FORMATS[tsplType] ?? 'CODE128';
}

/**
 * What to tell the merchant when the encoder rejects a value. The message of the
 * library is in English and full of internals, so the editor shows this instead.
 */
const INVALID_VALUE_MESSAGE = {
    EAN13: 'EAN13 necesita 12 o 13 dígitos con un dígito verificador válido.',
    'UPC-A': 'UPC-A necesita 11 o 12 dígitos con un dígito verificador válido.',
};

/** Height of a linear symbol in modules, the same the encoder returns. */
const SYMBOL_HEIGHT = 50;

/** The merchant must know the code on the paper is an example, not his value. */
const PLACEHOLDER_NOTE = 'La vista previa muestra un código de ejemplo.';

const resultCache = new Map();

let writerPromise = null;

/**
 * Loads the writer once. In the browser the wasm file is bundled by Vite; in
 * Node (tests) the caller prepares the module itself, so no override is set
 * here.
 */
function loadWriter() {
    if (!writerPromise) {
        writerPromise = (async () => {
            const writer = await import('zxing-wasm/writer');

            if (typeof window !== 'undefined') {
                const { default: wasmPath } = await import('zxing-wasm/writer/zxing_writer.wasm?url');

                // The library loads its wasm from a CDN when nothing tells it
                // otherwise, and this app does not depend on third parties for a
                // preview: the bundled copy is fetched and handed over as bytes.
                //
                // `?url` answers with a path of the server that owns the file, so
                // it is resolved against this module and never against the
                // document: when Vite listens on another port than Laravel, the
                // document would point the request at the PHP server, which does
                // not serve `node_modules`.
                const wasmUrl = new URL(wasmPath, import.meta.url).href;
                const response = await fetch(wasmUrl);

                if (!response.ok) {
                    throw new Error(`No se pudo descargar el codificador (${response.status}).`);
                }

                writer.prepareZXingModule?.({
                    overrides: { wasmBinary: await response.arrayBuffer() },
                });
            }

            return writer;
        })();
    }

    return writerPromise;
}

/**
 * Options sent to the writer for a symbol. They are shared with the tests, so
 * the codes that are verified to scan are the codes the preview draws.
 */
export function writerOptionsFor({ kind, barcodeType = 'CODE128' }) {
    return {
        format: kind === 'qr' ? 'QRCode' : BARCODE_FORMATS[barcodeType],
        options: kind === 'qr' ? 'ecLevel=L' : '',
        // One module per pixel: the wrapper scales it to millimetres.
        scale: 1,
        addHRT: false,
        // The paper is white around the symbol, so the quiet zone is not part of
        // the printed size.
        addQuietZones: false,
    };
}

/**
 * Turns the generated SVG into an inline one: the wrapper owns the final size
 * (millimetres on the paper), so the drawing is stretched to it instead of
 * keeping the pixel size used to encode the symbol.
 */
export function normalizeSymbolSvg(svg, width, height) {
    return String(svg ?? '')
        .replace(/<\?xml[^>]*\?>/i, '')
        .replace(/<!DOCTYPE[^>]*>/i, '')
        .replace(
            /<svg\b[^>]*>/i,
            `<svg width="100%" height="100%" viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">`,
        )
        .trim();
}

// --- Placeholder symbol ------------------------------------------------------
//
// A template always shows a code, even when the encoder cannot build the real
// one: an empty box with red text says nothing about the ticket, while a
// placeholder of the right width shows where the symbol lands on the paper and
// how much of the roll it takes. The drawings below are drawings: they are
// built from the value with a seeded sequence, so the same value always draws
// the same symbol, but they carry a made up sequence and do not scan.

/** Left half of the EAN/UPC digits: the seven modules the guards expect. */
const EAN_L_CODES = [
    '0001101', '0011001', '0010011', '0111101', '0100011',
    '0110001', '0101111', '0111011', '0110111', '0001011',
];

/** First eleven modules of a Code 128 symbol: six elements, start of the code. */
const CODE128_START = [2, 1, 2, 2, 2, 2];

/** Last thirteen modules of a Code 128 symbol; it closes the code. */
const CODE128_STOP = [2, 3, 3, 1, 1, 1, 2];

/**
 * Bytes each QR version holds at the error correction level the writer uses
 * (`ecLevel=L`). The size of the matrix is derived from it, so the placeholder
 * keeps the millimetres the real code would take.
 */
const QR_BYTE_CAPACITY = [
    17, 32, 53, 78, 106, 134, 154, 192, 230, 271,
    321, 367, 425, 458, 520, 586, 644, 718, 792, 858,
];

/** 32-bit FNV-1a: the seed that makes a placeholder repeatable. */
function seedFrom(value) {
    let hash = 0x811c9dc5;

    for (const character of String(value ?? '')) {
        hash ^= character.codePointAt(0);
        hash = Math.imul(hash, 0x01000193) >>> 0;
    }

    return hash >>> 0;
}

/** Deterministic pseudo random sequence (linear congruential) of a seed. */
function createRandom(seed) {
    let state = seed >>> 0 || 1;

    return () => {
        state = (Math.imul(state, 1664525) + 1013904223) >>> 0;

        return state / 0x100000000;
    };
}

/** Number of characters of a value, counting a surrogate pair as one. */
function characterCount(value) {
    return Math.max(1, [...String(value ?? '')].length);
}

/** Bytes of a value in UTF-8, the unit the QR capacity is measured in. */
function byteCount(value) {
    const text = String(value ?? '');

    return typeof TextEncoder === 'function' ? new TextEncoder().encode(text).length : text.length;
}

/** Matrix side of the QR that holds the value: version 1 is 21, version 2 is 25. */
function qrSizeFor(value) {
    const bytes = byteCount(value);
    const index = QR_BYTE_CAPACITY.findIndex((capacity) => bytes <= capacity);
    const version = index === -1 ? QR_BYTE_CAPACITY.length : index + 1;

    return 17 + 4 * version;
}

/** How many digits the value has from `start` on. */
function digitRunLength(characters, start) {
    let length = 0;

    while (start + length < characters.length && /[0-9]/.test(characters[start + length])) {
        length += 1;
    }

    return length;
}

/**
 * Symbols a Code 128 spends on the value. The encoder starts in the text set
 * and jumps to the numeric one for runs of six digits, where every symbol holds
 * two digits, so a folio with numbers is not as wide as its character count.
 */
function code128Symbols(value) {
    const characters = [...String(value ?? '')];
    let symbols = 0;
    let index = 0;
    // A value that opens with four digits or more already starts in numbers.
    let numeric = digitRunLength(characters, 0) >= 4;

    while (index < characters.length) {
        const run = digitRunLength(characters, index);

        if (numeric) {
            if (run >= 2) {
                symbols += Math.floor(run / 2);
                index += Math.floor(run / 2) * 2;

                continue;
            }

            numeric = false;
            symbols += 1;

            continue;
        }

        if (run >= 6) {
            numeric = true;
            symbols += 1;

            continue;
        }

        symbols += 1;
        index += 1;
    }

    return Math.max(1, symbols);
}

/**
 * Width in modules of the code the encoder would have built. It only depends on
 * the symbology and on the value, so the placeholder is always as wide as the
 * real symbol.
 */
export function placeholderModules({ kind, value, barcodeType = 'CODE128' }) {
    if (kind === 'qr') {
        return qrSizeFor(value);
    }

    if (barcodeType === 'EAN13' || barcodeType === 'UPC-A') {
        return 95;
    }

    if (barcodeType === 'CODE39') {
        // Nine elements per character —three of them double— plus the gap.
        return 13 * (characterCount(value) + 2) - 1;
    }

    // Start, the symbols of the value —the check included— and the stop.
    return 11 * (code128Symbols(value) + 2) + 13;
}

/** Alternating dark and light runs from the widths of one symbol character. */
function alternate(widths) {
    return widths.map((width, index) => ({ dark: index % 2 === 0, width }));
}

/** Runs of a bit string that starts with a dark module, as every EAN does. */
function runsFromBits(bits) {
    const runs = [];
    let dark = true;
    let width = 0;

    for (const bit of bits) {
        if ((bit === '1') === dark) {
            width += 1;

            continue;
        }

        runs.push({ dark, width });
        dark = bit === '1';
        width = 1;
    }

    runs.push({ dark, width });

    return runs;
}

/**
 * Six elements of a Code 128 character. Each one spreads eleven modules and no
 * element is wider than four, which is what makes the bars look like a real 128.
 */
function code128Character(random) {
    const widths = [1, 1, 1, 1, 1, 1];

    for (let extra = 11 - widths.length; extra > 0; extra--) {
        const open = widths.reduce((indexes, width, index) => (width < 4 ? [...indexes, index] : indexes), []);

        widths[open[Math.floor(random() * open.length)]] += 1;
    }

    return widths;
}

/** A Code 128: start, one block per symbol and the stop pattern. */
function code128Runs(random, symbols) {
    const runs = alternate(CODE128_START);

    // The symbols of the value plus the check character the encoder appends.
    for (let index = 0; index <= symbols; index++) {
        runs.push(...alternate(code128Character(random)));
    }

    runs.push(...alternate(CODE128_STOP));

    return runs;
}

/** A Code 39: nine elements per character, three of them double, and a gap. */
function code39Runs(random, characters) {
    const runs = [];
    const total = characters + 2;

    for (let character = 0; character < total; character++) {
        const elements = [0, 1, 2, 3, 4, 5, 6, 7, 8];

        // Fisher-Yates with the seeded sequence: the wide elements move from one
        // character to the next, so the bars never repeat.
        for (let cursor = elements.length - 1; cursor > 0; cursor--) {
            const swap = Math.floor(random() * (cursor + 1));
            [elements[cursor], elements[swap]] = [elements[swap], elements[cursor]];
        }

        const wide = new Set(elements.slice(0, 3));

        runs.push(...alternate(elements.map((element) => (wide.has(element) ? 2 : 1))));

        if (character < total - 1) {
            runs.push({ dark: false, width: 1 });
        }
    }

    return runs;
}

/** An EAN13/UPC-A: side guards, centre guard and six digits on each side. */
function eanRuns(random) {
    const digits = Array.from({ length: 12 }, () => Math.floor(random() * EAN_L_CODES.length));

    const left = digits
        .slice(0, 6)
        .map((digit) => EAN_L_CODES[digit])
        .join('');

    // The right half is the mirror of the left one, as the standard describes.
    const right = digits
        .slice(6)
        .map((digit) => [...EAN_L_CODES[digit]].map((bit) => (bit === '1' ? '0' : '1')).join(''))
        .join('');

    return runsFromBits(`101${left}01010${right}101`);
}

/** Runs of the placeholder linear code, with the structure of its symbology. */
function placeholderRuns({ value, barcodeType }) {
    const random = createRandom(seedFrom(value));

    if (barcodeType === 'EAN13' || barcodeType === 'UPC-A') {
        return eanRuns(random);
    }

    if (barcodeType === 'CODE39') {
        return code39Runs(random, characterCount(value));
    }

    return code128Runs(random, code128Symbols(value));
}

/** One `<rect>` per dark run: the whole symbol in a single inline SVG. */
function darkRectsToSvg(rects, width, height) {
    const body = rects
        .map(({ x, y, w, h }) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="#000"/>`)
        .join('');

    return `<svg width="100%" height="100%" viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">${body}</svg>`;
}

/** Placeholder of a linear code, measured in the modules it was drawn with. */
function placeholderBarcode({ value, barcodeType }) {
    const rects = [];
    let x = 0;

    placeholderRuns({ value, barcodeType }).forEach((run) => {
        if (run.dark) {
            rects.push({ x, y: 0, w: run.width, h: SYMBOL_HEIGHT });
        }

        x += run.width;
    });

    return { svg: darkRectsToSvg(rects, x, SYMBOL_HEIGHT), modules: x };
}

/**
 * Modules of a QR matrix: the three locator squares with their separators, the
 * timing rows, the alignment square of the bigger versions and the dark module
 * every code carries, over a deterministic data area.
 */
function qrMatrix(value) {
    const size = qrSizeFor(value);
    const random = createRandom(seedFrom(value));
    const modules = Array.from({ length: size }, () => new Array(size).fill(false));
    const reserved = Array.from({ length: size }, () => new Array(size).fill(false));

    const place = (row, column, dark) => {
        if (row < 0 || column < 0 || row >= size || column >= size) {
            return;
        }

        modules[row][column] = dark;
        reserved[row][column] = true;
    };

    // A locator is a seven by seven square with a one module white separator.
    const locator = (top, left) => {
        for (let row = -1; row <= 7; row++) {
            for (let column = -1; column <= 7; column++) {
                const inside = row >= 0 && row <= 6 && column >= 0 && column <= 6;
                const border = row === 0 || row === 6 || column === 0 || column === 6;
                const core = row >= 2 && row <= 4 && column >= 2 && column <= 4;

                place(top + row, left + column, inside && (border || core));
            }
        }
    };

    locator(0, 0);
    locator(0, size - 7);
    locator(size - 7, 0);

    // Timing patterns of row and column six: one dark module out of two.
    for (let index = 8; index < size - 8; index++) {
        place(6, index, index % 2 === 0);
        place(index, 6, index % 2 === 0);
    }

    // Versions above the first one carry an alignment square near the corner.
    if (size > 21) {
        const center = size - 7;

        for (let row = -2; row <= 2; row++) {
            for (let column = -2; column <= 2; column++) {
                place(center + row, center + column, Math.max(Math.abs(row), Math.abs(column)) !== 1);
            }
        }
    }

    // The module that is always dark, next to the format information.
    place(size - 8, 8, true);

    for (let row = 0; row < size; row++) {
        for (let column = 0; column < size; column++) {
            if (!reserved[row][column]) {
                place(row, column, random() < 0.5);
            }
        }
    }

    return { size, modules };
}

/** Placeholder of a QR: the matrix below, one `<rect>` per dark run of a row. */
function placeholderQr(value) {
    const { size, modules } = qrMatrix(value);
    const rects = [];

    modules.forEach((row, y) => {
        let start = -1;

        row.forEach((dark, x) => {
            if (dark && start === -1) {
                start = x;
            }

            if (!dark && start !== -1) {
                rects.push({ x: start, y, w: x - start, h: 1 });
                start = -1;
            }
        });

        if (start !== -1) {
            rects.push({ x: start, y, w: row.length - start, h: 1 });
        }
    });

    return { svg: darkRectsToSvg(rects, size, size), modules: size };
}

/**
 * The symbol drawn while the encoder is not available or cannot encode the
 * value. `error` is always set, so the editor can tell the merchant why the code
 * on the paper is only an example.
 *
 * @param {{kind: 'barcode'|'qr', value: string, barcodeType?: string}} request
 * @param {string} error
 * @returns {{svg: string, modules: number, error: string, isPlaceholder: true}}
 */
export function placeholderSymbol({ kind, value, barcodeType = 'CODE128' }, error) {
    const drawn = kind === 'qr' ? placeholderQr(value) : placeholderBarcode({ value, barcodeType });

    return { svg: drawn.svg, modules: drawn.modules, error, isPlaceholder: true };
}

/**
 * Encodes a symbol once per value and keeps it, because the same code is drawn
 * by the paper and measured by the properties panel.
 *
 * A symbol always comes back when there is a value to encode: if the encoder is
 * missing or rejects it, `svg` is the placeholder and `isPlaceholder` says so.
 *
 * @param {{kind: 'barcode'|'qr', value: string, barcodeType?: string}} request
 * @returns {Promise<{svg: string|null, modules: number, error: string|null, isPlaceholder: boolean}>}
 */
export async function renderSymbol({ kind, value, barcodeType = 'CODE128' }) {
    const data = String(value ?? '').trim();

    if (data === '') {
        return {
            svg: null,
            modules: 0,
            error: 'Escribe el valor que quieres codificar.',
            isPlaceholder: false,
        };
    }

    const format = kind === 'qr' ? 'QRCode' : BARCODE_FORMATS[barcodeType];

    if (!format) {
        return {
            svg: null,
            modules: 0,
            error: `El tipo de código ${barcodeType} no está disponible.`,
            isPlaceholder: false,
        };
    }

    const cacheKey = `${format}:${data}`;

    if (resultCache.has(cacheKey)) {
        return resultCache.get(cacheKey);
    }

    const promise = (async () => {
        try {
            const writer = await loadWriter();
            const result = await writer.writeBarcode(data, writerOptionsFor({ kind, barcodeType }));

            if (result.error) {
                // The encoder is there but the value has no valid symbol: the pair
                // value/format will answer the same every time, so it is cached.
                return placeholderSymbol(
                    { kind, value: data, barcodeType },
                    INVALID_VALUE_MESSAGE[barcodeType] ??
                        (kind === 'qr'
                            ? 'Ese valor no se puede codificar en un QR.'
                            : 'Ese valor no se puede codificar en ese tipo de código.'),
                );
            }

            return {
                svg: normalizeSymbolSvg(result.svg, result.symbol.width, result.symbol.height),
                modules: result.symbol.width,
                error: null,
                isPlaceholder: false,
            };
        } catch {
            // The wasm could not be loaded: the next render tries again, so a
            // network hiccup does not leave the editor on placeholders forever.
            writerPromise = null;
            resultCache.delete(cacheKey);

            return placeholderSymbol(
                { kind, value: data, barcodeType },
                `${PLACEHOLDER_NOTE} No se pudo cargar el codificador de códigos.`,
            );
        }
    })();

    resultCache.set(cacheKey, promise);

    return promise;
}

