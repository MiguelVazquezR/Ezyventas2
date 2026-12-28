/**
 * Picture of a product without photos.
 *
 * The POS payload already resolves the fallback on the server
 * (`ProductCatalogService::payload`), so this copy covers the views that build a
 * product on the fly: the quick-create of the POS, whose row is painted before
 * the catalog is reloaded and carries no media yet.
 */
export const DEFAULT_PRODUCT_IMAGE = '/images/empty_image.png';

/**
 * Picture the POS renders for a product: its own when it has one, the bundled
 * default otherwise.
 *
 * @param {{image?: string|null}|null|undefined} product
 * @returns {string}
 */
export const productImageUrl = (product) => product?.image || DEFAULT_PRODUCT_IMAGE;
