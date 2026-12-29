import { v4 as uuidv4 } from 'uuid';
// Relative on purpose: `tests/js` loads this module with Node, which does not
// know the `@` alias Vite resolves in the app.
import { resolvePreviewText } from '../../../Support/printing/sampleData.js';
import { barcodeFormatFor } from '../../../Support/printing/symbolImages.js';

// The TSPL name of a barcode and the writer format it is drawn with live in one
// place (symbolImages), so a label and a ticket never disagree.
export { barcodeFormatFor };

/**
 * Catalog of the blocks a label template can be built with.
 *
 * `PrintEncoderService::encodeTspl()` understands exactly these five types, so
 * the editor offers no others: the preview of a type that cannot be printed
 * would be a lie.
 */
export const LABEL_ELEMENT_TYPES = [
    {
        id: 'text',
        label: 'Texto',
        icon: 'pi pi-align-left',
        description: 'Nombre, precio o cualquier dato del producto',
    },
    {
        id: 'barcode',
        label: 'Código de barras',
        icon: 'pi pi-barcode',
        description: 'SKU o código de barras del producto',
    },
    {
        id: 'qr',
        label: 'Código QR',
        icon: 'pi pi-qrcode',
        description: 'Un enlace o el código del producto',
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

/**
 * Barcode types of the editor, named as TSPL expects them in `BARCODE x,y,"..."`.
 * The writer format each one is drawn with comes from `barcodeFormatFor`.
 */
export const LABEL_BARCODE_TYPE_OPTIONS = [
    { value: '128', label: 'Code 128' },
    { value: '39', label: 'Code 39' },
    { value: 'EAN13', label: 'EAN13' },
    { value: 'UPCA', label: 'UPC-A' },
];

/** Metadata of an element type; an unknown type falls back to the first one. */
export function elementTypeMeta(type) {
    return LABEL_ELEMENT_TYPES.find((option) => option.id === type) ?? LABEL_ELEMENT_TYPES[0];
}

/** The blocks that carry a code, and therefore have a measurable size. */
export function isSymbol(type) {
    return ['barcode', 'qr'].includes(type);
}

/**
 * The printer rotates text and codes (`TEXT ...,rotation`), but it always draws
 * an image in the direction it was rasterized, so the angle is not offered.
 */
export function supportsRotation(type) {
    return !['image', 'local_image'].includes(type);
}

/**
 * Default data of a new element. Every block starts where the printer draws it
 * and with the variables of a product label, so a new element already looks
 * like the final label.
 */
function defaultData(type) {
    switch (type) {
        case 'text':
            return { x: 2, y: 2, rotation: 0, value: '{{p.nombre}}', font_size: 3, x_scale: 1, y_scale: 1 };
        case 'barcode':
            return { x: 2, y: 10, rotation: 0, value: '{{p.codigo_barras}}', type: '128', height: 50 };
        case 'qr':
            return { x: 30, y: 2, rotation: 0, value: '{{p.sku}}', magnification: 4 };
        case 'image':
        case 'local_image':
            return { x: 2, y: 2, rotation: 0, url: '', widthPercent: 100 };
        default:
            return { x: 2, y: 2, rotation: 0 };
    }
}

/** Builds an element of the given type, ready to be pushed into the template. */
export function createLabelElement(type, id = uuidv4()) {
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
            const text = resolvePreviewText(data.value, values).trim();

            return text === '' ? 'Texto vacío' : text;
        }
        case 'image':
        case 'local_image':
            return data.url ? data.url : 'Sin imagen seleccionada';
        case 'barcode': {
            const option = LABEL_BARCODE_TYPE_OPTIONS.find((type) => type.value === data.type);

            return `${option?.label ?? 'Code 128'} · ${resolvePreviewText(data.value, values)}`;
        }
        case 'qr':
            return resolvePreviewText(data.value, values);
        default:
            return '';
    }
}
