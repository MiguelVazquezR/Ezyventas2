<script setup>
import { computed } from 'vue';
import {
    BARCODE_MODULE_DOTS,
    CHAR_FONT_SIZE_MM,
    DEFAULT_QR_MODULE_DOTS,
    LINE_HEIGHT_MM,
    separatorLine,
    wrapToWidth,
} from '@/Support/printing/paperMetrics';
import { buildSalesTableLines } from '@/Support/printing/salesTable';
import { SAMPLE_SALE_ITEMS, resolveSampleText } from '@/Support/printing/ticketSamples';
import { monochromeImageUrl } from '@/Support/printing/monochromeImage';
import PrintSymbol from './PrintSymbol.vue';

/**
 * Draws one template element the way the thermal printer prints it.
 *
 * Nothing here is decorative: the text is wrapped at the character limit of the
 * paper (a printer breaks mid-word, never by word), the separator is a real row
 * of dashes, the sales table is the fixed-width text the encoder builds and the
 * codes are the actual symbols at their real millimetres.
 */
const props = defineProps({
    element: { type: Object, required: true },
    /** Paper profile: characters per line and printable width. */
    profile: { type: Object, required: true },
    /** Preview zoom: every millimetre of the paper is multiplied by it. */
    scale: { type: Number, default: 1.4 },
});

const data = computed(() => props.element?.data ?? {});

const textStyle = computed(() => ({
    fontFamily: "'Courier New', Courier, monospace",
    fontSize: `${CHAR_FONT_SIZE_MM * props.scale}mm`,
    lineHeight: `${LINE_HEIGHT_MM * props.scale}mm`,
}));

const alignStyle = computed(() => ({
    textAlign: ['center', 'right'].includes(data.value.align) ? data.value.align : 'left',
}));

/** Lines of a text element, cut at the character limit of the paper. */
const textLines = computed(() => wrapToWidth(resolveSampleText(data.value.text), props.profile.chars));

const separator = computed(() => separatorLine(props.profile.chars));

const salesTableLines = computed(() => buildSalesTableLines(SAMPLE_SALE_ITEMS, props.profile.chars).lines);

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
            <div v-for="(line, index) in textLines" :key="index" class="whitespace-pre">{{ line }}</div>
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

        <!-- Sales table: fixed width text, exactly as the ticket carries it -->
        <div v-else-if="element.type === 'sales_table'" :style="[textStyle, alignStyle]">
            <div v-for="(line, index) in salesTableLines" :key="index" class="whitespace-pre"
                :class="line.bold ? 'font-bold' : ''">{{ line.text }}</div>
        </div>

        <!-- Codes: real symbols at the size of the paper -->
        <div v-else-if="element.type === 'barcode'" :style="alignStyle">
            <PrintSymbol kind="barcode" :value="resolveSampleText(data.value)" :barcode-type="data.type"
                :module-dots="BARCODE_MODULE_DOTS" :height-dots="Number(data.height) || 80" :scale="scale" />
        </div>

        <div v-else-if="element.type === 'qr'" :style="alignStyle">
            <PrintSymbol kind="qr" :value="resolveSampleText(data.value)" :module-dots="qrModuleDots"
                :scale="scale" />
        </div>
    </div>
</template>
