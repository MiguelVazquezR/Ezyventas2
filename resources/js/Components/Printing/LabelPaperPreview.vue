<script setup>
import { computed, ref } from 'vue';
import { LABEL_DRAG_SNAP_MM, labelProfile, snapLabelMm } from '@/Support/printing/labelMetrics';
import { labelElementUsesSampleData } from '@/Support/printing/sampleData';
import LabelElementView from './LabelElementView.vue';

/**
 * The label as the label printer will print it.
 *
 * The sheet is measured in millimetres, not in pixels: the label declares its
 * width and height in millimetres and everything inside is placed with x/y in
 * millimetres, so an element that falls outside the paper is cut by the edge
 * —exactly what happens on the roll— and the merchant sees it here first.
 *
 * Blocks are also moved from here: dragging one writes its position back in
 * millimetres, snapped to the same half millimetre grid of the settings card,
 * so both ways of placing a block agree and nobody has to guess coordinates.
 */
const props = defineProps({
    elements: { type: Array, default: () => [] },
    /** `content.config` of the template: width, height, gap and dpi. */
    config: { type: Object, default: () => ({}) },
    /** Preview zoom: every millimetre of the label is multiplied by it. */
    scale: { type: Number, default: 1.2 },
    /** Element highlighted in the editor. */
    selectedId: { type: String, default: null },
    /** Real values of the variables of the branch, keyed without braces. */
    values: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['select', 'move']);

const paperRef = ref(null);

/** Element held by the pointer, so it rises above the rest while moving. */
const draggingId = ref(null);

/** Pointer maths of the drag in progress; not reactive on purpose. */
let drag = null;

const profile = computed(() => labelProfile(props.config));

/** What the editor resolved with the records of the branch. */
const preview = computed(() => ({ values: props.values }));

const paperStyle = computed(() => ({
    width: `${profile.value.widthMm * props.scale}mm`,
    height: `${profile.value.heightMm * props.scale}mm`,
}));

/** Position and rotation of an element, in millimetres on the label. */
const elementStyle = (element) => {
    const data = element?.data ?? {};

    return {
        left: `${(Number(data.x) || 0) * props.scale}mm`,
        top: `${(Number(data.y) || 0) * props.scale}mm`,
        transform: `rotate(${Number(data.rotation) || 0}deg)`,
        transformOrigin: 'top left',
    };
};

/**
 * Box of a block of the label.
 *
 * A block that prints example data —the name, the SKU or the code of a
 * product— is outlined in the violet of the sample data instead of the brand
 * orange, so the merchant reads at a glance what changes on every label.
 */
const elementBoxClass = (element) => {
    const sample = labelElementUsesSampleData(element, preview.value);

    return [
        draggingId.value === element.id ? 'z-30 cursor-grabbing' : 'z-10 cursor-grab',
        props.selectedId === element.id
            ? ['outline outline-2 outline-offset-1', sample ? 'outline-accent-purple' : 'outline-accent-orange']
            : sample
                ? 'outline outline-1 outline-dashed outline-offset-1 outline-accent-purple/40 hover:outline-accent-purple/70'
                : 'outline outline-1 outline-offset-1 outline-transparent hover:outline-dashed hover:outline-accent-orange/50',
    ];
};

/** Pixels of screen per millimetre of label at the current zoom. */
const pxPerMm = () => {
    const paper = paperRef.value;
    const width = paper?.getBoundingClientRect().width ?? 0;

    return width ? width / profile.value.widthMm : 0;
};

/**
 * Grabs a block. The grab point is kept in millimetres, so the block stays
 * under the exact spot the merchant held even if the panel scrolls meanwhile.
 */
const beginDrag = (event, element) => {
    emit('select', element.id, { scroll: false });

    if (event.pointerType === 'mouse' && event.button !== 0) {
        return;
    }

    const paper = paperRef.value;
    const ratio = pxPerMm();

    if (!paper || !ratio) {
        return;
    }

    const rect = paper.getBoundingClientRect();
    const data = element.data ?? {};

    drag = {
        id: element.id,
        pointerId: event.pointerId,
        startX: event.clientX,
        startY: event.clientY,
        moved: false,
        ratio,
        grabX: (event.clientX - rect.left) / ratio - (Number(data.x) || 0),
        grabY: (event.clientY - rect.top) / ratio - (Number(data.y) || 0),
    };

    draggingId.value = element.id;
    event.currentTarget.setPointerCapture?.(event.pointerId);
    event.preventDefault();
};

/** Drag in progress: the new position is reported in millimetres. */
const onDrag = (event) => {
    if (!drag || event.pointerId !== drag.pointerId) {
        return;
    }

    const paper = paperRef.value;

    if (!paper) {
        return;
    }

    if (Math.abs(event.clientX - drag.startX) > 2 || Math.abs(event.clientY - drag.startY) > 2) {
        drag.moved = true;
    }

    const rect = paper.getBoundingClientRect();
    const ratio = rect.width / profile.value.widthMm || drag.ratio;

    emit('move', {
        id: drag.id,
        x: snapLabelMm((event.clientX - rect.left) / ratio - drag.grabX, profile.value.widthMm),
        y: snapLabelMm((event.clientY - rect.top) / ratio - drag.grabY, profile.value.heightMm),
    });
};

const endDrag = (event) => {
    const current = drag;

    if (!current) {
        return;
    }

    drag = null;
    draggingId.value = null;

    if (event?.pointerId === current.pointerId) {
        try {
            event.currentTarget?.releasePointerCapture?.(event.pointerId);
        } catch {
            // The browser already released the pointer.
        }
    }

    // A plain click, not a drag, also brings the settings of the block into
    // view, which is where the merchant expects to land after selecting it.
    if (!current.moved && event?.type === 'pointerup') {
        emit('select', current.id);
    }
};

/** Arrow keys move the block; five millimetres at a time with shift. */
const nudge = (event, element) => {
    const step = event.shiftKey ? 5 : LABEL_DRAG_SNAP_MM;
    const deltas = {
        ArrowLeft: [-step, 0],
        ArrowRight: [step, 0],
        ArrowUp: [0, -step],
        ArrowDown: [0, step],
    };
    const delta = deltas[event.key];

    if (!delta) {
        return;
    }

    event.preventDefault();
    emit('select', element.id, { scroll: false });
    emit('move', {
        id: element.id,
        x: snapLabelMm((Number(element.data?.x) || 0) + delta[0], profile.value.widthMm),
        y: snapLabelMm((Number(element.data?.y) || 0) + delta[1], profile.value.heightMm),
    });
};
</script>

<template>
    <div ref="paperRef"
        class="label-paper relative shrink-0 touch-none select-none overflow-hidden bg-white text-black"
        :style="paperStyle">
        <div v-for="element in elements" :key="element.id" tabindex="0"
            class="label-element absolute min-h-2 min-w-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-orange"
            :class="elementBoxClass(element)" :style="elementStyle(element)" @pointerdown="beginDrag($event, element)"
            @pointermove="onDrag" @pointerup="endDrag" @pointercancel="endDrag"
            @keydown="nudge($event, element)" @click.stop>
            <div class="pointer-events-none">
                <LabelElementView :element="element" :profile="profile" :scale="scale" :values="values" />
            </div>
        </div>

        <div v-if="elements.length === 0"
            class="absolute inset-0 flex flex-col items-center justify-center gap-1.5 px-3 text-center">
            <i class="pi pi-tag !text-lg text-gray-400" aria-hidden="true"></i>
            <p class="m-0 text-3xs font-bold uppercase tracking-widest text-gray-500">Etiqueta vacía</p>
            <p class="m-0 text-3xs leading-relaxed text-gray-400">
                Agrega un texto o un código para empezar a ver la etiqueta.
            </p>
        </div>
    </div>
</template>

<style scoped>
/*
 * A freshly printed label: soft shadow and a slightly darker edge, so the
 * preview reads as a sticker and not as a white box.
 */
.label-paper {
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.16),
        0 10px 20px -12px rgba(0, 0, 0, 0.4),
        0 22px 38px -26px rgba(0, 0, 0, 0.45);
}
</style>
