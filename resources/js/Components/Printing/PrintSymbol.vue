<script setup>
import { computed, ref, watch } from 'vue';
import { DOTS_PER_MM } from '@/Support/printing/paperMetrics';
import { renderSymbol } from '@/Support/printing/symbolImages';

/**
 * A barcode or QR code drawn at the size the printer will print it.
 *
 * The symbol comes from `zxing-wasm` (see symbolImages), so the preview is the
 * real code: a CODE128 of the folio, an EAN13 of the product, the QR of a link.
 * One module is `moduleDots` dots of the printer, and that is the only thing
 * that decides the millimetres shown on paper. `dotsPerMm` is the resolution of
 * the printer: a thermal ticket prints at 203 dpi (8 dots per millimetre) while
 * a label printer may run at 300.
 */
const props = defineProps({
    kind: { type: String, default: 'barcode' },
    value: { type: String, default: '' },
    barcodeType: { type: String, default: 'CODE128' },
    /** Dots per module: 2 for a linear code, the element `size` for a QR. */
    moduleDots: { type: Number, default: 2 },
    /** Height of a linear code in dots (`GS h`). */
    heightDots: { type: Number, default: 80 },
    /** Dots per millimetre of the printer. */
    dotsPerMm: { type: Number, default: DOTS_PER_MM },
    /** Preview zoom, applied to every millimetre. */
    scale: { type: Number, default: 1.4 },
});

const result = ref({ svg: null, modules: 0, error: null });
const isPending = ref(true);

// A slower request must never overwrite the answer of a newer one.
let requestId = 0;

const load = async () => {
    const id = ++requestId;
    isPending.value = true;

    const rendered = await renderSymbol({
        kind: props.kind,
        value: props.value,
        barcodeType: props.barcodeType,
    });

    if (id !== requestId) {
        return;
    }

    result.value = rendered;
    isPending.value = false;
};

watch(() => [props.kind, props.value, props.barcodeType], load, { immediate: true });

// Falls back to the smallest symbol of each kind while the code is being built.
const fallbackModules = computed(() => (props.kind === 'qr' ? 21 : 64));

const widthMm = computed(
    () => ((result.value.modules || fallbackModules.value) * props.moduleDots) / props.dotsPerMm,
);

const heightMm = computed(() =>
    props.kind === 'qr' ? widthMm.value : props.heightDots / props.dotsPerMm,
);


const boxStyle = computed(() => ({
    width: `${widthMm.value * props.scale}mm`,
    height: `${heightMm.value * props.scale}mm`,
}));
</script>

<template>
    <span class="inline-block align-top symbol-box" :style="boxStyle">
        <span v-if="isPending" class="block h-full w-full animate-pulse rounded-sm bg-gray-200 dark:bg-gray-700"
            aria-hidden="true"></span>

        <!-- eslint-disable-next-line vue/no-v-html -->
        <span v-else-if="result.svg" class="block h-full w-full" v-html="result.svg"></span>

        <span v-else
            class="flex h-full w-full items-center justify-center overflow-hidden rounded-sm border border-dashed border-gray-400 bg-gray-50 px-1 text-center text-3xs text-gray-500">
            {{ result.error }}
        </span>
    </span>
</template>

<style scoped>
.symbol-box :deep(svg) {
    display: block;
    width: 100%;
    height: 100%;
}
</style>
