<script setup>
import { computed } from 'vue';
import { CHAR_FONT_SIZE_MM, LINE_HEIGHT_MM, paperProfile } from '@/Support/printing/paperMetrics';
import { ticketElementUsesSampleData } from '@/Support/printing/sampleData';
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
    /** Rows of the sales table; the sample sale when nothing is given. */
    items: { type: Array, default: null },
    /** The document is real: its variables are already resolved. */
    live: { type: Boolean, default: false },
    /** Editable paper of the editor; a read only sheet of the print modal. */
    interactive: { type: Boolean, default: true },
    /** Shortest sheet drawn, so a short ticket is not a strip of paper. */
    minHeightMm: { type: Number, default: 110 },
    /** Real values of the variables, keyed without braces. */
    values: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['select']);

const profile = computed(() => paperProfile(props.paperWidth));

/** What the editor resolved with the records of the branch. */
const preview = computed(() => ({ values: props.values, items: props.items ?? [] }));

/**
 * Box of a block of the editable sheet.
 *
 * A block that prints example data —a variable the branch has no record for, a
 * products table without rows— is outlined in the violet of the sample data
 * instead of the brand orange, so the merchant reads at a glance what is still
 * an example and what is already his own data.
 */
const rowClass = (element) => {
    if (!props.interactive) {
        return [];
    }

    const sample = ticketElementUsesSampleData(element, preview.value);

    if (props.selectedId === element.id) {
        return [
            'cursor-pointer',
            'outline outline-2 outline-offset-2',
            sample ? 'outline-accent-purple' : 'outline-accent-orange',
        ];
    }

    return [
        'cursor-pointer',
        sample
            ? 'outline outline-1 outline-dashed outline-offset-2 outline-accent-purple/40 hover:outline-accent-purple/70'
            : 'outline outline-1 outline-offset-2 outline-transparent hover:outline-dashed hover:outline-accent-orange/50',
    ];
};

const paperStyle = computed(() => ({
    width: `${profile.value.paperMm * props.scale}mm`,
    minHeight: `${props.minHeightMm * props.scale}mm`,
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
    <div
        class="ticket-paper relative mx-auto bg-white text-black"
        :class="{ 'ticket-paper--embedded': !interactive }"
        :style="paperStyle"
    >
        <!-- Templates built by the server carry no id, so the row falls back to
             its position on the paper -->
        <div v-for="(element, index) in elements" :key="element.id ?? index" class="ticket-row relative rounded-sm"
            :class="rowClass(element)" @click="interactive && emit('select', element.id)">
            <div :class="{ 'pointer-events-none': interactive }">
                <TicketElementView
                    :element="element"
                    :profile="profile"
                    :scale="scale"
                    :items="items"
                    :live="live"
                    :values="values"
                />
            </div>
        </div>

        <div v-if="elements.length === 0 && interactive"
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

/*
 * The sheet of the print modal: it rests inside the paper of the printer
 * illustration, which already owns the shadow and the torn edge, so this sheet
 * neither repeats them nor paints a second tooth under the first one.
 */
.ticket-paper--embedded {
    box-shadow: none;
}

.ticket-paper--embedded::after {
    display: none;
}
</style>
