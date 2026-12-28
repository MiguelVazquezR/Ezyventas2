<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { v4 as uuidv4 } from 'uuid';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import DocumentPaperPreview from '@/Components/Printing/DocumentPaperPreview.vue';
import SampleDataTag from '@/Components/Printing/SampleDataTag.vue';
import {
    DOCUMENT_ZOOM_STEP,
    fitDocumentScale,
    MAX_DOCUMENT_SCALE,
    MIN_DOCUMENT_SCALE,
    pageProfile,
    printableArea,
} from '@/Support/printing/documentMetrics';
import TemplateIdentityCard from './Partials/TemplateIdentityCard.vue';
import TemplateTypeSwitcher from './Partials/TemplateTypeSwitcher.vue';
import DocumentPageCard from './Partials/DocumentPageCard.vue';
import ElementsCard from './Partials/ElementsCard.vue';
import DocumentElementSettings from './Partials/DocumentElementSettings.vue';
import {
    DOCUMENT_ELEMENT_TYPES,
    columnItems,
    createDocumentElement,
    elementLabel,
    elementSummary,
    isAbsoluteElement,
    normalizeDocumentElement,
} from './Partials/documentElements';
import { documentElementUsesSampleData } from '@/Support/printing/sampleData';

/**
 * Editor of a quote or a service receipt template.
 *
 * The document is printed by the browser on a real sheet, so the preview is
 * that sheet: letter or A4, with the margins of the template and the same two
 * layers the print view renders (floating blocks behind, the text on top), at a
 * zoom the merchant can change. The data is the latest document of the branch,
 * so a block full of variables still shows what the customer will read.
 */
const props = defineProps({
    branches: { type: Array, default: () => [] },
    templateImages: { type: Array, default: () => [] },
    templateLimit: { type: Number, default: -1 },
    templateUsage: { type: Number, default: 0 },
    customFieldDefinitions: { type: Array, default: () => [] },
    printTemplate: { type: Object, default: null },
    templateType: { type: String, default: 'cotizacion' },
    /** Real values and table rows resolved with the records of the branch. */
    previewData: { type: Object, default: () => ({ values: {}, items: [] }) },
});

const isEditing = computed(() => Boolean(props.printTemplate));

/** Real values of the variables, keyed without braces. */
const previewValues = computed(() => props.previewData?.values ?? {});

/** Rows the concept table draws, read from the branch. */
const previewItems = computed(() => props.previewData?.items ?? []);

/** Type of the template being edited or created. */
const documentType = computed(() => props.printTemplate?.type ?? props.templateType ?? 'cotizacion');

const isServiceReceipt = computed(() => documentType.value === 'recibo_servicio');

const documentKind = computed(() => (isServiceReceipt.value ? 'recibo de servicio' : 'cotización'));

const documentKindPlural = computed(() => (isServiceReceipt.value ? 'recibos de servicio' : 'cotizaciones'));

const pageTitle = computed(
    () => `${isEditing.value ? 'Editar' : 'Nueva'} plantilla de ${documentKind.value}`,
);

const limitReached = computed(() => {
    if (isEditing.value || props.templateLimit === -1) {
        return false;
    }

    return props.templateUsage >= props.templateLimit;
});

const form = useForm({
    name: '',
    type: documentType.value,
    context_types: [isServiceReceipt.value ? 'service_order' : 'quote'],
    is_default: false,
    branch_ids: [],
    content: {
        config: {
            pageSize: 'letter',
            orientation: 'portrait',
            margins: '1.5cm',
            primaryColor: '#3B82F6',
            fontFamily: 'sans-serif',
        },
        elements: [],
    },
});

// Templates saved before the ids existed get one, so the list can key on them.
if (props.printTemplate) {
    form.name = props.printTemplate.name;
    form.type = props.printTemplate.type ?? documentType.value;
    // Templates saved before the list existed keep their single context.
    form.context_types = props.printTemplate.context_types?.length
        ? [...props.printTemplate.context_types]
        : [props.printTemplate.context_type ?? (isServiceReceipt.value ? 'service_order' : 'quote')];
    form.is_default = Boolean(props.printTemplate.is_default);
    form.branch_ids = (props.printTemplate.branches ?? []).map((branch) => branch.id);
    form.content.config = { ...form.content.config, ...(props.printTemplate.content?.config ?? {}) };
    // Stored blocks are read with the current catalog, so a template saved with
    // the old two-column block opens as a block of columns with its columns.
    form.content.elements = (props.printTemplate.content?.elements ?? [])
        .map((element) => normalizeDocumentElement({ ...element, id: element.id || uuidv4() }));

    form.defaults();
}

const localImages = ref([...props.templateImages]);

const profile = computed(() => pageProfile(form.content.config));

const area = computed(() => printableArea(profile.value, form.content.config.margins));

const templateModule = computed(() => (isServiceReceipt.value ? 'service_orders' : 'cotizacion'));

// --- Preview zoom ------------------------------------------------------------

const previewPanelRef = ref(null);

const previewScale = ref(0.6);

/** Fits the sheet in the panel, so a full page opens readable without scrolling. */
const fitToPanel = () => {
    const width = previewPanelRef.value?.clientWidth ?? 640;

    previewScale.value = fitDocumentScale(profile.value, Math.max(width - 48, 240));
};

onMounted(() => {
    nextTick(fitToPanel);
    window.addEventListener('resize', fitToPanel);
});

onUnmounted(() => window.removeEventListener('resize', fitToPanel));

// A horizontal sheet needs a smaller zoom than a vertical one to fit.
watch(
    () => [form.content.config.pageSize, form.content.config.orientation],
    () => nextTick(fitToPanel),
);

const zoomPercent = computed(() => Math.round(previewScale.value * 100));

const zoomIn = () => {
    previewScale.value = Math.min(
        MAX_DOCUMENT_SCALE,
        Number((previewScale.value + DOCUMENT_ZOOM_STEP).toFixed(2)),
    );
};

const zoomOut = () => {
    previewScale.value = Math.max(
        MIN_DOCUMENT_SCALE,
        Number((previewScale.value - DOCUMENT_ZOOM_STEP).toFixed(2)),
    );
};

const resetZoom = () => nextTick(fitToPanel);

/** Everything the sheet declares, in the units the browser prints. */
const sheetSummary = computed(
    () =>
        `${profile.value.label} · ${profile.value.widthMm} × ${profile.value.heightMm} mm · ` +
        `${area.value.widthMm.toFixed(1)} × ${area.value.heightMm.toFixed(1)} mm útiles`,
);

// --- Elements ----------------------------------------------------------------

const selectedElementId = ref(null);

const settingsAnchor = ref(null);

const selectedElement = computed(
    () => form.content.elements.find((element) => element.id === selectedElementId.value) ?? null,
);

/**
 * Selects a block and brings its settings into view only when they are off
 * screen, so clicking the sheet never moves the page under the pointer. Dragging
 * a floating block passes `{ scroll: false }`: the panel must stay still while
 * the pointer holds the block.
 */
const selectElement = (id, options = {}) => {
    selectedElementId.value = id;

    if (options.scroll === false) {
        return;
    }

    nextTick(() => {
        const anchor = settingsAnchor.value;

        if (!anchor) {
            return;
        }

        const { top, bottom } = anchor.getBoundingClientRect();

        if (top < 64 || bottom > window.innerHeight) {
            anchor.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
};

/**
 * Moves a floating block to the position the sheet reports while it is dragged.
 * Only images and figures carry an x/y, so they are the only ones that move.
 */
const positionElement = ({ id, x, y }) => {
    const element = form.content.elements.find((item) => item.id === id);

    if (!element || !isAbsoluteElement(element)) {
        return;
    }

    element.data = { ...element.data, x, y };
};

/** Floating blocks land slightly apart, one per logo already on the sheet. */
const nextAbsoluteIndex = () => form.content.elements.filter(isAbsoluteElement).length;

const addElement = (type) => {
    const element = createDocumentElement(type, { absoluteIndex: nextAbsoluteIndex() });
    form.content.elements.push(element);
    selectElement(element.id);
};

const insertElement = (targetId, position, type) => {
    const element = createDocumentElement(type, { absoluteIndex: nextAbsoluteIndex() });
    const index = form.content.elements.findIndex((item) => item.id === targetId);
    const at = index === -1 ? form.content.elements.length : position === 'before' ? index : index + 1;

    form.content.elements.splice(at, 0, element);
    selectElement(element.id);
};

const removeElement = (id) => {
    form.content.elements = form.content.elements.filter((element) => element.id !== id);

    if (selectedElementId.value === id) {
        selectedElementId.value = null;
    }
};

/** The order of the list is the order the page follows, so moving a row moves the block. */
const moveElement = (id, direction) => {
    const index = form.content.elements.findIndex((element) => element.id === id);
    const target = index + direction;

    if (index === -1 || target < 0 || target >= form.content.elements.length) {
        return;
    }

    const [element] = form.content.elements.splice(index, 1);
    form.content.elements.splice(target, 0, element);
};

/** What the preview resolved with the records of the branch. */
const preview = computed(() => ({ values: previewValues.value, items: previewItems.value }));

/** Whether a block of the sheet still prints example data. */
const hasSampleData = computed(() =>
    form.content.elements.some((element) =>
        documentElementUsesSampleData(element, preview.value, columnItems(element)),
    ),
);

const describeElement = (element) => ({
    title: elementLabel(element),
    summary: elementSummary(element, previewValues.value),
});

const handleUploaded = (image) => localImages.value.unshift(image);

// --- Save --------------------------------------------------------------------

const submit = () => {
    if (isEditing.value) {
        form.put(route('print-templates.update', props.printTemplate.id));

        return;
    }

    form.post(route('print-templates.store'));
};

const cancel = () => router.visit(route('print-templates.index'));
</script>

<template>
    <Head :title="pageTitle" />
    <AppLayout>
        <div v-if="limitReached"
            class="mx-auto mt-6 max-w-2xl rounded-3xl border border-gray-200 bg-white p-8 text-center dark:border-[#3a3a3a] dark:bg-[#232323]">
            <div class="mb-5 flex justify-center">
                <div class="flex size-20 items-center justify-center rounded-full bg-gray-100 dark:bg-[#1a1a1a]">
                    <i class="pi pi-lock !text-4xl text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                </div>
            </div>

            <h1 class="m-0 text-xl font-semibold text-gray-900 dark:text-white">Límite de plantillas alcanzado</h1>
            <p class="mx-auto mt-2 mb-6 max-w-md text-sm text-gray-600 dark:text-gray-400">
                Tu plan actual ya no permite más plantillas. Mejora tu suscripción para seguir personalizando tus
                {{ documentKindPlural }}.
            </p>

            <div class="flex flex-col justify-center gap-3 sm:flex-row">
                <Link :href="route('subscription.manage')">
                    <Button label="Mejorar suscripción" icon="pi pi-arrow-up" />
                </Link>
                <Link :href="route('print-templates.index')">
                    <Button label="Volver a las plantillas" icon="pi pi-arrow-left" severity="secondary" outlined />
                </Link>
            </div>
        </div>

        <template v-else>
            <FormActionBar :title="pageTitle" :dirty="form.isDirty" :processing="form.processing"
                submit-label="Guardar plantilla" max-width-class="max-w-7xl" @submit="submit" @cancel="cancel" />

            <form class="mx-auto grid max-w-7xl grid-cols-1 gap-4 pb-12 lg:grid-cols-12" @submit.prevent="submit">
                <div class="flex flex-col gap-4 lg:col-span-5">
                    <Message v-if="form.errors.limit" severity="error" variant="simple" size="small">
                        {{ form.errors.limit }}
                    </Message>

                    <TemplateTypeSwitcher v-if="!isEditing" :model-value="form.type" />

                    <TemplateIdentityCard :form="form" :branches="branches" :show-context="false" :allow-auto="false"
                        name-placeholder="Ej: Cotización de mostrador"
                        description="Con un nombre y las sucursales ya puedes guardarla." />

                    <DocumentPageCard :config="form.content.config" :profile="profile" />

                    <ElementsCard :types="DOCUMENT_ELEMENT_TYPES" :elements="form.content.elements"
                        :selected-id="selectedElementId" title="Contenido del documento"
                        description="Cada bloque se imprime en el orden de esta lista."
                        :empty-text="`El documento está vacío. Agrega un bloque para empezar a armar la ${documentKind}.`"
                        :describe="describeElement" @add="addElement" @select="selectElement"
                        @remove="removeElement" @move="moveElement" @insert="insertElement" />

                    <div ref="settingsAnchor">
                        <DocumentElementSettings v-if="selectedElement" :element="selectedElement"
                            :media="localImages" :custom-field-definitions="customFieldDefinitions"
                            :template-module="templateModule" :area="area" @remove="removeElement"
                            @move="moveElement" @uploaded="handleUploaded" />
                    </div>
                </div>


                <div class="lg:col-span-7">
                    <div class="lg:sticky lg:top-20">
                        <section
                            class="flex flex-col gap-3 rounded-3xl border border-gray-200 bg-white p-4 dark:border-[#3a3a3a] dark:bg-[#232323]">
                            <header class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="m-0 text-base font-semibold text-gray-900 dark:text-white">Vista previa</h2>
                                        <SampleDataTag v-if="hasSampleData" />
                                    </div>
                                    <p class="m-0 mt-1 text-xs text-gray-500 dark:text-gray-400">{{ sheetSummary }}</p>
                                </div>

                                <div class="flex shrink-0 items-center">
                                    <Button type="button" icon="pi pi-minus" text rounded size="small"
                                        severity="secondary" aria-label="Alejar" v-tooltip.top="'Alejar'"
                                        :disabled="previewScale <= MIN_DOCUMENT_SCALE" @click="zoomOut" />
                                    <span
                                        class="w-12 text-center text-xs font-medium tabular-nums text-gray-600 dark:text-gray-400">
                                        {{ zoomPercent }}%
                                    </span>
                                    <Button type="button" icon="pi pi-plus" text rounded size="small"
                                        severity="secondary" aria-label="Acercar" v-tooltip.top="'Acercar'"
                                        :disabled="previewScale >= MAX_DOCUMENT_SCALE" @click="zoomIn" />
                                    <Button type="button" icon="pi pi-refresh" text rounded size="small"
                                        severity="secondary" aria-label="Ajustar a la pantalla"
                                        v-tooltip.top="'Ajustar a la pantalla'" @click="resetZoom" />
                                </div>
                            </header>

                            <div ref="previewPanelRef"
                                class="max-h-[calc(100vh-14rem)] overflow-auto rounded-2xl bg-gray-100 p-4 dark:bg-[#1a1a1a]">
                                <div class="flex justify-center">
                                    <DocumentPaperPreview :elements="form.content.elements"
                                        :config="form.content.config" :scale="previewScale"
                                        :selected-id="selectedElementId" :values="previewValues" :items="previewItems"
                                        @select="selectElement" @move="positionElement" />
                                </div>
                            </div>

                            <p class="m-0 flex items-start gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-arrows-alt mt-0.5 !text-2xs" aria-hidden="true"></i>
                                Arrastra una imagen o una figura sobre la hoja para moverla; con las flechas del
                                teclado avanza 1 px y con shift, 10 px.
                            </p>

                            <p class="m-0 text-xs text-gray-500 dark:text-gray-400">
                                La vista previa usa el último registro de tu sucursal: la última {{ documentKind }} y su
                                cliente. Lo marcado en morado es un dato de ejemplo, porque tu sucursal todavía no tiene
                                registros de ese dato.
                            </p>
                        </section>
                    </div>
                </div>
            </form>
        </template>
    </AppLayout>
</template>

