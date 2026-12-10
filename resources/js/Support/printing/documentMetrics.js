/**
 * Measurements of the paper a quote or a service receipt is printed on, shared
 * by the template editor and its tests.
 *
 * A document template is an HTML page, not a thermal roll: `Quote/Print.vue`
 * renders it on a real sheet (`w-[21.59cm]`, `min-h-[27.94cm]`) with the margins
 * stored in the template, and the browser prints it at 100 %. That is why the
 * preview is measured in millimetres and scaled with a plain CSS transform:
 * what fits here fits on the sheet, and what is wider than the margins is cut
 * by the printer.
 */

/** Millimetres of each supported sheet, at portrait orientation. */
export const PAGE_SIZES = {
    letter: { value: 'letter', label: 'Carta', widthMm: 215.9, heightMm: 279.4 },
    a4: { value: 'a4', label: 'A4', widthMm: 210, heightMm: 297 },
};

/** Options of the page size picker. */
export const PAGE_SIZE_OPTIONS = Object.values(PAGE_SIZES).map(({ value, label }) => ({ value, label }));

/** Options of the orientation picker. */
export const ORIENTATION_OPTIONS = [
    { value: 'portrait', label: 'Vertical' },
    { value: 'landscape', label: 'Horizontal' },
];

/** Margins the editor offers; a template may keep any other value it stored. */
export const MARGIN_PRESETS = [
    { value: '1cm', label: '1 cm' },
    { value: '1.5cm', label: '1.5 cm' },
    { value: '2cm', label: '2 cm' },
    { value: '2.5cm', label: '2.5 cm' },
];

/** Font families the document can be printed with (`fontFamily` of the config). */
export const DOCUMENT_FONT_OPTIONS = [
    { value: 'sans-serif', label: 'Sans serif' },
    { value: 'serif', label: 'Serif' },
    { value: 'monospace', label: 'Monoespaciada' },
];

/** CSS pixels of one millimetre at 100 % (96 px per inch). */
export const PX_PER_MM = 96 / 25.4;

/** Length units a margin may be written in, in CSS pixels. */
const LENGTH_UNITS = {
    px: 1,
    mm: PX_PER_MM,
    cm: PX_PER_MM * 10,
    in: 96,
    pt: 96 / 72,
};

/**
 * CSS pixels of a length written as CSS does (`1.5cm`, `20px`, `10mm`, `1in`,
 * `12pt`) or as a plain number of pixels. An unreadable value returns the
 * fallback, so a hand-typed margin never breaks the preview.
 */
export function parseLengthToPx(value, fallbackPx = 0) {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : fallbackPx;
    }

    const match = String(value ?? '')
        .trim()
        .match(/^(-?\d+(?:\.\d+)?)\s*(px|mm|cm|in|pt)?$/i);

    if (!match) {
        return fallbackPx;
    }

    const amount = Number(match[1]);
    const unit = (match[2] ?? 'px').toLowerCase();

    return Number.isFinite(amount) ? amount * LENGTH_UNITS[unit] : fallbackPx;
}

/** Millimetres of a length written the way the margins are stored. */
export function lengthToMm(value, fallbackMm = 0) {
    return parseLengthToPx(value, fallbackMm * PX_PER_MM) / PX_PER_MM;
}

/**
 * Profile of the sheet: its millimetres and its pixels at 100 %, already
 * rotated when the template prints horizontally.
 */
export function pageProfile(config = {}) {
    const size = PAGE_SIZES[config.pageSize] ?? PAGE_SIZES.letter;
    const landscape = config.orientation === 'landscape';

    const widthMm = landscape ? size.heightMm : size.widthMm;
    const heightMm = landscape ? size.widthMm : size.heightMm;

    return {
        pageSize: size.value,
        label: size.label,
        orientation: landscape ? 'landscape' : 'portrait',
        landscape,
        widthMm,
        heightMm,
        widthPx: widthMm * PX_PER_MM,
        heightPx: heightMm * PX_PER_MM,
    };
}

/**
 * Printable area of the sheet: the page minus its margins, in millimetres.
 * It is a single margin for the four sides, as the template stores it.
 */
export function printableArea(profile, margins) {
    const marginMm = lengthToMm(margins, 15);
    const marginPx = parseLengthToPx(margins, 15 * PX_PER_MM);

    return {
        marginMm,
        marginPx,
        widthMm: Math.max(profile.widthMm - marginMm * 2, 0),
        heightMm: Math.max(profile.heightMm - marginMm * 2, 0),
        widthPx: Math.max(profile.widthPx - marginPx * 2, 0),
        heightPx: Math.max(profile.heightPx - marginPx * 2, 0),
    };
}

/** Zoom the preview opens with: the sheet fills the panel without overflowing. */
export function fitDocumentScale(profile, containerPx = 640) {
    const scale = containerPx / profile.widthPx;

    return Number(Math.min(Math.max(scale, MIN_DOCUMENT_SCALE), 1).toFixed(2));
}

/** Zoom limits and the step of the + / - buttons of the document preview. */
export const MIN_DOCUMENT_SCALE = 0.35;
export const MAX_DOCUMENT_SCALE = 1.4;
export const DOCUMENT_ZOOM_STEP = 0.05;

/**
 * Grid a floating block snaps to while it is dragged over the sheet. One CSS
 * pixel keeps the movement continuous; the arrow keys move by this same step.
 */
export const DOCUMENT_DRAG_SNAP_PX = 1;

/**
 * Rounds a dragged position to the grid and keeps it inside the printable area,
 * so a logo never leaves the paper by accident. An unreadable value lands on the
 * origin instead of breaking the preview.
 */
export function snapDocumentPx(value, max = Infinity) {
    const amount = Number(value);
    const limit = Number.isFinite(max) ? Math.max(max, 0) : Infinity;
    const position = Number.isFinite(amount) ? amount : 0;
    const snapped = Math.round(position / DOCUMENT_DRAG_SNAP_PX) * DOCUMENT_DRAG_SNAP_PX;

    return Math.min(Math.max(snapped, 0), limit);
}
