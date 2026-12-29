/**
 * Physical measurements of a thermal label, shared by the label editor and its
 * tests.
 *
 * Every number here mirrors what `app/Services/PrintEncoderService::encodeTspl()`
 * sends to the printer, so the preview on screen can be trusted:
 *
 *  - the label is declared in millimetres (`SIZE w mm,h mm`) and the printer
 *    works at the resolution chosen in the template (`dpi`), so one millimetre
 *    is `dpi / 25.4` dots — 8 dots at 203 dpi;
 *  - text uses the internal TSPL fonts (`TEXT x,y,"font",rotation,xScale,yScale`)
 *    and each font is a fixed cell of dots, so the width of a text is known
 *    before printing and a line that does not fit is cut by the edge;
 *  - a barcode module is 2 dots wide (`BARCODE ...,2,2`);
 *  - a QR module is `magnification` dots wide (`QRCODE ...,magnification,...`).
 */

/** Resolutions offered by the editor; 203 dpi is the usual desktop label. */
export const LABEL_DPI_OPTIONS = [203, 300, 600];

/** Resolution a template printed before the field existed uses. */
export const DEFAULT_LABEL_DPI = 203;

/** Printed dots per millimetre at a given resolution. */
export function labelDotsPerMm(dpi) {
    return (Number(dpi) || DEFAULT_LABEL_DPI) / 25.4;
}

/** Millimetres of a length given in printer dots. */
export function dotsToLabelMm(dots, dpi) {
    return (Number(dots) || 0) / labelDotsPerMm(dpi);
}

/** Printer dots of a length given in millimetres. */
export function labelMmToDots(mm, dpi) {
    return (Number(mm) || 0) * labelDotsPerMm(dpi);
}

/** Millimetres rounded for display. */
export function formatLabelMm(mm) {
    return `${(Number(mm) || 0).toFixed(1)} mm`;
}

/**
 * The internal TSPL fonts, with the cell each one occupies in printer dots.
 * The text of a label is a single line of these cells: the printer never wraps
 * it, so a text wider than the label is cut at the edge of the paper.
 */
export const TSPL_FONTS = {
    1: { width: 8, height: 12 },
    2: { width: 12, height: 20 },
    3: { width: 16, height: 24 },
    4: { width: 24, height: 32 },
    5: { width: 32, height: 48 },
    6: { width: 14, height: 19 },
    7: { width: 21, height: 27 },
    8: { width: 14, height: 25 },
};

/** Options of the font picker, with the cell of each font in dots. */
export const LABEL_FONT_OPTIONS = Object.entries(TSPL_FONTS).map(([value, cell]) => ({
    value: Number(value),
    label: `Fuente ${value} · ${cell.width} × ${cell.height} puntos`,
}));

/** Cell of a font; an unknown index falls back to 3 like the encoder does. */
export function tsplFont(fontSize) {
    return TSPL_FONTS[fontSize] ?? TSPL_FONTS[3];
}

/**
 * Character advance of the monospace font used by the preview: generic
 * monospace glyphs are 0.6 em wide, the same factor `paperMetrics` relies on.
 */
export const MONOSPACE_ADVANCE_EM = 0.6;

/** Width in millimetres of a text element, as the printer will lay it out. */
export function labelTextWidthMm(value, { fontSize, xScale } = {}, dpi) {
    const cell = tsplFont(fontSize);
    const dotsPerMm = labelDotsPerMm(dpi);
    const characters = [...String(value ?? '')].length;
    const scale = Number(xScale) || 1;

    return (characters * cell.width * scale) / dotsPerMm;
}

/** Height in millimetres of a text element, including the Y multiplier. */
export function labelTextHeightMm({ fontSize, yScale } = {}, dpi) {
    const cell = tsplFont(fontSize);
    const scale = Number(yScale) || 1;

    return (cell.height * scale) / labelDotsPerMm(dpi);
}

/** How many characters of a text element fit in the label. */
export function labelCharsThatFit(widthMm, { fontSize, xScale } = {}, dpi) {
    const cell = tsplFont(fontSize);
    const characterMm = (cell.width * (Number(xScale) || 1)) / labelDotsPerMm(dpi);

    return Math.max(1, Math.floor((Number(widthMm) || 0) / characterMm));
}

/**
 * Narrowest and widest share of the label an image may fill. The encoder
 * clamps the percentage to the same range, so the preview never lies.
 */
export const MIN_IMAGE_WIDTH_PERCENT = 10;
export const MAX_IMAGE_WIDTH_PERCENT = 100;

/**
 * Share of the label width an image fills, clamped to what the encoder
 * accepts. A template saved before the size existed prints at full width.
 */
export function labelImageWidthPercent(widthPercent) {
    const percent = Number(widthPercent);

    if (!Number.isFinite(percent) || percent <= 0) {
        return MAX_IMAGE_WIDTH_PERCENT;
    }

    return Math.min(MAX_IMAGE_WIDTH_PERCENT, Math.max(MIN_IMAGE_WIDTH_PERCENT, percent));
}

/** Width in millimetres of an image inside a label. */
export function labelImageWidthMm(widthMm, widthPercent) {
    return (Number(widthMm) || 0) * (labelImageWidthPercent(widthPercent) / 100);
}

/** Width of one barcode module: the encoder sends `BARCODE ...,2,2`. */
export const LABEL_BARCODE_MODULE_DOTS = 2;

/** Default size of a QR module in dots (the `magnification` of the element). */
export const DEFAULT_QR_MAGNIFICATION = 4;

/** Sizes the editor offers as a starting point, in millimetres. */
export const LABEL_SIZE_PRESETS = [
    { label: '40 × 30 mm', width: 40, height: 30 },
    { label: '50 × 25 mm', width: 50, height: 25 },
    { label: '60 × 40 mm', width: 60, height: 40 },
    { label: '100 × 50 mm', width: 100, height: 50 },
];

/**
 * Profile of a label: its millimetres, the dots they hold and the resolution
 * everything is measured with.
 */
export function labelProfile(config = {}) {
    const dpi = Number(config.dpi) || DEFAULT_LABEL_DPI;
    const widthMm = Number(config.width) || 50;
    const heightMm = Number(config.height) || 25;
    const gapMm = Number(config.gap) || 0;
    const dotsPerMm = labelDotsPerMm(dpi);

    return {
        dpi,
        widthMm,
        heightMm,
        gapMm,
        dotsPerMm,
        widthDots: Math.round(widthMm * dotsPerMm),
        heightDots: Math.round(heightMm * dotsPerMm),
    };
}

/**
 * Zoom levels of the preview, from half size to twenty times.
 *
 * `1` is the real size of the sticker: the preview is measured in millimetres,
 * so at 100 % the label on screen is the label in the merchant's hand. The
 * editor opens at {@link DEFAULT_LABEL_PREVIEW_SCALE} and never zooms in on its
 * own, because a 50 mm label blown up to fill the panel stops looking like a
 * sticker and the merchant loses the reference of how small it really is.
 */
export const LABEL_ZOOM_PRESETS = [0.5, 0.75, 1, 1.2, 1.5, 2, 3, 4, 6, 8, 12, 16, 20];

/** Zoom limits of the preview and the value the editor opens with. */
export const MIN_LABEL_SCALE = 0.5;
export const MAX_LABEL_SCALE = 20;
export const DEFAULT_LABEL_PREVIEW_SCALE = 1.2;

/**
 * Zoom the preview opens with: the real size plus a 20 % so the small text of
 * the label is comfortable to read. A label wider than the panel is still
 * shrunk to fit, so a huge sticker is never cropped by the editor.
 */
export function defaultLabelScale(profile, containerPx = 640) {
    const widthMm = Number(profile?.widthMm) || 50;
    const fit = containerPx / widthMm;

    return Number(Math.min(Math.max(fit, MIN_LABEL_SCALE), DEFAULT_LABEL_PREVIEW_SCALE).toFixed(2));
}

/**
 * Next zoom level above (`direction > 0`) or below the current one, so the
 * buttons of the preview walk the presets instead of adding a fixed step.
 */
export function nextLabelScale(scale, direction) {
    const current = Number(scale) || DEFAULT_LABEL_PREVIEW_SCALE;

    if (direction > 0) {
        return LABEL_ZOOM_PRESETS.find((preset) => preset > current + 0.001) ?? MAX_LABEL_SCALE;
    }

    return [...LABEL_ZOOM_PRESETS].reverse().find((preset) => preset < current - 0.001) ?? MIN_LABEL_SCALE;
}

/**
 * Grid the blocks snap to when they are dragged over the label, in
 * millimetres. The same step as the X and Y inputs of the settings card.
 */
export const LABEL_DRAG_SNAP_MM = 0.5;

/**
 * Millimetres snapped to the drag grid and kept inside the label, so a block
 * can never be dragged past the edge and left out of reach. A null limit means
 * "no limit", for callers that only want the snapping.
 */
export function snapLabelMm(value, limit = null) {
    const snapped = Math.round((Number(value) || 0) / LABEL_DRAG_SNAP_MM) * LABEL_DRAG_SNAP_MM;
    const limitMm = Number(limit);
    const bounded = limitMm > 0 ? Math.min(Math.max(snapped, 0), limitMm) : Math.max(snapped, 0);

    return Number(bounded.toFixed(1));
}
