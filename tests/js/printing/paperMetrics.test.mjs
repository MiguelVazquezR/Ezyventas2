import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    CHAR_WIDTH_MM,
    DEFAULT_PREVIEW_SCALE,
    DOTS_PER_MM,
    MAX_PREVIEW_SCALE,
    MIN_PREVIEW_SCALE,
    PAPER_PROFILES,
    PAPER_WIDTH_OPTIONS,
    ZOOM_STEP,
    dotsToMm,
    formatMm,
    paperProfile,
    salesTableColumns,
    separatorLine,
    truncateToWidth,
    wrapToWidth,
} from '../../../resources/js/Support/printing/paperMetrics.js';

describe('paper metrics', () => {
    test('the two rolls print the characters the encoder wraps at', () => {
        assert.equal(PAPER_PROFILES['80mm'].chars, 48);
        assert.equal(PAPER_PROFILES['58mm'].chars, 32);
    });

    test('every profile holds exactly its characters on the printable area', () => {
        Object.values(PAPER_PROFILES).forEach((profile) => {
            assert.equal(profile.printableMm, profile.paperMm - 2 * profile.sidePaddingMm);
            assert.equal(profile.chars * CHAR_WIDTH_MM, profile.printableMm);
            assert.equal(profile.dots / DOTS_PER_MM, profile.printableMm);
        });
    });

    test('an unknown width falls back to 80 mm, like the backend', () => {
        assert.equal(paperProfile('60mm').value, '80mm');
        assert.equal(paperProfile(undefined).value, '80mm');
        assert.equal(paperProfile('58mm').value, '58mm');
    });

    test('the picker shows both widths with their character count', () => {
        assert.deepEqual(
            PAPER_WIDTH_OPTIONS.map((option) => option.label),
            ['80 mm', '58 mm'],
        );
        assert.equal(PAPER_WIDTH_OPTIONS[0].description, '48 caracteres por línea');
        assert.equal(PAPER_WIDTH_OPTIONS[1].description, '32 caracteres por línea');
    });

    test('dots become millimetres at eight dots per millimetre', () => {
        assert.equal(dotsToMm(80), 10);
        assert.equal(dotsToMm(112), 14);
        assert.equal(dotsToMm(null), 0);
        assert.equal(dotsToMm('sin valor'), 0);
    });

    test('millimetres are shown with one decimal', () => {
        assert.equal(formatMm(28), '28.0 mm');
        assert.equal(formatMm(47.96), '48.0 mm');
        assert.equal(formatMm(0), '0.0 mm');
    });

    test('the separator is one dash per character of the line', () => {
        assert.equal(separatorLine(32).length, 32);
        assert.equal(separatorLine(48), '-'.repeat(48));
    });

    test('the sales table columns take the whole line', () => {
        [32, 48].forEach((chars) => {
            const columns = salesTableColumns(chars);

            assert.equal(columns.quantity + columns.name + columns.total, chars);
            assert.equal(columns.quantity, 5);
            assert.equal(columns.total, 10);
        });
    });

    test('a very narrow line still keeps room for the concept', () => {
        assert.equal(salesTableColumns(10).name, 6);
    });

    test('text wraps at the character limit, never at word boundaries', () => {
        assert.deepEqual(wrapToWidth('abcdefg', 3), ['abc', 'def', 'g']);
        assert.deepEqual(wrapToWidth('Coca-Cola 600 ml', 10), ['Coca-Cola ', '600 ml']);
        assert.deepEqual(wrapToWidth('dos\nrenglones', 20), ['dos', 'renglones']);
        assert.deepEqual(wrapToWidth('uno\n\ndos', 20), ['uno', '', 'dos']);
        assert.deepEqual(wrapToWidth('', 20), ['']);
        assert.deepEqual(wrapToWidth(null, 20), ['']);
    });

    test('a name that fits is kept and a long one is cut', () => {
        assert.equal(truncateToWidth('Pan Blanco', 17), 'Pan Blanco');
        assert.equal(truncateToWidth('Sabritas Original 45 g', 17), 'Sabritas Original');
        assert.equal(truncateToWidth('Sabritas', 0), '');
        assert.equal(truncateToWidth(null, 17), '');
    });

    test('every roll opens inside the zoom limits and lands on them exactly', () => {
        Object.values(PAPER_PROFILES).forEach((profile) => {
            const scale = DEFAULT_PREVIEW_SCALE[profile.value];

            assert.ok(scale >= MIN_PREVIEW_SCALE && scale <= MAX_PREVIEW_SCALE, profile.value);

            // The +/- buttons must be able to reach both limits without a
            // leftover fraction, otherwise the last click would do nothing.
            const wholeSteps = (value) => Math.abs(value - Math.round(value)) < 1e-9;

            assert.ok(wholeSteps((MAX_PREVIEW_SCALE - scale) / ZOOM_STEP), `${profile.value} max`);
            assert.ok(wholeSteps((scale - MIN_PREVIEW_SCALE) / ZOOM_STEP), `${profile.value} min`);
        });
    });
});
