<script setup>
import { computed } from 'vue';
import { CHAR_FONT_SIZE_MM, LINE_HEIGHT_MM, paperProfile } from '@/Support/printing/paperMetrics';
import TicketElementView from './TicketElementView.vue';

/**
 * The ticket as the printer will print it.
 *
 * The sheet is measured in millimetres, not in pixels: 58 mm paper holds 32
 * characters per line and 80 mm holds 48 because that is what the print head
 * does, so a text that looks cut here is cut on paper. Everything the thermal
 * printer adds by itself is here too —the brand footer and the blank lines fed
 * before the cut— because those millimetres are part of the ticket.
 */
const props = defineProps({
    elements: { type: Array, default: () => [] },
    paperWidth: { type: String, default: '80mm' },
    feedLines: { type: Number, default: 3 },
    /** Preview zoom: every millimetre of the paper is multiplied by it. */
    scale: { type: Number, default: 1.4 },
    /** Element highlighted in the editor. */
    selectedId: { type: String, default: null },
});

const emit = defineEmits(['select']);

const profile = computed(() => paperProfile(props.paperWidth));

const paperStyle = computed(() => ({
    width: `${profile.value.paperMm * props.scale}mm`,
    minHeight: `${110 * props.scale}mm`,
    paddingLeft: `${profile.value.sidePaddingMm * props.scale}mm`,
    paddingRight: `${profile.value.sidePaddingMm * props.scale}mm`,
    paddingTop: `${4 * props.scale}mm`,
    paddingBottom: `${4 * props.scale}mm`,
}));

/** Typography of the printer: font A at the paper scale. */
const textStyle = computed(() => ({
    fontFamily: "'Courier New', Courier, monospace",
    fontSize: `${CHAR_FONT_SIZE_MM * props.scale}mm`,
    lineHeight: `${LINE_HEIGHT_MM * props.scale}mm`,
}));

const feedHeight = computed(() => `${LINE_HEIGHT_MM * Math.max(0, Number(props.feedLines) || 0) * props.scale}mm`);
</script>

<template>
    <div class="ticket-paper relative mx-auto bg-white text-black" :style="paperStyle">
        <div v-for="element in elements" :key="element.id" class="ticket-row relative cursor-pointer rounded-sm"
            :class="selectedId === element.id
                ? 'outline outline-2 outline-offset-2 outline-accent-orange'
                : 'outline outline-1 outline-offset-2 outline-transparent hover:outline-dashed hover:outline-accent-orange/50'"
            @click="emit('select', element.id)">
            <div class="pointer-events-none">
                <TicketElementView :element="element" :profile="profile" :scale="scale" />
            </div>
        </div>

        <div v-if="elements.length === 0"
            class="flex flex-col items-center justify-center gap-2 rounded-md border border-dashed border-gray-300 px-3 py-8 text-center">
            <i class="pi pi-file-edit !text-lg text-gray-400" aria-hidden="true"></i>
            <p class="m-0 text-3xs font-bold uppercase tracking-widest text-gray-500">Plantilla vacía</p>
            <p class="m-0 text-3xs leading-relaxed text-gray-400">
                Agrega un elemento de texto para empezar a ver el ticket.
            </p>
        </div>

        <!-- The printer always closes the ticket with this centered line -->
        <div :style="textStyle" class="whitespace-pre text-center font-bold">** ezyventas.com **</div>

        <!-- Blank lines fed before the cut -->
        <div :style="{ height: feedHeight }" aria-hidden="true"></div>
    </div>
</template>

<style scoped>
/*
 * A freshly printed sheet: soft shadow, darker millimetres right under the tear
 * line and the tooth of the blade at the bottom edge, so the preview reads as
 * paper and not as a white box.
 */
.ticket-paper {
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.16),
        0 10px 20px -12px rgba(0, 0, 0, 0.4),
        0 22px 38px -26px rgba(0, 0, 0, 0.45);
}

.ticket-paper::after {
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    bottom: -6px;
    height: 7px;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M0 0h12L6 8z' fill='%23ffffff'/%3E%3C/svg%3E");
    background-repeat: repeat-x;
    background-size: 12px 8px;
    filter: drop-shadow(0 2px 1px rgba(0, 0, 0, 0.16));
}
</style>
