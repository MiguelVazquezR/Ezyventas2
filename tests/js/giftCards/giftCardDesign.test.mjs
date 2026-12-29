import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    DEFAULT_GIFT_CARD_DESIGN,
    GIFT_CARD_COLOR_KEYS,
    GIFT_CARD_DESIGN_TYPE,
    GIFT_CARD_ORNAMENTS,
    GIFT_CARD_PALETTES,
    GIFT_CARD_PATTERNS,
    matchesGiftCardPalette,
    normalizeGiftCardDesign,
    withAlpha,
} from '../../../resources/js/Support/printing/giftCardDesign.js';

/** Design with the three colors of the sunset palette. */
const design = { ...DEFAULT_GIFT_CARD_DESIGN };

describe('design of the gift card', () => {
    test('a card without a design is painted with the defaults', () => {
        assert.deepEqual(normalizeGiftCardDesign(undefined), DEFAULT_GIFT_CARD_DESIGN);
        assert.deepEqual(normalizeGiftCardDesign(null), DEFAULT_GIFT_CARD_DESIGN);
        assert.deepEqual(normalizeGiftCardDesign({}), DEFAULT_GIFT_CARD_DESIGN);
    });

    test('the type of the template matches the one the API stores', () => {
        assert.equal(GIFT_CARD_DESIGN_TYPE, 'tarjeta_regalo');
    });

    test('a complete design survives the normalization untouched', () => {
        const design = {
            from: '#DB2777',
            to: '#F472B6',
            accent: '#FBCFE8',
            ornament: 'sparkles',
            pattern: 'gift_box',
        };

        assert.deepEqual(normalizeGiftCardDesign(design), design);
    });

    test('the colors are stored in upper case', () => {
        const normalized = normalizeGiftCardDesign({ from: '#db2777', to: '#f472b6', accent: '#fbcfe8' });

        assert.equal(normalized.from, '#DB2777');
        assert.equal(normalized.to, '#F472B6');
        assert.equal(normalized.accent, '#FBCFE8');
    });

    test('a color still missing its digits falls back to the default', () => {
        // The merchant is typing in the color field: the preview keeps painting
        // the card instead of going blank while the hex is half written.
        const normalized = normalizeGiftCardDesign({ from: '#DB2', to: 'naranja', accent: null });

        GIFT_CARD_COLOR_KEYS.forEach((key) => {
            assert.equal(normalized[key], DEFAULT_GIFT_CARD_DESIGN[key]);
        });
    });

    test('an unknown ornament or pattern falls back to the default', () => {
        const normalized = normalizeGiftCardDesign({ ornament: 'unicornio', pattern: 'arcoiris' });

        assert.equal(normalized.ornament, DEFAULT_GIFT_CARD_DESIGN.ornament);
        assert.equal(normalized.pattern, DEFAULT_GIFT_CARD_DESIGN.pattern);
    });

    test('the card can be left without ornament and without pattern', () => {
        const normalized = normalizeGiftCardDesign({ ornament: 'none', pattern: 'none' });

        assert.equal(normalized.ornament, 'none');
        assert.equal(normalized.pattern, 'none');
    });

    test('"none" is offered in both catalogues', () => {
        assert.ok(GIFT_CARD_ORNAMENTS.some((option) => option.value === 'none'));
        assert.ok(GIFT_CARD_PATTERNS.some((option) => option.value === 'none'));
    });

    test('every catalogue option has a sentence case label in Spanish', () => {
        [...GIFT_CARD_ORNAMENTS, ...GIFT_CARD_PATTERNS, ...GIFT_CARD_PALETTES].forEach((option) => {
            assert.ok(option.label.length > 0);
            assert.equal(option.label, option.label.charAt(0).toUpperCase() + option.label.slice(1));
        });
    });

    test('the default design belongs to the first palette', () => {
        assert.equal(matchesGiftCardPalette(DEFAULT_GIFT_CARD_DESIGN, GIFT_CARD_PALETTES[0]), true);
    });

    test('a palette only matches when its three colors are the ones on the card', () => {
        const berry = GIFT_CARD_PALETTES.find((palette) => palette.value === 'berry');

        assert.equal(matchesGiftCardPalette({ ...design, ...berry }, berry), true);
        assert.equal(matchesGiftCardPalette({ ...berry, accent: '#000000' }, berry), false);
    });

    test('a palette ignores the case of the colors', () => {
        const berry = GIFT_CARD_PALETTES.find((palette) => palette.value === 'berry');

        assert.equal(matchesGiftCardPalette({ from: '#db2777', to: '#f472b6', accent: '#fbcfe8' }, berry), true);
    });

    test('a color fades into a translucent layer', () => {
        assert.equal(withAlpha('#FE6A12', 0.25), 'rgba(254, 106, 18, 0.25)');
        assert.equal(withAlpha('#FFFFFF', 1), 'rgba(255, 255, 255, 1)');
    });

    test('a color that is not a hex fades into black instead of breaking the card', () => {
        assert.equal(withAlpha('#FE6', 0.5), 'rgba(0, 0, 0, 0.5)');
        assert.equal(withAlpha(undefined, 0.5), 'rgba(0, 0, 0, 0.5)');
    });
});
