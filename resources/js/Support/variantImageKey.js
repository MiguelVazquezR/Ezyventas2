/**
 * Key of the photo that belongs to a variant combination (the `variant_key`
 * custom property of the media item).
 *
 * The key is the contract between the product form, which uploads each photo
 * under this name, and every reader that looks it up again (the product detail
 * card, the POS/store catalog, the smart checkout gallery and the ticket
 * renderer):
 *
 *   { Color: 'Rojo', Talla: 'M' }  ->  'color-rojo--talla-m'
 *
 * Each attribute name and value becomes an ASCII slug, the two halves are
 * joined by a hyphen and the pairs by a double hyphen, so the key never depends
 * on the order of the attributes. It must stay byte compatible with
 * app/Support/ProductVariants/VariantImageKey.php: if both sides disagree the
 * uploaded photo is never found.
 */

// Multipart field names cannot carry accents, spaces or dots: PHP rewrites them
// and two different combinations could end up sharing the same input name.
export const variantImageSlug = (value) =>
    String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

// The key is derived from the attribute values (never from the row position),
// so the same image is found again when the product is reopened in the edit
// screen. It is also the field name used to upload the file
// ("color-rojo--talla-m"), hence the ASCII slug.
export const variantImageKey = (variant) =>
    Object.keys(variant?.attributes ?? {})
        .sort()
        .map((key) => `${variantImageSlug(key)}-${variantImageSlug(variant.attributes[key])}`)
        .join('--');
