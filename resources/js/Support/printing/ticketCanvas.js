import {
    CHAR_WIDTH_MM,
    DOTS_PER_MM,
    LINE_HEIGHT_MM,
    paperProfile,
} from './paperMetrics.js';
import { ticketFromServer, ticketLayout } from './ticketLayout.js';
import { renderSymbol } from './symbolImages.js';

/**
 * The ticket drawn as the print head prints it, at 203 dpi (8 dots per mm).
 *
 * The canvas is the source of both exports that cannot be text: the image that
 * is copied to the clipboard and the JPEG the PDF embeds. Every millimetre is
 * measured with the same constants as the paper preview, so a 58 mm roll still
 * holds 32 characters and a separator still ends where the dashes end.
 */

/** Resolution of the thermal head: 203 dpi. */
export const TICKET_DPI = Math.round(DOTS_PER_MM * 25.4);

const FONT_FAMILY = "'Courier New', Courier, monospace";

/** Vertical advance of one printer line, in dots. */
const LINE_HEIGHT_DOTS = LINE_HEIGHT_MM * DOTS_PER_MM;

/** Font size that makes monospace advance exactly one printer character. */
const FONT_SIZE_DOTS = (CHAR_WIDTH_MM / 0.6) * DOTS_PER_MM;

/** Paper margin above the first line and below the last one, in dots. */
const MARGIN_DOTS = 4 * DOTS_PER_MM;

/** Default quality of the JPEG embedded in the PDF. */
const JPEG_QUALITY = 0.92;

/** Horizontal position of a text, according to its alignment. */
function textX(align, widthPx, paddingPx) {
    if (align === 'center') {
        return widthPx / 2;
    }

    return align === 'right' ? widthPx - paddingPx : paddingPx;
}

/** Horizontal position of a box (image or symbol) of the given width. */
function boxX(align, widthPx, paddingPx, boxWidthPx) {
    if (align === 'center') {
        return (widthPx - boxWidthPx) / 2;
    }

    return align === 'right' ? widthPx - paddingPx - boxWidthPx : paddingPx;
}

/**
 * Loads an image for the canvas.
 *
 * An image of another site is requested with CORS: when it does not allow it,
 * the image is skipped instead of tainting the canvas, which would block both
 * the clipboard and the PDF.
 *
 * @returns {Promise<HTMLImageElement|null>}
 */
function loadImage(url) {
    return new Promise((resolve) => {
        if (!url) {
            resolve(null);

            return;
        }

        const image = new Image();

        image.crossOrigin = 'anonymous';
        image.onload = () => resolve(image);
        image.onerror = () => resolve(null);
        image.src = url;
    });
}

/** The symbol SVG with a fixed pixel size, so the canvas can stretch it. */
export function sizedSvg(svg, widthPx, heightPx) {
    return String(svg ?? '').replace(
        /width="100%"\s+height="100%"/,
        `width="${Math.round(widthPx)}" height="${Math.round(heightPx)}"`,
    );
}

/** Height of the symbol of an element, in dots: a QR is square. */
function symbolHeightDots(op, widthDots) {
    return op.kind === 'qr' ? widthDots : op.heightDots;
}

/**
 * Prepares every box of the ticket before painting: the height of the images
 * and the symbol of the codes decide the length of the sheet, so the canvas is
 * created once, with its final size, instead of being resized while drawing.
 */
async function buildBoxes(ops, profile) {
    const boxes = [];
    let cursor = MARGIN_DOTS;

    for (const op of ops) {
        if (op.type === 'text') {
            boxes.push({ ...op, y: cursor });
            cursor += LINE_HEIGHT_DOTS;

            continue;
        }

        if (op.type === 'blank') {
            cursor += LINE_HEIGHT_DOTS;

            continue;
        }

        if (op.type === 'image') {
            const image = await loadImage(op.url);
            const naturalWidth = image ? image.naturalWidth || image.width : 0;
            const naturalHeight = image ? image.naturalHeight || image.height : 0;

            if (!image || naturalWidth === 0) {
                continue;
            }

            const widthDots = op.widthMm * DOTS_PER_MM;
            const heightDots = Math.min(
                widthDots * (naturalHeight / naturalWidth),
                op.maxHeightMm * DOTS_PER_MM,
            );

            boxes.push({ type: 'image', image, y: cursor, widthDots, heightDots });
            cursor += heightDots;

            continue;
        }

        if (op.type === 'symbol' && op.value !== '') {
            const symbol = await renderSymbol({
                kind: op.kind,
                value: op.value,
                barcodeType: op.barcodeType,
            });

            if (!symbol.svg) {
                continue;
            }

            const widthDots = symbol.modules * op.moduleDots;
            const heightDots = symbolHeightDots(op, widthDots);

            boxes.push({ type: 'symbol', svg: symbol.svg, align: op.align, y: cursor, widthDots, heightDots });
            cursor += heightDots;
        }
    }

    return { boxes, height: Math.ceil(cursor + MARGIN_DOTS) };
}

/**
 * Paints the ticket on a canvas of the real width of the roll.
 *
 * @param {object} ticket ticket returned by the backend with the variables resolved
 * @returns {Promise<HTMLCanvasElement>}
 */
export async function renderTicketCanvas(ticket = {}) {
    if (typeof document === 'undefined') {
        throw new Error('El ticket solo se puede dibujar en el navegador.');
    }

    const local = ticketFromServer(ticket);
    const profile = paperProfile(local.paperWidth);
    const widthPx = Math.round(profile.paperMm * DOTS_PER_MM);
    const paddingPx = profile.sidePaddingMm * DOTS_PER_MM;
    const { boxes, height } = await buildBoxes(ticketLayout(local), profile);

    const canvas = document.createElement('canvas');
    canvas.width = widthPx;
    canvas.height = height;

    const ctx = canvas.getContext('2d');

    if (!ctx) {
        throw new Error('El navegador no pudo preparar la imagen del ticket.');
    }

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#000000';
    ctx.textBaseline = 'middle';

    for (const box of boxes) {
        if (box.type === 'text') {
            ctx.font = `${box.bold ? 'bold ' : ''}${FONT_SIZE_DOTS}px ${FONT_FAMILY}`;
            ctx.textAlign = box.align === 'center' ? 'center' : box.align === 'right' ? 'right' : 'left';
            ctx.fillText(box.text, textX(box.align, widthPx, paddingPx), box.y + LINE_HEIGHT_DOTS / 2);

            continue;
        }

        if (box.type === 'image') {
            ctx.drawImage(box.image, (widthPx - box.widthDots) / 2, box.y, box.widthDots, box.heightDots);

            continue;
        }

        if (box.type === 'symbol') {
            const svg = sizedSvg(box.svg, box.widthDots, box.heightDots);
            const image = await loadImage(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`);

            if (!image) {
                continue;
            }

            ctx.drawImage(
                image,
                boxX(box.align, widthPx, paddingPx, box.widthDots),
                box.y,
                box.widthDots,
                box.heightDots,
            );
        }
    }

    return canvas;
}

/** A canvas as a Blob of the requested type. */
export function canvasToBlob(canvas, type = 'image/png', quality = JPEG_QUALITY) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => {
            if (blob) {
                resolve(blob);

                return;
            }

            reject(new Error('El navegador no pudo generar la imagen del ticket.'));
        }, type, quality);
    });
}

/**
 * The ticket as an image file: the very picture that is copied to the clipboard.
 *
 * @returns {Promise<Blob>}
 */
export async function ticketImageBlob(ticket, type = 'image/png') {
    const canvas = await renderTicketCanvas(ticket);

    return canvasToBlob(canvas, type);
}
