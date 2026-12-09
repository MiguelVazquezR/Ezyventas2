import { salesTableColumns, separatorLine, truncateToWidth } from './paperMetrics.js';

/**
 * Sales table layout helpers: the encoder prints the list as plain fixed-width
 * lines, so the preview builds the very same strings instead of styling a grid.
 */

const padEnd = (text, width) => String(text).padEnd(width, ' ');
const padStart = (text, width) => String(text).padStart(width, ' ');

/** `number_format($value, 2)` of PHP, with thousands separators. */
export function formatAmount(value) {
    return new Intl.NumberFormat('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);
}

/**
 * Lines of the sales table element, exactly as the printer receives them:
 * dashes above and below, a bold header and one line per item. A sale without
 * items prints nothing, like the encoder does.
 *
 * @param {Array<{quantity: number|string, description: string, lineTotal: number}>} items
 * @param {number} chars characters per line of the paper
 * @returns {{header: string, rows: string[], lines: Array<{text: string, bold: boolean}>}}
 */
export function buildSalesTableLines(items, chars) {
    const columns = salesTableColumns(chars);
    const dash = separatorLine(chars);
    const header =
        padEnd('Cant', columns.quantity) +
        padEnd('Concepto', columns.name) +
        padStart('Total', columns.total);
    const rows = (items ?? []).map(
        (item) =>
            padEnd(item.quantity ?? 1, columns.quantity) +
            padEnd(truncateToWidth(item.description, columns.name), columns.name) +
            padStart(`$${formatAmount(item.lineTotal)}`, columns.total),
    );

    if (rows.length === 0) {
        return { header, rows, lines: [] };
    }

    return {
        header,
        rows,
        lines: [
            { text: dash, bold: false },
            { text: header, bold: true },
            { text: dash, bold: false },
            ...rows.map((text) => ({ text, bold: false })),
            { text: dash, bold: false },
        ],
    };
}
