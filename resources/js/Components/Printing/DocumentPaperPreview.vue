<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { PX_PER_MM, pageProfile, parseLengthToPx } from '@/Support/printing/documentMetrics';
import { isAbsoluteElement } from '@/Pages/Template/Partials/documentElements';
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
 */
const props = defineProps({
    elements: { type: Array, default: () => [] },
    /** `content.config` of the template: page size, orientation, margins, font. */
    config: { type: Object, default: () => ({}) },
    /** Preview zoom: the whole sheet is scaled by it. */
    scale: { type: Number, default: 0.6 },
    /** Element highlighted in the editor. */
    selectedId: { type: String, default: null },
});

const emit = defineEmits(['select']);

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

const positionStyle = (element) => ({
    left: `${Number(element.data?.x) || 0}px`,
    top: `${Number(element.data?.y) || 0}px`,
});
</script>

<template>
    <div class="document-frame relative shrink-0" :style="frameStyle">
        <div ref="pageRef" class="document-page absolute left-0 top-0 origin-top-left bg-white text-black"
            :style="pageStyle">
            <!-- The layers start at the top left corner of the printable area, as in
                 the print view: the margins are already applied to the page. -->
            <div class="relative w-full">
                <!-- Layer 1: absolute blocks, behind the text like the print view -->
                <div class="absolute left-0 top-0 z-0 w-full">
                    <div v-for="element in absoluteElements" :key="element.id" class="absolute cursor-pointer"
                        :class="isSelected(element)
                            ? 'outline outline-2 outline-accent-orange'
                            : 'outline outline-1 outline-transparent hover:outline-dashed hover:outline-accent-orange/50'"
                        :style="positionStyle(element)" @click.stop="emit('select', element.id)">
                        <div class="pointer-events-none">
                            <DocumentElementView :element="element" />
                        </div>
                    </div>
                </div>

                <!-- Layer 2: flow blocks, on top of the paper -->
                <div class="relative z-10">
                    <div v-for="element in flowElements" :key="element.id" class="relative mb-2 cursor-pointer rounded-sm"
                        :class="isSelected(element)
                            ? 'outline outline-2 outline-offset-2 outline-accent-orange'
                            : 'outline outline-1 outline-offset-2 outline-transparent hover:outline-dashed hover:outline-accent-orange/50'"
                        @click.stop="emit('select', element.id)">
                        <div class="pointer-events-none">
                            <DocumentElementView :element="element" />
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
