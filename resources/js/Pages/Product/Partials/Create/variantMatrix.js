/**
 * Pure helpers shared by the variant card, the compact row and the editor
 * dialog. Keeping the matrix math here avoids three components disagreeing
 * about how a combination looks or when it counts as priced.
 */

// Manual variants have no attributes: they only carry a free text name.
export const DETAIL_ATTRIBUTE = 'Detalle';

export const isManualVariant = (variant) => {
    const keys = Object.keys(variant?.attributes ?? {});

    return keys.length === 1 && keys[0] === DETAIL_ATTRIBUTE;
};

// The product is a variant product only while a real combination exists: a
// manual variant (a single free text detail) never turns variants on.
export const hasVariantCombinations = (variants) => (variants ?? []).some((variant) => !isManualVariant(variant));

// Stable identity for a combination: the attribute order never matters.
export const variantSignature = (attributes) =>
    Object.keys(attributes ?? {})
        .sort()
        .map((key) => `${key}:${attributes[key]}`)
        .join('|');

// "Rojo · Viejo": combinations are read with a middle dot, never with commas.
export const variantTitle = (variant) => {
    if (isManualVariant(variant)) {
        return String(variant.attributes[DETAIL_ATTRIBUTE] ?? '').trim() || 'Variante sin nombre';
    }

    return Object.values(variant?.attributes ?? {}).join(' · ');
};

// Cartesian product of the active values: one entry per combination.
export const buildCombinations = (selections) =>
    selections.reduce(
        (combinations, [attribute, values]) =>
            combinations.flatMap((combination) => values.map((value) => ({ ...combination, [attribute]: value }))),
        [{}],
    );

export const formatCurrency = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);

// A combination without a price is a valid state while the merchant is still
// capturing data, so the list shows "Sin precio" instead of "$0.00".
export const variantPrice = (variant) => {
    const price = Number(variant?.final_price);

    return Number.isFinite(price) && price > 0 ? price : null;
};

// Multipart field names cannot carry accents, spaces or dots: PHP rewrites them
// and two different combinations could end up sharing the same input name.
const slug = (value) =>
    String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

// Each combination owns its own photo. The key is derived from the attribute
// values (never from the row position), so the same image is found again when
// the product is reopened in the edit screen. It is also the field name used to
// upload the file ("color-negro--talla-m"), hence the ASCII slug.
export const variantImageKey = (variant) =>
    Object.keys(variant?.attributes ?? {})
        .sort()
        .map((key) => `${slug(key)}-${slug(variant.attributes[key])}`)
        .join('--');

// Rebuilds the attribute groups (name + values) from an existing matrix, so the
// edit screen keeps showing the same groups the merchant captured before.
export const groupsFromVariants = (variants) => {
    const groups = new Map();

    (variants ?? []).forEach((variant) => {
        Object.entries(variant?.attributes ?? {}).forEach(([name, value]) => {
            if (name === DETAIL_ATTRIBUTE) {
                return;
            }

            if (!groups.has(name)) {
                groups.set(name, []);
            }

            if (value && !groups.get(name).includes(value)) {
                groups.get(name).push(value);
            }
        });
    });

    return Array.from(groups, ([name, values]) => ({ name, values }));
};

// While the merchant types, the trailing empty row is kept alive: the next
// value is always ready without pressing "Agregar valor". Typing in any other
// row leaves the list untouched so a correction never spawns extra rows.
export const valuesWithEmptyTail = (values, typedIndex, typed) => {
    const next = [...(values ?? [])];

    next[typedIndex] = typed;

    const isLastRow = typedIndex === next.length - 1;

    if (isLastRow && String(typed ?? '').trim() !== '') {
        next.push('');
    }

    return next;
};

export const variantStockSummary = (variant) => {
    const stock = Number(variant?.current_stock) || 0;
    const parts = [stock > 0 ? `${stock} en existencia` : 'Sin existencias'];

    if (variant?.sku) {
        parts.push(`SKU ${variant.sku}`);
    }

    return parts.join(' · ');
};
