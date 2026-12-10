import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    DOCUMENT_DRAG_SNAP_PX,
    DOCUMENT_FONT_OPTIONS,
    MARGIN_PRESETS,
    MAX_DOCUMENT_SCALE,
    MIN_DOCUMENT_SCALE,
    ORIENTATION_OPTIONS,
    PAGE_SIZES,
    PAGE_SIZE_OPTIONS,
    PX_PER_MM,
    fitDocumentScale,
    lengthToMm,
    pageProfile,
    parseLengthToPx,
    printableArea,
    snapDocumentPx,
} from '../../../resources/js/Support/printing/documentMetrics.js';

describe('document metrics', () => {
    test('a millimetre is 96/25.4 CSS pixels', () => {
        assert.ok(Math.abs(PX_PER_MM - 3.7795) < 0.0001);
    });

    test('reads the lengths the margins are written in', () => {
        assert.ok(Math.abs(parseLengthToPx('1.5cm') - 56.6929) < 0.001);
        assert.ok(Math.abs(parseLengthToPx('10mm') - 37.7952) < 0.001);
        assert.equal(parseLengthToPx('20px'), 20);
        assert.equal(parseLengthToPx('1in'), 96);
        assert.ok(Math.abs(parseLengthToPx('12pt') - 16) < 0.001);
        assert.equal(parseLengthToPx(30), 30);
    });

    test('an unreadable margin returns the fallback instead of NaN', () => {
        assert.equal(parseLengthToPx('una pulgada', 42), 42);
        assert.equal(parseLengthToPx(null, 7), 7);
        assert.equal(parseLengthToPx('', 0), 0);
        assert.equal(lengthToMm('2cm'), 20);
    });

    test('describes letter and A4 sheets, rotating them when asked', () => {
        const letter = pageProfile({ pageSize: 'letter', orientation: 'portrait' });

        assert.equal(letter.label, 'Carta');
        assert.equal(letter.widthMm, 215.9);
        assert.equal(letter.heightMm, 279.4);
        assert.equal(letter.landscape, false);

        const landscape = pageProfile({ pageSize: 'letter', orientation: 'landscape' });

        assert.equal(landscape.widthMm, 279.4);
        assert.equal(landscape.heightMm, 215.9);
        assert.equal(landscape.landscape, true);
    });

    test('an unknown page size falls back to letter like the renderer', () => {
        const profile = pageProfile({ pageSize: 'legal' });

        assert.equal(profile.pageSize, PAGE_SIZES.letter.value);
        assert.equal(profile.widthMm, PAGE_SIZES.letter.widthMm);
    });

    test('the printable area is the sheet minus its margins', () => {
        const profile = pageProfile({ pageSize: 'a4' });
        const area = printableArea(profile, '1.5cm');

        assert.ok(Math.abs(area.marginMm - 15) < 0.001);
        assert.ok(Math.abs(area.widthMm - 180) < 0.001);
        assert.ok(Math.abs(area.heightMm - 267) < 0.001);
    });

    test('a margin bigger than the sheet never reports a negative area', () => {
        const profile = pageProfile({ pageSize: 'a4' });
        const area = printableArea(profile, '50cm');

        assert.equal(area.widthMm, 0);
        assert.equal(area.heightMm, 0);
    });

    test('the preview opens fitting the panel and never above 100 %', () => {
        const profile = pageProfile({ pageSize: 'letter' });

        assert.ok(Math.abs(fitDocumentScale(profile, 408) - 0.5) < 0.01);
        assert.equal(fitDocumentScale(profile, 2000), 1);
        assert.ok(fitDocumentScale(profile, 10) >= MIN_DOCUMENT_SCALE);
        assert.ok(MIN_DOCUMENT_SCALE < MAX_DOCUMENT_SCALE);
    });

    test('offers the sheets, orientations, margins and fonts of the print view', () => {
        assert.deepEqual(PAGE_SIZE_OPTIONS.map((option) => option.value), ['letter', 'a4']);
        assert.deepEqual(ORIENTATION_OPTIONS.map((option) => option.value), ['portrait', 'landscape']);
        assert.ok(MARGIN_PRESETS.some((preset) => preset.value === '1.5cm'));
        assert.ok(DOCUMENT_FONT_OPTIONS.some((font) => font.value === 'sans-serif'));
    });

    test('a dragged block snaps to whole pixels and stays on the paper', () => {
        assert.equal(DOCUMENT_DRAG_SNAP_PX, 1);
        assert.equal(snapDocumentPx(10.4), 10);
        assert.equal(snapDocumentPx(10.6), 11);
        assert.equal(snapDocumentPx(-25), 0);
        assert.equal(snapDocumentPx(900, 500), 500);
        assert.equal(snapDocumentPx(900, -10), 0);
    });

    test('an unreadable drag position lands on the origin instead of NaN', () => {
        assert.equal(snapDocumentPx(null), 0);
        assert.equal(snapDocumentPx('basura'), 0);
        assert.equal(snapDocumentPx(undefined, 500), 0);
    });
});
