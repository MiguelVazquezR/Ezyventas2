import test, { afterEach, describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    MONOCHROME_IMAGE_ROUTE,
    isOwnImage,
    monochromeImageUrl,
} from '../../../resources/js/Support/printing/monochromeImage.js';

const ORIGIN = 'https://ezyventas.test';

/** Ziggy, as the browser finds it: a global that builds the address. */
function stubRoute() {
    globalThis.route = (name, parameters = {}) =>
        `${ORIGIN}/${String(name).replaceAll('.', '/')}?src=${encodeURIComponent(parameters.src)}`;
}

afterEach(() => {
    delete globalThis.route;
});

describe('monochrome image address', () => {
    test('only the images of the application can be converted', () => {
        assert.equal(isOwnImage('/storage/logo.png', ORIGIN), true);
        assert.equal(isOwnImage('https://ezyventas.test/storage/logo.png', ORIGIN), true);
        assert.equal(isOwnImage('https://otro-sitio.test/logo.png', ORIGIN), false);
        assert.equal(isOwnImage('', ORIGIN), false);
        assert.equal(isOwnImage('/storage/logo.png', ''), false);
    });

    test('builds the address of the converted image from a saved path', () => {
        stubRoute();

        assert.equal(
            monochromeImageUrl('/storage/logo.png', ORIGIN),
            `${ORIGIN}/print/images/monochrome?src=${encodeURIComponent(`${ORIGIN}/storage/logo.png`)}`,
        );
    });

    test('the server receives an absolute address, never a path', () => {
        stubRoute();

        // The conversion downloads the file, so a path would say nothing.
        assert.ok(monochromeImageUrl('/storage/logo.png', ORIGIN).includes('src=https%3A%2F%2F'));
    });

    test('an image of another site keeps the address it was saved with', () => {
        stubRoute();

        const url = 'https://otro-sitio.test/logo.png';

        assert.equal(monochromeImageUrl(url, ORIGIN), url);
    });

    test('a template without an image asks for nothing', () => {
        stubRoute();

        assert.equal(monochromeImageUrl('', ORIGIN), '');
        assert.equal(monochromeImageUrl(null, ORIGIN), '');
        assert.equal(monochromeImageUrl('   ', ORIGIN), '');
    });

    test('outside the browser the address is left as it is', () => {
        // No page means no origin to compare with, so nothing is converted: the
        // paper previews run inside the browser, where Ziggy is present.
        assert.equal(monochromeImageUrl('/storage/logo.png', ''), '/storage/logo.png');
    });

    test('without the route helper the preview still shows the original image', () => {
        // Ziggy is loaded by the page; a preview rendered before it exists must
        // not break the ticket.
        assert.equal(monochromeImageUrl('/storage/logo.png', ORIGIN), '/storage/logo.png');
    });

    test('names the route of the server that converts the image', () => {
        assert.equal(MONOCHROME_IMAGE_ROUTE, 'print.images.monochrome');
    });
});
