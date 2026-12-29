import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    DEFAULT_LABEL_DPI,
    DEFAULT_LABEL_PREVIEW_SCALE,
    LABEL_BARCODE_MODULE_DOTS,
    LABEL_DPI_OPTIONS,
    LABEL_DRAG_SNAP_MM,
    LABEL_FONT_OPTIONS,
    LABEL_SIZE_PRESETS,
    LABEL_ZOOM_PRESETS,
    MAX_IMAGE_WIDTH_PERCENT,
    MAX_LABEL_SCALE,
    MIN_IMAGE_WIDTH_PERCENT,
    MIN_LABEL_SCALE,
    TSPL_FONTS,
    defaultLabelScale,
    dotsToLabelMm,
    formatLabelMm,
    labelCharsThatFit,
    labelDotsPerMm,
    labelImageWidthMm,
    labelImageWidthPercent,
    labelMmToDots,
    labelProfile,
    labelTextHeightMm,
    labelTextWidthMm,
    nextLabelScale,
    snapLabelMm,
    tsplFont,
} from '../../../resources/js/Support/printing/labelMetrics.js';

describe('label metrics', () => {
    test('one millimetre is dpi / 25.4 dots', () => {
        assert.equal(DEFAULT_LABEL_DPI, 203);
        assert.ok(Math.abs(labelDotsPerMm(203) - 7.9921) < 0.0001);
        assert.ok(Math.abs(labelDotsPerMm(300) - 11.811) < 0.0001);
    });

    test('an unknown resolution prints at 203 dpi like the encoder', () => {
        assert.equal(labelDotsPerMm(undefined), labelDotsPerMm(203));
        assert.equal(labelDotsPerMm(''), labelDotsPerMm(203));
    });

    test('millimetres and dots round trip', () => {
        assert.ok(Math.abs(labelMmToDots(50, 203) - 399.6) < 0.2);
        assert.ok(Math.abs(dotsToLabelMm(400, 203) - 50.05) < 0.01);
        assert.equal(dotsToLabelMm(0, 203), 0);
    });

    test('offers the three resolutions and a font for every index', () => {
        assert.deepEqual(LABEL_DPI_OPTIONS, [203, 300, 600]);
        assert.equal(LABEL_FONT_OPTIONS.length, 8);
        assert.equal(LABEL_FONT_OPTIONS[2].value, 3);
        assert.equal(tsplFont(3), TSPL_FONTS[3]);
        assert.equal(tsplFont(99), TSPL_FONTS[3]);
    });

    test('measures a text with the cell of its font', () => {
        // Font 3 is a 16 x 24 dot cell, so a character is 2 mm wide at 203 dpi.
        assert.ok(Math.abs(labelTextWidthMm('ABC', { fontSize: 3 }, 203) - 6) < 0.01);
        assert.ok(Math.abs(labelTextWidthMm('ABC', { fontSize: 3, xScale: 2 }, 203) - 12) < 0.02);
        assert.ok(Math.abs(labelTextHeightMm({ fontSize: 3 }, 203) - 3) < 0.01);
        assert.ok(Math.abs(labelTextHeightMm({ fontSize: 3, yScale: 2 }, 203) - 6) < 0.01);
    });

    test('counts the characters of a text that fit in the label', () => {
        assert.equal(labelCharsThatFit(50, { fontSize: 3 }, 203), 24);
        assert.equal(labelCharsThatFit(40, { fontSize: 3, xScale: 2 }, 203), 9);
        assert.equal(labelCharsThatFit(0, { fontSize: 3 }, 203), 1);
    });

    test('an image fills the share of the label the merchant chose', () => {
        assert.equal(MIN_IMAGE_WIDTH_PERCENT, 10);
        assert.equal(MAX_IMAGE_WIDTH_PERCENT, 100);
        assert.equal(labelImageWidthPercent(40), 40);
        assert.equal(labelImageWidthPercent(undefined), 100);
        assert.equal(labelImageWidthPercent(4), MIN_IMAGE_WIDTH_PERCENT);
        assert.equal(labelImageWidthPercent(250), MAX_IMAGE_WIDTH_PERCENT);
        assert.equal(labelImageWidthMm(50, 40), 20);
        assert.equal(labelImageWidthMm(50, undefined), 50);
        assert.equal(labelImageWidthMm(0, 40), 0);
    });

    test('a profile reports its millimetres and its dots', () => {
        const profile = labelProfile({ width: 50, height: 25, gap: 2, dpi: 203 });

        assert.equal(profile.widthMm, 50);
        assert.equal(profile.heightMm, 25);
        assert.equal(profile.gapMm, 2);
        assert.equal(profile.widthDots, 400);
        assert.equal(profile.heightDots, 200);
    });

    test('a profile without configuration falls back to the editor defaults', () => {
        const profile = labelProfile({});

        assert.equal(profile.dpi, 203);
        assert.equal(profile.widthMm, 50);
        assert.equal(profile.heightMm, 25);
        assert.equal(profile.gapMm, 0);
    });

    test('a barcode module is two dots wide', () => {
        assert.equal(LABEL_BARCODE_MODULE_DOTS, 2);
    });

    test('the preview opens at the real size of the label', () => {
        const profile = labelProfile({ width: 50, height: 25 });

        // A wide panel never zooms in on its own: the label stays at 120 %.
        assert.equal(defaultLabelScale(profile, 400), 1.2);
        assert.equal(defaultLabelScale(profile, 640), 1.2);
        assert.equal(defaultLabelScale(profile, 40), 0.8);
        assert.equal(DEFAULT_LABEL_PREVIEW_SCALE, 1.2);
        assert.ok(MIN_LABEL_SCALE < MAX_LABEL_SCALE);
    });

    test('the zoom buttons walk the presets', () => {
        assert.equal(nextLabelScale(1.2, 1), 1.5);
        assert.equal(nextLabelScale(1.2, -1), 1);
        assert.equal(nextLabelScale(12, 1), 16);
        assert.equal(nextLabelScale(0.5, -1), MIN_LABEL_SCALE);
        assert.equal(nextLabelScale(MAX_LABEL_SCALE, 1), MAX_LABEL_SCALE);
        assert.ok(LABEL_ZOOM_PRESETS.includes(1));
        assert.equal(LABEL_ZOOM_PRESETS.at(0), MIN_LABEL_SCALE);
        assert.equal(LABEL_ZOOM_PRESETS.at(-1), MAX_LABEL_SCALE);
    });

    test('dragging snaps to the grid and stays inside the label', () => {
        assert.equal(LABEL_DRAG_SNAP_MM, 0.5);
        assert.equal(snapLabelMm(12.24), 12);
        assert.equal(snapLabelMm(12.26), 12.5);
        assert.equal(snapLabelMm(-4), 0);
        assert.equal(snapLabelMm(80, 50), 50);
        assert.equal(snapLabelMm(12.26, 50), 12.5);
    });

    test('offers the label sizes the merchants buy', () => {
        assert.equal(LABEL_SIZE_PRESETS.length, 4);
        assert.ok(LABEL_SIZE_PRESETS.every((preset) => preset.width > 0 && preset.height > 0));
    });

    test('formats millimetres with one decimal', () => {
        assert.equal(formatLabelMm(20.04), '20.0 mm');
        assert.equal(formatLabelMm(undefined), '0.0 mm');
    });
});
