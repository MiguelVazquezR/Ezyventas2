import { v4 as uuidv4 } from 'uuid';
// Relative on purpose: `tests/js` loads this module with Node, which does not
// know the `@` alias Vite resolves in the app.
import { SAMPLE_SALE_ITEMS, resolveSampleText } from '../../../Support/printing/ticketSamples.js';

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
        id: 'columns_2',
        label: 'Dos columnas',
        icon: 'pi pi-pause',
        description: 'Información lado a lado',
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
        case 'columns_2':
            return {
                positionType: 'flow',
                gap: '20px',
                col1: '<p><strong>Cotización</strong><br>{{cotizacion.folio}}</p>',
                col2: '<p><strong>Cliente</strong><br>{{cliente.nombre}}</p>',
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

/** One-line description of an element, resolved with the sample data. */
export function elementSummary(element) {
    const data = element?.data ?? {};

    switch (element?.type) {
        case 'rich_text': {
            const text = resolveSampleText(stripHtml(data.content))
                .split('\n')
                .map((line) => line.trim())
                .find((line) => line !== '');

            return text ?? 'Sin contenido';
        }
        case 'quote_table':
            return 'Cantidad · Descripción · Total';
        case 'columns_2':
            return 'Dos columnas de información';
        case 'separator':
            return 'Línea divisoria';
        case 'spacer':
            return `${Number(data.height) || 0} px de espacio`;
        case 'signature':
            return resolveSampleText(data.label) || 'Firma';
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

