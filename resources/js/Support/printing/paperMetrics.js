/**
 * Physical measurements of a thermal ticket, shared by the editor preview and
 * its tests.
 *
 * Every number here mirrors what `app/Services/PrintEncoderService.php` sends to
 * the printer, so the preview on screen can be trusted:
 *
 *  - thermal printers run at 203 dpi, i.e. 8 dots per millimetre;
 *  - font A is a 12 x 24 dot cell, so a character is 1.5 mm wide;
 *  - a 72 mm printable area therefore holds exactly 48 characters (80 mm paper)
 *    and a 48 mm area holds 32 (58 mm paper) — the same 48/32 the encoder uses
 *    to wrap text, draw separators and lay out the sales table;
 *  - the factory line spacing is 1/6 inch ≈ 4.23 mm.
 */

/** Printed dots per millimetre (203 dpi). */
export const DOTS_PER_MM = 8;

/** Advance of one font A character: 12 dots. */
export const CHAR_WIDTH_MM = 1.5;

/** Factory line spacing: 1/6 inch, the value the printer uses by default. */
export const LINE_HEIGHT_MM = 4.23;

/**
 * The font size that makes a monospace font advance exactly one printer
 * character (1.5 mm): generic monospace fonts advance 0.6 em per glyph.
 */
export const CHAR_FONT_SIZE_MM = CHAR_WIDTH_MM / 0.6;

/** Paper profiles: physical width, printable area and characters per line. */
export const PAPER_PROFILES = {
    '80mm': {
        value: '80mm',
        label: '80 mm',
        paperMm: 80,
        printableMm: 72,
        sidePaddingMm: 4,
        chars: 48,
        dots: 576,
    },
    '58mm': {
        value: '58mm',
        label: '58 mm',
        paperMm: 58,
        printableMm: 48,
        sidePaddingMm: 5,
        chars: 32,
        dots: 384,
    },
};

/** Options for the paper width picker, with the characters each one prints. */
export const PAPER_WIDTH_OPTIONS = Object.values(PAPER_PROFILES).map((profile) => ({
    value: profile.value,
    label: profile.label,
    description: `${profile.chars} caracteres por línea`,
}));

/**
 * Zoom the preview opens with. The paper column is the widest one of the editor,
 * so an 80 mm roll already reads at 160 % and a 58 mm roll at 200 %.
 */
export const DEFAULT_PREVIEW_SCALE = {
    '80mm': 1.6,
    '58mm': 2,
};

/** Zoom limits and the step of the + / - buttons of the preview. */
export const MIN_PREVIEW_SCALE = 0.8;
export const MAX_PREVIEW_SCALE = 2.6;
export const ZOOM_STEP = 0.2;

/**
 * Profile of a paper width; an unknown value falls back to 80 mm like the
 * backend does.
 */
export function paperProfile(paperWidth) {
    return PAPER_PROFILES[paperWidth] ?? PAPER_PROFILES['80mm'];
}

/** Millimetres of a length given in printer dots. */
export function dotsToMm(dots) {
    return (Number(dots) || 0) / DOTS_PER_MM;
}

/** Millimetres of a length given in printer dots, rounded for display. */
export function formatMm(mm) {
    return `${(Number(mm) || 0).toFixed(1)} mm`;
}

/**
 * Width of one barcode module: the encoder sends `GS w 2`, i.e. 2 dots, so a
 * symbol that needs 112 modules prints 28 mm wide.
 */
export const BARCODE_MODULE_DOTS = 2;

/** Default size of a QR module in dots (the `size` of the element). */
export const DEFAULT_QR_MODULE_DOTS = 5;

/** The dashed line the encoder repeats once per line: `str_repeat('-', $widthChars)`. */
export function separatorLine(chars) {
    return '-'.repeat(Math.max(1, Math.trunc(chars)));
}

/**
 * Column widths of the sales table, in characters.
 *
 * The encoder pads the quantity to 5 characters, prints `Total` right aligned
 * in 10 and gives the remaining room to the concept, so the description is cut
 * —never wrapped— to that width.
 */
export function salesTableColumns(chars) {
    return {
        quantity: 5,
        name: Math.max(chars - 15, 6),
        total: 10,
    };
}

/** Cuts a text to the number of characters a printer column accepts. */
export function truncateToWidth(text, width) {
    const value = String(text ?? '');
    const limit = Math.trunc(width);

    if (!Number.isFinite(limit) || limit <= 0) {
        return '';
    }

    return value.length > limit ? value.slice(0, limit) : value;
}

/**
 * Splits a text into the lines the printer would produce: ESC/POS text mode
 * breaks at the character limit, not at word boundaries.
 */
export function wrapToWidth(text, width) {
    const limit = Math.max(1, Math.trunc(width));
    const lines = [];

    String(text ?? '')
        .split('\n')
        .forEach((paragraph) => {
            if (paragraph === '') {
                lines.push('');

                return;
            }

            for (let index = 0; index < paragraph.length; index += limit) {
                lines.push(paragraph.slice(index, index + limit));
            }
        });

    return lines;
}

/**
 * `wrapToWidth` for a text whose characters carry a flag.
 *
 * The lines are exactly the ones the paper gets —the same cut at the character
 * limit, the same empty lines— but each one comes back as runs, so the preview
 * can paint the sample data run by run without moving a single character.
 *
 * @param {Array<{text: string, sample: boolean}>} runs
 * @returns {Array<Array<{text: string, sample: boolean}>>} one array of runs per line
 */
export function wrapRunsToWidth(runs, width) {
    const limit = Math.max(1, Math.trunc(width));
    const paragraphs = [[]];

    (runs ?? []).forEach((run) => {
        const sample = Boolean(run?.sample);

        String(run?.text ?? '').split('').forEach((character) => {
            if (character === '\n') {
                paragraphs.push([]);

                return;
            }

            paragraphs[paragraphs.length - 1].push({ character, sample });
        });
    });

    const lines = [];

    paragraphs.forEach((paragraph) => {
        if (paragraph.length === 0) {
            lines.push([]);

            return;
        }

        for (let index = 0; index < paragraph.length; index += limit) {
            lines.push(collapseRuns(paragraph.slice(index, index + limit)));
        }
    });

    return lines;
}

/** One run per streak of characters that share the same flag. */
function collapseRuns(characters) {
    return characters.reduce((runs, entry) => {
        const last = runs[runs.length - 1];

        if (last && last.sample === entry.sample) {
            last.text += entry.character;
        } else {
            runs.push({ text: entry.character, sample: entry.sample });
        }

        return runs;
    }, []);
}
