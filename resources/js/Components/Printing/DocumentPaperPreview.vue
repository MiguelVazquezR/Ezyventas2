<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    DOCUMENT_DRAG_SNAP_PX,
    PX_PER_MM,
    pageProfile,
    parseLengthToPx,
    printableArea,
    snapDocumentPx,
} from '@/Support/printing/documentMetrics';
import { columnItems, isAbsoluteElement } from '@/Pages/Template/Partials/documentElements';
import { documentElementUsesSampleData } from '@/Support/printing/sampleData';
import DocumentElementView from './DocumentElementView.vue';

/**
 * The document as the browser will print it.
 *
 * The sheet is a real one —letter or A4, with the margins of the template— and
 * it is drawn at 100 % before being scaled, so every pixel of the template
 * (an absolutely placed logo, a table, a paragraph) lands where the printer puts
 * it. The sheet grows when the content is longer than the page, because that is
 * exactly what happens on paper: the quote continues on a second sheet instead
 * of being cut.
 *
 * Images and figures are the blocks with an x/y, so they are the only ones that
 * can be dragged over the sheet: the rest of the document flows with the text.
 */
const props = defineProps({
    elements: { type: Array, default: () => [] },
    /** `content.config` of the template: page size, orientation, margins, font. */
    config: { type: Object, default: () => ({}) },
    /** Preview zoom: the whole sheet is scaled by it. */
    scale: { type: Number, default: 0.6 },
    /** Element highlighted in the editor. */
    selectedId: { type: String, default: null },
    /** Real values of the variables of the branch, keyed without braces. */
    values: { type: Object, default: () => ({}) },
    /** Rows of the concept table; the sample sale when the branch has none. */
    items: { type: Array, default: null },
});

const emit = defineEmits(['select', 'move']);

const profile = computed(() => pageProfile(props.config ?? {}));

const marginPx = computed(() => parseLengthToPx(props.config?.margins, 15 * PX_PER_MM));

const pageStyle = computed(() => ({
    width: `${profile.value.widthPx}px`,
    minHeight: `${profile.value.heightPx}px`,
    padding: `${marginPx.value}px`,
    fontFamily: props.config?.fontFamily || 'sans-serif',
    transform: `scale(${props.scale})`,
}));

/**
 * The scaled sheet does not report its own height —a CSS transform is a paint
 * operation—, so the space it takes in the panel is measured here.
 */
const pageRef = ref(null);

const pageHeight = ref(0);

let observer = null;

onMounted(() => {
    observer = new ResizeObserver((entries) => {
        pageHeight.value = entries[0]?.contentRect?.height ?? 0;
    });

    if (pageRef.value) {
        observer.observe(pageRef.value);
    }
});

onBeforeUnmount(() => observer?.disconnect());

const frameStyle = computed(() => ({
    width: `${profile.value.widthPx * props.scale}px`,
    height: `${Math.max(profile.value.heightPx, pageHeight.value) * props.scale}px`,
}));

const absoluteElements = computed(() => props.elements.filter(isAbsoluteElement));

const flowElements = computed(() => props.elements.filter((element) => !isAbsoluteElement(element)));

const isSelected = (element) => props.selectedId === element.id;

/** What the editor resolved with the records of the branch. */
const preview = computed(() => ({ values: props.values, items: props.items ?? [] }));

/** Whether the block prints example data: a variable with no record, the table. */
const printsSampleData = (element) =>
    documentElementUsesSampleData(element, preview.value, columnItems(element));

/**
 * Box of a floating block. A logo or a figure is part of the template, never
 * sample data, so it keeps the brand orange.
 */
const absoluteBoxClass = (element) => [
    draggingId.value === element.id ? 'z-30 cursor-grabbing' : 'z-10 cursor-grab',
    isSelected(element)
        ? ['outline outline-2', printsSampleData(element) ? 'outline-accent-purple' : 'outline-accent-orange']
        : 'outline outline-1 outline-transparent hover:outline-dashed hover:outline-accent-orange/50',
];

/**
 * Box of a block that flows with the text: violet when the block prints sample
 * data, so the merchant reads at a glance what changes on every document.
 */
const flowBoxClass = (element) => {
    const sample = printsSampleData(element);

    if (isSelected(element)) {
        return ['outline outline-2 outline-offset-2', sample ? 'outline-accent-purple' : 'outline-accent-orange'];
    }

    return sample
        ? 'outline outline-1 outline-dashed outline-offset-2 outline-accent-purple/40 hover:outline-accent-purple/70'
        : 'outline outline-1 outline-offset-2 outline-transparent hover:outline-dashed hover:outline-accent-orange/50';
};

const positionStyle = (element) => ({
    left: `${Number(element.data?.x) || 0}px`,
    top: `${Number(element.data?.y) || 0}px`,
});

/** Printable area of the first sheet, in CSS pixels at 100 %. */
const printable = computed(() => printableArea(profile.value, props.config?.margins));

/** The printable box the layers are drawn from; the drag is measured against it. */
const areaRef = ref(null);

/** Element being dragged, so the pointer keeps its grabbing cursor. */
const draggingId = ref(null);

/** Pointer gesture in progress; `null` while nothing is being held. */
let drag = null;

/**
 * Box a floating block is dragged inside: the width of the printable area and,
 * once the content grows past the first sheet, the whole laid out page.
 */
const dragBounds = () => ({
    width: areaRef.value?.offsetWidth || printable.value.widthPx,
    height: Math.max((pageRef.value?.offsetHeight ?? 0) - marginPx.value * 2, printable.value.heightPx),
});

/** Screen pixels per CSS pixel of the sheet, so the zoom never distorts a drag. */
const previewRatio = () => {
    const area = areaRef.value;
    const width = area?.offsetWidth ?? 0;

    return width > 0 ? area.getBoundingClientRect().width / width : 0;
};

/**
 * Grabs a floating block. The grab point is kept in sheet pixels, so the block
 * stays under the pointer instead of jumping to it.
 */
const beginDrag = (event, element) => {
    emit('select', element.id, { scroll: false });

    if (event.pointerType === 'mouse' && event.button !== 0) {
        return;
    }

    const area = areaRef.value;
    const ratio = previewRatio();

    if (!area || !ratio) {
        return;
    }

    const rect = area.getBoundingClientRect();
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

/** Position of the pointer inside the sheet, in CSS pixels. */
const pointerPosition = (event, gesture) => {
    const area = areaRef.value;

    if (!area) {
        return null;
    }

    const rect = area.getBoundingClientRect();
    const ratio = rect.width / (area.offsetWidth || 1) || gesture.ratio;
    const bounds = dragBounds();

    return {
        x: snapDocumentPx((event.clientX - rect.left) / ratio - gesture.grabX, bounds.width),
        y: snapDocumentPx((event.clientY - rect.top) / ratio - gesture.grabY, bounds.height),
    };
};

/** Follows the pointer with the grabbed block. */
const onDrag = (event) => {
    if (!drag || event.pointerId !== drag.pointerId) {
        return;
    }

    if (Math.abs(event.clientX - drag.startX) > 2 || Math.abs(event.clientY - drag.startY) > 2) {
        drag.moved = true;
    }

    const position = pointerPosition(event, drag);

    if (position) {
        emit('move', { id: drag.id, ...position });
    }
};

/** Ends the gesture: the last position is committed and the block is selected. */
const endDrag = (event) => {
    if (!drag || event.pointerId !== drag.pointerId) {
        return;
    }

    const gesture = drag;
    drag = null;
    draggingId.value = null;

    const position = gesture.moved ? pointerPosition(event, gesture) : null;

    if (position) {
        emit('move', { id: gesture.id, ...position });

        return;
    }

    // A plain click, not a drag, brings the settings of the block into view,
    // which is where the merchant expects to land after selecting it.
    emit('select', gesture.id);
};

/** Arrow keys move a floating block one pixel, ten with shift. */
const nudge = (event, element) => {
    const steps = {
        ArrowLeft: [-1, 0],
        ArrowRight: [1, 0],
        ArrowUp: [0, -1],
        ArrowDown: [0, 1],
    };
    const step = steps[event.key];

    if (!step) {
        return;
    }

    event.preventDefault();

    const distance = event.shiftKey ? DOCUMENT_DRAG_SNAP_PX * 10 : DOCUMENT_DRAG_SNAP_PX;
    const bounds = dragBounds();
    const data = element.data ?? {};

    emit('move', {
        id: element.id,
        x: snapDocumentPx((Number(data.x) || 0) + step[0] * distance, bounds.width),
        y: snapDocumentPx((Number(data.y) || 0) + step[1] * distance, bounds.height),
    });
};
</script>

<template>
    <div class="document-frame relative shrink-0" :style="frameStyle">
        <div ref="pageRef" class="document-page absolute left-0 top-0 origin-top-left bg-white text-black"
            :style="pageStyle">
            <!-- The layers start at the top left corner of the printable area, as in
                 the print view: the margins are already applied to the page. -->
            <div ref="areaRef" class="relative w-full">
                <!-- Layer 1: images and figures, behind the text like the print view.
                     They are the only blocks placed by x/y, so they are the only
                     ones that can be dragged over the sheet. -->
                <div class="absolute left-0 top-0 z-0 w-full">
                    <div v-for="element in absoluteElements" :key="element.id" tabindex="0"
                        class="absolute min-h-2 min-w-2 touch-none select-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-orange"
                        :class="absoluteBoxClass(element)"
                        :style="positionStyle(element)" @pointerdown="beginDrag($event, element)"
                        @pointermove="onDrag" @pointerup="endDrag" @pointercancel="endDrag"
                        @keydown="nudge($event, element)" @click.stop>
                        <div class="pointer-events-none">
                            <DocumentElementView :element="element" :values="values" :items="items" />
                        </div>
                    </div>
                </div>

                <!-- Layer 2: flow blocks, on top of the paper. The layer lets the
                     pointer through where there is no block, so a logo placed
                     behind the text can still be grabbed. -->
                <div class="pointer-events-none relative z-10">
                    <div v-for="element in flowElements" :key="element.id"
                        class="pointer-events-auto relative mb-2 cursor-pointer rounded-sm"
                        :class="flowBoxClass(element)" @click.stop="emit('select', element.id)">
                        <div class="pointer-events-none">
                            <DocumentElementView :element="element" :values="values" :items="items" />
                        </div>
                    </div>

                    <div v-if="elements.length === 0"
                        class="flex flex-col items-center justify-center gap-2 rounded-md border border-dashed border-gray-300 px-3 py-10 text-center">
                        <i class="pi pi-file-edit !text-lg text-gray-400" aria-hidden="true"></i>
                        <p class="m-0 text-3xs font-bold uppercase tracking-widest text-gray-500">Hoja vacía</p>
                        <p class="m-0 text-3xs leading-relaxed text-gray-400">
                            Agrega un texto para empezar a armar el documento.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
/*
 * A sheet on the desk: the shadow follows the scaled size of the paper, so the
 * preview reads as a document and not as a white box.
 */
.document-page {
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.12),
        0 12px 24px -14px rgba(0, 0, 0, 0.35),
        0 26px 44px -30px rgba(0, 0, 0, 0.4);
}
</style>
