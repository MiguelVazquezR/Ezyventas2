import {
    BARCODE_MODULE_DOTS,
    DEFAULT_QR_MODULE_DOTS,
    paperProfile,
    separatorLine,
    wrapToWidth,
} from './paperMetrics.js';
import { buildSalesTableLines } from './salesTable.js';
import { monochromeImageUrl } from './monochromeImage.js';

/**
 * The ticket as a flat list of things to paint, in the order the print head
 * receives them.
 *
 * Every export of the modal (plain text, image, PDF) walks this list, so the
 * three of them can never disagree with each other nor with the paper preview:
 * a text is already cut at the character limit of the roll, the sales table is
 * already the fixed-width text of the encoder and the codes already carry the
 * millimetres they take.
 *
 * The only thing the printer adds by itself is also here: the brand line
 * centered before the cut and the blank lines fed after it.
 */

/** The line the encoder always appends before cutting the paper. */
export const TICKET_FOOTER_TEXT = '** ezyventas.com **';

/** Cap applied to the height of an image, as a multiple of the paper width. */
const MAX_IMAGE_HEIGHT_RATIO = 2;

/** Alignment of an element; anything unknown prints on the left like the encoder. */
export function normalizeAlign(align) {
    return align === 'center' || align === 'right' ? align : 'left';
}

/** Width of an image as a percentage of the paper: the encoder caps it 10–100. */
export function imageWidthPercent(element) {
    const percent = Number(element?.data?.widthPercent);
    const value = Number.isFinite(percent) ? percent : 100;

    return Math.max(10, Math.min(100, value));
}

/**
 * Height available for an image of the given width, so a very tall logo cannot
 * stretch the sheet without limit.
 */
export function maxImageHeightMm(profile) {
    return profile.printableMm * MAX_IMAGE_HEIGHT_RATIO;
}

/**
 * Ticket of the backend in the shape of this module.
 *
 * `POST /print/ticket-preview` answers with `paper_width` and `feed_lines`, so
 * the exports read the roll of the template they print instead of falling back
 * to an 80 mm one.
 *
 * @returns {{elements: Array, items: Array, paperWidth: string, feedLines: number}}
 */
export function ticketFromServer(ticket = {}) {
    return {
        elements: ticket?.elements ?? [],
        items: ticket?.items ?? [],
        paperWidth: ticket?.paper_width ?? ticket?.paperWidth ?? '80mm',
        feedLines: Number(ticket?.feed_lines ?? ticket?.feedLines) || 0,
    };
}

/**
 * @param {object} ticket ticket returned by the backend with the variables resolved
 * @param {{elements: Array, items: Array, paperWidth: string, feedLines: number}} ticket
 * @returns {Array<object>} paint operations
 */
export function ticketLayout({
    elements = [],
    items = [],
    paperWidth = '80mm',
    feedLines = 0,
} = {}) {
    const profile = paperProfile(paperWidth);
    const ops = [];

    (elements ?? []).forEach((element) => {
        const data = element?.data ?? {};
        const align = normalizeAlign(data.align);

        switch (element?.type) {
            case 'text':
                wrapToWidth(data.text, profile.chars).forEach((line) => {
                    ops.push({ type: 'text', text: line, align, bold: false });
                });
                break;

            case 'separator':
                ops.push({ type: 'text', text: separatorLine(profile.chars), align: 'left', bold: false });
                break;

            case 'line_break':
                ops.push({ type: 'blank' });
                break;

            case 'sales_table':
                buildSalesTableLines(items, profile.chars).lines.forEach((line) => {
                    ops.push({ type: 'text', text: line.text, align, bold: line.bold });
                });
                break;

            case 'image':
            case 'local_image':
                if (data.url) {
                    ops.push({
                        type: 'image',
                        url: monochromeImageUrl(data.url),
                        widthMm: profile.printableMm * (imageWidthPercent(element) / 100),
                        maxHeightMm: maxImageHeightMm(profile),
                    });
                }
                break;

            case 'barcode':
                ops.push({
                    type: 'symbol',
                    kind: 'barcode',
                    value: String(data.value ?? '').trim(),
                    barcodeType: data.type || 'CODE128',
                    moduleDots: BARCODE_MODULE_DOTS,
                    heightDots: Math.max(1, Math.min(255, Number(data.height) || 80)),
                    align,
                });
                break;

            case 'qr':
                ops.push({
                    type: 'symbol',
                    kind: 'qr',
                    value: String(data.value ?? '').trim(),
                    barcodeType: 'CODE128',
                    moduleDots: Math.max(1, Math.min(16, Number(data.size) || DEFAULT_QR_MODULE_DOTS)),
                    align,
                });
                break;

            default:
                break;
        }
    });

    ops.push({ type: 'text', text: TICKET_FOOTER_TEXT, align: 'center', bold: true });

    for (let line = 0; line < Math.max(0, Math.trunc(Number(feedLines) || 0)); line++) {
        ops.push({ type: 'blank' });
    }

    return ops;
}
