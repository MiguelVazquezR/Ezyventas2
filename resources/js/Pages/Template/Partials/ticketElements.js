import { v4 as uuidv4 } from 'uuid';
// Relative on purpose: `tests/js` loads this module with Node, which does not
// know the `@` alias Vite resolves in the app.
import { resolvePreviewText } from '../../../Support/printing/sampleData.js';

/**
 * Catalog of the blocks a ticket template can be built with.
 *
 * The printer understands exactly these eight types (`PrintEncoderService`), so
 * the editor offers no others: the preview of a type that cannot be printed
 * would be a lie.
 */
export const TICKET_ELEMENT_TYPES = [
    {
        id: 'text',
        label: 'Texto',
        icon: 'pi pi-align-left',
        description: 'Renglones con variables del ticket',
    },
    {
        id: 'sales_table',
        label: 'Tabla de productos',
        icon: 'pi pi-table',
        description: 'Cantidad, concepto y total de cada artículo',
    },
    {
        id: 'separator',
        label: 'Separador',
        icon: 'pi pi-minus',
        description: 'Línea de guiones de lado a lado',
    },
    {
        id: 'line_break',
        label: 'Espacio en blanco',
        icon: 'pi pi-arrow-down',
        description: 'Un renglón vacío',
    },
    {
        id: 'barcode',
        label: 'Código de barras',
        icon: 'pi pi-barcode',
        description: 'Folio o SKU del documento',
    },
    {
        id: 'qr',
        label: 'Código QR',
        icon: 'pi pi-qrcode',
        description: 'Enlaces e información',
    },
    {
        id: 'image',
        label: 'Imagen por URL',
        icon: 'pi pi-image',
        description: 'Una imagen alojada en internet',
    },
    {
        id: 'local_image',
        label: 'Imagen del negocio',
        icon: 'pi pi-upload',
        description: 'El logo de tu suscripción o una imagen de tu galería',
    },
];

/** Metadata of an element type; an unknown type falls back to the first one. */
export function elementTypeMeta(type) {
    return TICKET_ELEMENT_TYPES.find((option) => option.id === type) ?? TICKET_ELEMENT_TYPES[0];
}

/**
 * Types the printer can align. An image is always centered on a canvas as wide
 * as the paper, so its alignment has no effect and is not offered.
 */
export function supportsAlignment(type) {
    return ['text', 'barcode', 'qr'].includes(type);
}

/**
 * Default data of a new element of the given type. The texts start with the
 * variables that make sense in a ticket, so a new element already looks like
 * the final document.
 */
function defaultData(type) {
    switch (type) {
        case 'text':
            return { text: '{{negocio.nombre}}', align: 'center' };
        case 'image':
            return { url: '', align: 'center', widthPercent: 100 };
        case 'local_image':
            return { url: '', align: 'center', widthPercent: 100 };
        case 'barcode':
            return { type: 'CODE128', value: '{{v.folio}}', align: 'center', height: 80 };
        case 'qr':
            return { value: 'https://ezyventas.com/ticket/{{v.folio}}', align: 'center', size: 5 };
        default:
            return { align: 'left' };
    }
}

/** Builds an element of the given type, ready to be pushed into the template. */
export function createTicketElement(type, id = uuidv4()) {
    return { id, type, data: defaultData(type) };
}

/** Title of an element row. */
export function elementLabel(element) {
    return elementTypeMeta(element?.type).label;
}

/**
 * One-line description of an element, with the records of the branch and the
 * sample document.
 */
export function elementSummary(element, values = {}) {
    const data = element?.data ?? {};

    switch (element?.type) {
        case 'text': {
            const text = resolvePreviewText(data.text, values).split('\n').find((line) => line.trim() !== '') ?? '';

            return text.trim() === '' ? 'Renglón vacío' : text.trim();
        }
        case 'image':
        case 'local_image':
            return data.url ? data.url : 'Sin imagen seleccionada';
        case 'separator':
            return 'Línea de guiones';
        case 'line_break':
            return 'Renglón vacío';
        case 'barcode':
            return `${data.type ?? 'CODE128'} · ${resolvePreviewText(data.value, values)}`;
        case 'qr':
            return resolvePreviewText(data.value, values);
        case 'sales_table':
            return 'Cantidad · Concepto · Total';
        default:
            return '';
    }
}
