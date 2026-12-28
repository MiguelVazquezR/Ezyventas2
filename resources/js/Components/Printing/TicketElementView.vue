<script setup>
import { computed } from 'vue';
import {
    BARCODE_MODULE_DOTS,
    CHAR_FONT_SIZE_MM,
    DEFAULT_QR_MODULE_DOTS,
    LINE_HEIGHT_MM,
    separatorLine,
    wrapRunsToWidth,
} from '@/Support/printing/paperMetrics';
import { buildSalesTableLines } from '@/Support/printing/salesTable';
import { SAMPLE_SALE_ITEMS } from '@/Support/printing/ticketSamples';
import {
    plainRuns,
    resolvePreviewText,
    SAMPLE_BLOCK_CLASS,
    sampleRuns,
} from '@/Support/printing/sampleData';
import { monochromeImageUrl } from '@/Support/printing/monochromeImage';
import PrintSymbol from './PrintSymbol.vue';
import SampleText from './SampleText.vue';

/**
 * Draws one template element the way the thermal printer prints it.
 *
 * Nothing here is decorative: the text is wrapped at the character limit of the
 * paper (a printer breaks mid-word, never by word), the separator is a real row
 * of dashes, the sales table is the fixed-width text the encoder builds and the
 * codes are the actual symbols at their real millimetres.
 *
 * In the preview of the editor the variables print with the records of the
 * branch —the latest sale, the latest product, the customer of the sale— and
 * what the branch has no record for prints with the sample data, painted so the
 * merchant sees what is still an example.
 */
const props = defineProps({
    element: { type: Object, required: true },
    /** Paper profile: characters per line and printable width. */
    profile: { type: Object, required: true },
    /** Preview zoom: every millimetre of the paper is multiplied by it. */
    scale: { type: Number, default: 1.4 },
    /** Rows of the sales table; the sample sale when nothing is given. */
    items: { type: Array, default: null },
    /**
     * Real document: the variables were already resolved by the server and the
     * items are the ones of the sale, so nothing is replaced by sample data.
     */
    live: { type: Boolean, default: false },
    /** Real values of the variables of the branch, keyed without braces. */
    values: { type: Object, default: () => ({}) },
});

const data = computed(() => props.element?.data ?? {});

/**
 * Text of a variable: the value of the document, or the real values of the
 * branch and the sample document in the preview of the editor.
 */
const resolveText = (text) => (props.live ? String(text ?? '') : resolvePreviewText(text, props.values));

/**
 * Variables of the template that this document cannot provide: the server
 * resolved the text without them and listed them here, so the sheet flags the
 * gap instead of showing an empty line that reads like a mistake.
 */
const missing = computed(() => (props.live && Array.isArray(data.value.missing) ? data.value.missing : []));

const hasMissing = computed(() => missing.value.length > 0);

const missingHint = computed(
    () => `Este documento no tiene: ${missing.value.map((key) => `{{${key}}}`).join(', ')}`,
);

const textStyle = computed(() => ({
    fontFamily: "'Courier New', Courier, monospace",
    fontSize: `${CHAR_FONT_SIZE_MM * props.scale}mm`,
    lineHeight: `${LINE_HEIGHT_MM * props.scale}mm`,
}));

const alignStyle = computed(() => ({
    textAlign: ['center', 'right'].includes(data.value.align) ? data.value.align : 'left',
}));

/**
 * Lines of a text element, cut at the character limit of the paper. Each line
 * comes as runs so the sample values can be painted where they land.
 */
const textLines = computed(() => wrapRunsToWidth(
    props.live ? plainRuns(data.value.text) : sampleRuns(data.value.text, props.values),
    props.profile.chars,
));

const separator = computed(() => separatorLine(props.profile.chars));

/**
 * Rows of the sales table: the ones of the document and, in the editor, the
 * ones the server read from the branch. The sample sale only draws when there
 * is nothing else, and then the block is marked as example data.
 */
const tableItems = computed(() => {
    if (props.items?.length) {
        return props.items;
    }

    return props.live ? [] : SAMPLE_SALE_ITEMS;
});

/** The sample sale of the editor reads as example data, so the block is marked. */
const salesTableIsSample = computed(() => !props.live && !props.items?.length);

const salesTableLines = computed(() => buildSalesTableLines(tableItems.value, props.profile.chars).lines);

const qrModuleDots = computed(() => Number(data.value.size) || DEFAULT_QR_MODULE_DOTS);

const hasImage = computed(() => Boolean(data.value.url));

/**
 * The image as the paper shows it: white and black only, converted by the
 * server. The preview and the printer load the same PNG, so the orange letter
 * of a logo is a black line in both.
 */
const imageUrl = computed(() => monochromeImageUrl(data.value.url));

/** Size of the image as a percentage of the paper, as the encoder caps it. */
const imageWidthPercent = computed(() => {
    const percent = Number(data.value.widthPercent);

    return Number.isFinite(percent) && percent > 0 ? Math.min(100, percent) : 100;
});

// A logo smaller than the chosen width keeps its own size: the encoder only
// shrinks images, it never enlarges them.
const imageStyle = computed(() => ({
    maxWidth: `${props.profile.printableMm * (imageWidthPercent.value / 100) * props.scale}mm`,
    height: 'auto',
}));
</script>

<template>
    <div class="w-full">
        <!-- Text: the lines were already cut at the width of the paper -->
        <div v-if="element.type === 'text'" :style="[textStyle, alignStyle]">
            <div v-for="(line, index) in textLines" :key="index" class="whitespace-pre"><SampleText :runs="line" /></div>
        </div>

        <!-- Separator: the same row of dashes the printer types out -->
        <div v-else-if="element.type === 'separator'" :style="textStyle" class="overflow-hidden whitespace-pre">
            {{ separator }}
        </div>

        <!-- Blank line: the paper advances one row -->
        <div v-else-if="element.type === 'line_break'" :style="{ height: `${LINE_HEIGHT_MM * scale}mm` }"></div>

        <!-- Image: the printer centers it and fits it to the paper -->
        <div v-else-if="['image', 'local_image'].includes(element.type)" class="text-center">
            <img v-if="hasImage" :src="imageUrl" alt="" class="mx-auto inline-block" :style="imageStyle" />
            <span v-else
                class="inline-flex items-center gap-1 rounded-sm border border-dashed border-gray-400 bg-gray-50 px-2 py-1 text-3xs text-gray-500">
                <i class="pi pi-image !text-3xs" aria-hidden="true"></i> Sin imagen
            </span>
        </div>

        <!-- Sales table: fixed width text, exactly as the ticket carries it. In the
             editor it draws the rows of the branch; without rows it draws the sample
             sale and the whole block is marked. -->
        <div v-else-if="element.type === 'sales_table'" :style="[textStyle, alignStyle]"
            :class="salesTableIsSample ? SAMPLE_BLOCK_CLASS : ''">
            <div v-for="(line, index) in salesTableLines" :key="index" class="whitespace-pre"
                :class="line.bold ? 'font-bold' : ''">{{ line.text }}</div>
        </div>

        <!-- Codes: real symbols at the size of the paper. A symbol whose content
             the document does not carry is never drawn: it would encode nothing. -->
        <div v-else-if="element.type === 'barcode' && !hasMissing" :style="alignStyle">
            <PrintSymbol kind="barcode" :value="resolveText(data.value)" :barcode-type="data.type"
                :module-dots="BARCODE_MODULE_DOTS" :height-dots="Number(data.height) || 80" :scale="scale" />
        </div>

        <div v-else-if="element.type === 'qr' && !hasMissing" :style="alignStyle">
            <PrintSymbol kind="qr" :value="resolveText(data.value)" :module-dots="qrModuleDots"
                :scale="scale" />
        </div>

        <!-- The template asks for data this document does not have -->
        <div v-if="hasMissing" :style="alignStyle" class="mt-0.5">
            <span
                v-tooltip.top="missingHint"
                class="inline-flex items-center gap-1 rounded-sm border border-red-200 bg-red-50 px-1.5 py-0.5 text-3xs font-bold text-red-600"
            >
                <i class="pi pi-exclamation-triangle !text-3xs" aria-hidden="true" />
                No se tiene esta información
            </span>
        </div>
    </div>
</template>
