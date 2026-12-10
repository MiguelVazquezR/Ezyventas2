/**
 * Black and white version of an image of a template, for the previews.
 *
 * A thermal printer and a label printer have a single ink: every colour either
 * becomes a black dot or disappears, and an orange letter used to be printed as
 * nothing. The paper preview cannot be trusted to a CSS filter —no filter turns
 * "not white" into black—, so it shows the very PNG the printer receives: the
 * server converts the image (`MonochromeBitmap`) and this module builds the
 * address that asks for it.
 *
 * Only an image served by this application can be converted, because the
 * conversion downloads the file on the server. An image hosted somewhere else
 * keeps its own address and is printed as the client decides.
 */

/** Route that answers the converted PNG. */
export const MONOCHROME_IMAGE_ROUTE = 'print.images.monochrome';

/**
 * Address of the converted image, or the original address when it cannot be
 * converted (an image of another site, or a preview outside the browser).
 *
 * @param {string} sourceUrl address of the image, absolute or relative
 * @param {string} [origin] origin of the application; only for tests
 * @returns {string}
 */
export function monochromeImageUrl(sourceUrl, origin = currentOrigin()) {
    const source = String(sourceUrl ?? '').trim();

    if (source === '' || origin === '' || typeof route !== 'function') {
        return source;
    }

    const absolute = toAbsoluteUrl(source, origin);

    if (absolute === '' || !isOwnImage(absolute, origin)) {
        return source;
    }

    return route(MONOCHROME_IMAGE_ROUTE, { src: absolute });
}

/**
 * Whether the image is served by this application, the only ones it may
 * download and convert.
 *
 * @param {string} sourceUrl
 * @param {string} origin origin of the application
 * @returns {boolean}
 */
export function isOwnImage(sourceUrl, origin = currentOrigin()) {
    const source = String(sourceUrl ?? '').trim();

    // An empty address would resolve to the origin itself and look like an own
    // image, so it is answered before it becomes one.
    if (source === '' || origin === '') {
        return false;
    }

    const absolute = toAbsoluteUrl(source, origin);

    return absolute !== '' && new URL(absolute).origin === origin;
}

/** Origin of the page, or an empty string where there is no page (tests). */
function currentOrigin() {
    return typeof window === 'undefined' ? '' : window.location.origin;
}

/**
 * Address of the browser for a path saved in a template (`/storage/logo.png`),
 * because the server can only download an absolute one.
 *
 * @param {string} sourceUrl
 * @param {string} origin
 * @returns {string}
 */
function toAbsoluteUrl(sourceUrl, origin) {
    try {
        return new URL(String(sourceUrl ?? '').trim(), origin).href;
    } catch {
        return '';
    }
}
