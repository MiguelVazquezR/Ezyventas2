/**
 * Which parts of a template preview are real data and which are an example.
 *
 * A template stores placeholders (`{{v.folio}}`), never values. The editor of
 * the template resolves them with the records of the branch —the latest sale,
 * the latest quote, the latest product, the customer of the sale—, and those
 * real values arrive here as `values`, keyed by the placeholder without braces.
 *
 * A placeholder the branch has no record for —and a products table without rows
 * to draw— falls back to the sample document and is painted with the violet of
 * the sample data, so the merchant reads which part of the preview is an
 * example and which part is already his own data.
 *
 * The keys and their format mirror `PrintEncoderService` and this module is the
 * single place that decides what counts as sample data.
 */
import { sampleValue } from './ticketSamples.js';

/**
 * Violet used by every preview mark of sample data: the soft tone as
 * background and the strong one as text. Written as full literals so Tailwind
 * finds them in the bundle.
 */
export const SAMPLE_BLOCK_CLASS = 'bg-accent-purple-soft text-accent-purple-strong';

/** Class of a run of text painted as sample data. */
export const SAMPLE_RUN_CLASS = `rounded-sm ${SAMPLE_BLOCK_CLASS}`;

/** Placeholder pattern of a template: variables are written between braces. */
const PLACEHOLDER_PATTERN = /{{(.*?)}}/g;

const HTML_ESCAPES = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
};

/** Escapes a value that is inserted into HTML, so a name never breaks the markup. */
const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (character) => HTML_ESCAPES[character]);

/**
 * Real value of a variable, or `null` when the branch has no record with that
 * data: an empty field falls back to the sample value, marked as such.
 */
function realValue(values, key) {
    const raw = values?.[key];

    if (raw === null || raw === undefined) {
        return null;
    }

    const value = String(raw);

    return value.trim() === '' ? null : value;
}

/** Text already resolved, with nothing to mark. */
export function plainRuns(text) {
    const value = String(text ?? '');

    return value === '' ? [] : [{ text: value, sample: false }];
}

/**
 * Splits a text into runs: the literal text, the real data of the branch and
 * the sample values, each one flagged so the preview can paint the example
 * data. A placeholder the sample does not know stays in sight, unmarked,
 * because it will not resolve in the document either.
 *
 * @returns {Array<{text: string, sample: boolean}>}
 */
export function sampleRuns(text, values = {}) {
    const source = String(text ?? '');
    const runs = [];

    const push = (value, sample) => {
        if (value === '') {
            return;
        }

        const last = runs[runs.length - 1];

        if (last && last.sample === sample) {
            last.text += value;

            return;
        }

        runs.push({ text: value, sample });
    };

    let cursor = 0;
    let match;

    PLACEHOLDER_PATTERN.lastIndex = 0;

    while ((match = PLACEHOLDER_PATTERN.exec(source)) !== null) {
        push(source.slice(cursor, match.index), false);

        const key = match[1].trim();
        const real = realValue(values, key);

        if (real !== null) {
            push(real, false);
        } else {
            const sample = sampleValue(key);

            push(sample === null ? match[0] : sample, sample !== null);
        }

        cursor = match.index + match[0].length;
    }

    push(source.slice(cursor), false);

    return runs;
}

/** The text of a template as the preview prints it, with nothing marked. */
export function resolvePreviewText(text, values = {}) {
    return sampleRuns(text, values)
        .map((run) => run.text)
        .join('');
}

/** Whether the text prints at least one sample value. */
export function usesSampleData(text, values = {}) {
    return sampleRuns(text, values).some((run) => run.sample);
}

/**
 * Same resolution for a HTML fragment (a rich text block): the tags of the
 * template are kept, the inserted values are escaped and the sample ones are
 * wrapped in a span of the sample color.
 */
export function sampleHtml(html, values = {}) {
    const source = String(html ?? '');
    let result = '';
    let cursor = 0;
    let match;

    PLACEHOLDER_PATTERN.lastIndex = 0;

    while ((match = PLACEHOLDER_PATTERN.exec(source)) !== null) {
        result += source.slice(cursor, match.index);

        const key = match[1].trim();
        const real = realValue(values, key);

        if (real !== null) {
            result += escapeHtml(real);
        } else {
            const sample = sampleValue(key);

            result += sample === null
                ? escapeHtml(match[0])
                : `<span class="${SAMPLE_RUN_CLASS}">${escapeHtml(sample)}</span>`;
        }

        cursor = match.index + match[0].length;
    }

    return result + source.slice(cursor);
}

/**
 * Whether a block of a ticket prints sample data in the editor: the blocks that
 * read a variable the branch has no record for, and the products table, which
 * falls back to the sample sale when there are no rows to draw.
 *
 * `preview` carries the `values` and the `items` the editor resolved with the
 * records of the branch.
 */
export function ticketElementUsesSampleData(element, preview = {}) {
    const data = element?.data ?? {};
    const values = preview?.values ?? {};

    switch (element?.type) {
        case 'text':
            return usesSampleData(data.text, values);
        case 'barcode':
        case 'qr':
            return usesSampleData(data.value, values);
        case 'sales_table':
            return (preview?.items?.length ?? 0) === 0;
        default:
            return false;
    }
}

/** Whether a block of a label prints sample data in the editor. */
export function labelElementUsesSampleData(element, preview = {}) {
    const data = element?.data ?? {};
    const values = preview?.values ?? {};

    switch (element?.type) {
        case 'text':
        case 'barcode':
        case 'qr':
            return usesSampleData(data.value, values);
        default:
            return false;
    }
}

/**
 * Whether a block of a quote or a service receipt prints sample data: the
 * blocks that read a variable the branch has no record for, and the concept
 * table, which falls back to the sample sale when there are no rows to draw.
 *
 * `columns` are the columns of a `columns` block, already normalized by the
 * caller: the preview reads them with the same helper that draws them.
 */
export function documentElementUsesSampleData(element, preview = {}, columns = []) {
    const data = element?.data ?? {};
    const values = preview?.values ?? {};

    switch (element?.type) {
        case 'rich_text':
            return usesSampleData(data.content, values);
        case 'signature':
            return usesSampleData(data.label, values);
        case 'columns':
        case 'columns_2':
            return columns.some((column) => (
                usesSampleData(column?.content, values) || usesSampleData(column?.label, values)
            ));
        case 'quote_table':
            return (preview?.items?.length ?? 0) === 0;
        default:
            return false;
    }
}
