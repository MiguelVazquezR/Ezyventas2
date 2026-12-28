import { v4 as uuidv4 } from 'uuid';
// Relative on purpose: `tests/js` loads this module with Node, which does not
// know the `@` alias Vite resolves in the app.
import { SAMPLE_SALE_ITEMS } from '../../../Support/printing/ticketSamples.js';
import { resolvePreviewText } from '../../../Support/printing/sampleData.js';

/**
 * Catalog of the blocks a quote or a service receipt template is built with.
 *
 * `Quote/Print.vue` and `ServiceOrder/Print.vue` render exactly these types, in
 * this two-layer order:
 *
 *  - `flow` blocks stack one under the other and push the page down;
 *  - `absolute` blocks are placed by their x/y and sit behind the flow, so a
 *    logo or a watermark never moves the text.
 */
export const DOCUMENT_ELEMENT_TYPES = [
    {
        id: 'rich_text',
        label: 'Texto',
        icon: 'pi pi-align-left',
        description: 'Párrafos y notas con variables',
        positionType: 'flow',
    },
    {
        id: 'quote_table',
        label: 'Tabla de conceptos',
        icon: 'pi pi-list',
        description: 'Productos y servicios con totales',
        positionType: 'flow',
    },
    {
        id: 'columns',
        label: 'Columnas',
        icon: 'pi pi-th-large',
        description: 'Texto o firmas lado a lado',
        positionType: 'flow',
    },
    {
        id: 'separator',
        label: 'Separador',
        icon: 'pi pi-minus',
        description: 'Línea divisoria',
        positionType: 'flow',
    },
    {
        id: 'spacer',
        label: 'Espacio en blanco',
        icon: 'pi pi-arrow-down',
        description: 'Separación vertical ajustable',
        positionType: 'flow',
    },
    {
        id: 'signature',
        label: 'Firma',
        icon: 'pi pi-pencil',
        description: 'Línea de firma con su leyenda',
        positionType: 'flow',
    },
    {
        id: 'image',
        label: 'Logo o imagen',
        icon: 'pi pi-image',
        description: 'Libre posición sobre la hoja',
        positionType: 'absolute',
    },
    {
        id: 'shape',
        label: 'Adorno o figura',
        icon: 'pi pi-star',
        description: 'Libre posición sobre la hoja',
        positionType: 'absolute',
    },
];

/** Shapes the document can be decorated with. */
export const SHAPE_OPTIONS = [
    { value: 'rectangle', label: 'Rectángulo' },
    { value: 'circle', label: 'Círculo' },
    { value: 'star', label: 'Estrella' },
];

/** Alignment of a signature line. */
export const DOCUMENT_ALIGN_OPTIONS = [
    { value: 'start', label: 'Izquierda', icon: 'pi pi-align-left' },
    { value: 'center', label: 'Centro', icon: 'pi pi-align-center' },
    { value: 'end', label: 'Derecha', icon: 'pi pi-align-right' },
];

/**
 * Columns a `columns` block can hold. Twelve is the most that still leaves a
 * readable column on a letter sheet, so the settings card stops there.
 */
export const MAX_DOCUMENT_COLUMNS = 12;

/** Number of columns the settings card offers. */
export const DOCUMENT_COLUMN_COUNT_OPTIONS = Array.from(
    { length: MAX_DOCUMENT_COLUMNS },
    (_, index) => ({ value: index + 1, label: String(index + 1) }),
);

/** What a column of a `columns` block can hold. */
export const COLUMN_KIND_OPTIONS = [
    { value: 'text', label: 'Texto', icon: 'pi pi-align-left' },
    { value: 'signature', label: 'Firma', icon: 'pi pi-pencil' },
];

/**
 * Texts the first columns of a new block start with. They use variables that
 * resolve in a quote and in a service receipt, so the block reads right on both
 * documents.
 */
const COLUMN_SAMPLE_CONTENT = [
    '<p><strong>{{negocio.nombre}}</strong><br>{{sucursal.direccion}}</p>',
    '<p><strong>Cliente</strong><br>{{cliente.nombre}}</p>',
];

/** One column of a `columns` block; a text column until the merchant changes it. */
function defaultColumnItem(content = '') {
    return {
        kind: 'text',
        content,
        label: 'Firma',
        align: 'center',
        lineWidth: '100%',
    };
}

/** Content a new column starts with, by position on the block. */
function defaultColumnContent(index) {
    return COLUMN_SAMPLE_CONTENT[index] ?? '';
}

/**
 * Default data of a new element. The texts start with the variables of the
 * document, so a new block already reads like the final quote.
 */
function defaultData(type, absoluteIndex = 0) {
    switch (type) {
        case 'rich_text':
            return {
                positionType: 'flow',
                align: 'left',
                content: '<p><strong>{{negocio.nombre}}</strong></p><p>{{sucursal.direccion}}</p>',
            };
        case 'quote_table':
            return {
                positionType: 'flow',
                showImages: false,
                showBreakdown: true,
                headerColor: '#f3f4f6',
                headerTextColor: '#111827',
            };
        case 'columns':
            return {
                positionType: 'flow',
                gap: '20px',
                items: [defaultColumnItem(defaultColumnContent(0)), defaultColumnItem(defaultColumnContent(1))],
            };
        case 'separator':
            return { positionType: 'flow', color: '#e5e7eb', height: 2, style: 'solid', margin: '20px' };
        case 'spacer':
            return { positionType: 'flow', height: 20 };
        case 'signature':
            return { positionType: 'flow', label: 'Firma', align: 'center', lineWidth: '200px' };
        case 'image':
            return {
                positionType: 'absolute',
                url: '',
                width: 150,
                x: 50 + absoluteIndex * 20,
                y: 50 + absoluteIndex * 20,
                isUploading: false,
            };
        case 'shape':
            return {
                positionType: 'absolute',
                shapeType: 'rectangle',
                color: '#3B82F6',
                width: 100,
                height: 100,
                x: 50 + absoluteIndex * 20,
                y: 50 + absoluteIndex * 20,
                opacity: 100,
                rotation: 0,
            };
        default:
            return { positionType: 'flow' };
    }
}

/**
 * Builds an element of the given type.
 *
 * `absoluteIndex` places a new floating block slightly off the previous one, so
 * two logos added in a row do not land on top of each other.
 */
export function createDocumentElement(type, { id = uuidv4(), absoluteIndex = 0 } = {}) {
    return { id, type, data: defaultData(type, absoluteIndex) };
}

/** Title of an element row. */
export function elementLabel(element) {
    return documentElementMeta(element?.type).label;
}


/** Metadata of an element type; an unknown type falls back to the first one. */
export function documentElementMeta(type) {
    return DOCUMENT_ELEMENT_TYPES.find((option) => option.id === type) ?? DOCUMENT_ELEMENT_TYPES[0];
}

/** Whether the element floats on the sheet instead of flowing with the text. */
export function isAbsoluteElement(element) {
    return element?.data?.positionType === 'absolute';
}

/**
 * Columns of a `columns` block, already normalized: templates saved with the old
 * two-column block (`col1`/`col2`) keep printing as a two-column block.
 */
export function columnItems(element) {
    const data = element?.data ?? {};

    if (Array.isArray(data.items) && data.items.length > 0) {
        return data.items.slice(0, MAX_DOCUMENT_COLUMNS);
    }

    const legacy = [data.col1, data.col2].filter((content) => typeof content === 'string');

    if (legacy.length > 0) {
        return legacy.map((content) => defaultColumnItem(content));
    }

    return [defaultColumnItem(defaultColumnContent(0)), defaultColumnItem(defaultColumnContent(1))];
}

/**
 * Grows or shrinks the columns of a block keeping the content already written:
 * the columns that survive the change stay where they were, and the new ones
 * start as text.
 */
export function resizeColumnItems(items, count) {
    const requested = Math.trunc(Number(count));
    const total = Math.min(Math.max(Number.isFinite(requested) ? requested : 1, 1), MAX_DOCUMENT_COLUMNS);
    const next = Array.isArray(items) ? items.slice(0, total) : [];

    while (next.length < total) {
        next.push(defaultColumnItem(defaultColumnContent(next.length)));
    }

    return next;
}

/**
 * A stored element in the current catalog. Only the retired two-column block
 * changes: it becomes a `columns` block with the same two texts.
 */
export function normalizeDocumentElement(element) {
    if (!element || element.type !== 'columns_2') {
        return element;
    }

    return {
        ...element,
        type: 'columns',
        data: {
            ...(element.data ?? {}),
            positionType: element.data?.positionType ?? 'flow',
            gap: element.data?.gap ?? '20px',
            items: columnItems(element),
        },
    };
}

/** Text of an HTML fragment without tags, to summarize a rich text block. */
export function stripHtml(html) {
    return String(html ?? '')
        .replace(/<br\s*\/?>/gi, ' ')
        .replace(/<\/(p|div|li|h[1-6])>/gi, '\n')
        .replace(/<[^>]+>/g, '')
        .replace(/&nbsp;/gi, ' ')
        .replace(/&amp;/gi, '&')
        .trim();
}

/**
 * One-line description of an element, with the records of the branch and the
 * sample document.
 */
export function elementSummary(element, values = {}) {
    const data = element?.data ?? {};

    switch (element?.type) {
        case 'rich_text': {
            const text = resolvePreviewText(stripHtml(data.content), values)
                .split('\n')
                .map((line) => line.trim())
                .find((line) => line !== '');

            return text ?? 'Sin contenido';
        }
        case 'quote_table':
            return 'Cantidad · Descripción · Total';
        case 'columns':
        case 'columns_2': {
            const total = columnItems(element).length;

            return `${total} ${total === 1 ? 'columna' : 'columnas'}`;
        }
        case 'separator':
            return 'Línea divisoria';
        case 'spacer':
            return `${Number(data.height) || 0} px de espacio`;
        case 'signature':
            return resolvePreviewText(data.label, values) || 'Firma';
        case 'image':
            return data.url ? data.url : 'Sin imagen seleccionada';
        case 'shape': {
            const option = SHAPE_OPTIONS.find((shape) => shape.value === data.shapeType);

            return option?.label ?? 'Rectángulo';
        }
        default:
            return '';
    }
}

/**
 * Rows of the sample document, so the preview of the concept table shows real
 * prices instead of a literal placeholder.
 */
export function sampleQuoteRows(items = SAMPLE_SALE_ITEMS) {
    return items.map((item) => ({
        quantity: item.quantity,
        description: item.description,
        unitPrice: item.lineTotal / (item.quantity || 1),
        lineTotal: item.lineTotal,
    }));
}

/**
 * Totals of the sample document. The preview is not an accounting document: it
 * shows the same columns the quote prints (subtotal, taxes and total) with the
 * prices of the sample sale, so the merchant sees the proportions.
 */
export function sampleQuoteBreakdown(items = SAMPLE_SALE_ITEMS, taxRate = 0.16) {
    const subtotal = items.reduce((total, item) => total + item.lineTotal, 0);
    const tax = subtotal * taxRate;

    return { subtotal, tax, total: subtotal + tax };
}

