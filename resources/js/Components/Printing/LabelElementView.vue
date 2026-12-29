<script setup>
import { computed } from 'vue';
import {
    DEFAULT_QR_MAGNIFICATION,
    LABEL_BARCODE_MODULE_DOTS,
    MONOSPACE_ADVANCE_EM,
    labelImageWidthMm,
    tsplFont,
} from '@/Support/printing/labelMetrics';
import { resolvePreviewText, sampleRuns } from '@/Support/printing/sampleData';
import { barcodeFormatFor } from '@/Support/printing/symbolImages';
import { monochromeImageUrl } from '@/Support/printing/monochromeImage';
import PrintSymbol from './PrintSymbol.vue';
import SampleText from './SampleText.vue';

/**
 * Draws one label element the way the label printer prints it.
 *
 * Nothing here is decorative: a text is a single line of the cell of its TSPL
 * font (the printer never wraps it, so it is cut by the edge of the label), a
 * barcode is the real symbol with its 2 dot modules and a QR is the real matrix
 * with its `magnification`. Both are measured with the resolution of the
 * template, so a label at 300 dpi is drawn smaller than the same label at 203.
 *
 * The editor previews the label with the real data of the business and the
 * sample data of a product, painted so the merchant sees what changes on every
 * label.
 */
const props = defineProps({
    element: { type: Object, required: true },
    /** Label profile: millimetres, dots and resolution. */
    profile: { type: Object, required: true },
    /** Preview zoom: every millimetre of the label is multiplied by it. */
    scale: { type: Number, default: 4 },
    /** Real values of the business variables, keyed without braces. */
    values: { type: Object, default: () => ({}) },
});

const data = computed(() => props.element?.data ?? {});

/** Value shown on the label: the real data of the business or the sample one. */
const previewValue = computed(() => resolvePreviewText(data.value.value, props.values));

/** Runs of the text, with the sample values flagged so they are painted. */
const textRuns = computed(() => sampleRuns(data.value.value, props.values));

/**
 * The text is sized by the width of its cell, so the number of characters that
 * fit on the label is the real one; monospace glyphs advance 0.6 em.
 */
const textStyle = computed(() => {
    const cell = tsplFont(data.value.font_size);
    const characterMm =
        (cell.width * (Number(data.value.x_scale) || 1)) / props.profile.dotsPerMm / MONOSPACE_ADVANCE_EM;
    const lineMm = (cell.height * (Number(data.value.y_scale) || 1)) / props.profile.dotsPerMm;

    return {
        fontFamily: "'Courier New', Courier, monospace",
        fontSize: `${characterMm * props.scale}mm`,
        lineHeight: `${lineMm * props.scale}mm`,
    };
});

// A logo smaller than the chosen width keeps its own size: the rasterizer
// only shrinks images, it never enlarges them.
const imageWidth = computed(
    () => `${labelImageWidthMm(props.profile.widthMm, data.value.widthPercent) * props.scale}mm`,
);

/**
 * The image as the label shows it: white and black only, converted by the
 * server. The preview and the printer load the same PNG.
 */
const imageUrl = computed(() => monochromeImageUrl(data.value.url));

const qrModuleDots = computed(() => Number(data.value.magnification) || DEFAULT_QR_MAGNIFICATION);
</script>

<template>
    <!-- Text: one line, cut by the edge of the label as the printer does -->
    <span v-if="element.type === 'text'" class="block whitespace-pre" :style="textStyle"><SampleText :runs="textRuns" /></span>

    <!-- Codes: the real symbol at the size of the label -->
    <PrintSymbol v-else-if="element.type === 'barcode'" kind="barcode" :value="previewValue"
        :barcode-type="barcodeFormatFor(data.type)" :module-dots="LABEL_BARCODE_MODULE_DOTS"
        :height-dots="Number(data.height) || 50" :dots-per-mm="profile.dotsPerMm" :scale="scale" />

    <PrintSymbol v-else-if="element.type === 'qr'" kind="qr" :value="previewValue"
        :module-dots="qrModuleDots" :dots-per-mm="profile.dotsPerMm" :scale="scale" />

    <!-- Image: the printer shrinks it to the chosen width of the label -->
    <img v-else-if="data.url" :src="imageUrl" alt="" class="block h-auto" :style="{ maxWidth: imageWidth }" />

    <span v-else
        class="inline-flex items-center gap-1 rounded-sm border border-dashed border-gray-400 bg-gray-50 px-1 py-0.5 text-3xs text-gray-500">
        <i class="pi pi-image !text-3xs" aria-hidden="true"></i> Sin imagen
    </span>
</template>
