<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { v4 as uuidv4 } from 'uuid';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import SampleDataTag from '@/Components/Printing/SampleDataTag.vue';
import TicketPaperPreview from '@/Components/Printing/TicketPaperPreview.vue';
import {
    DEFAULT_PREVIEW_SCALE,
    MAX_PREVIEW_SCALE,
    MIN_PREVIEW_SCALE,
    ZOOM_STEP,
    paperProfile,
} from '@/Support/printing/paperMetrics';
import { ticketElementUsesSampleData } from '@/Support/printing/sampleData';
import TemplateIdentityCard from './Partials/TemplateIdentityCard.vue';
import TemplateTypeSwitcher from './Partials/TemplateTypeSwitcher.vue';
import TicketPaperCard from './Partials/TicketPaperCard.vue';
import ElementsCard from './Partials/ElementsCard.vue';
import TicketElementSettings from './Partials/TicketElementSettings.vue';
import {
    TICKET_ELEMENT_TYPES,
    createTicketElement,
    elementLabel,
    elementSummary,
} from './Partials/ticketElements';

/**
 * Editor of a sale ticket template.
 *
 * The form on the left and the paper on the right are the same document: the
 * preview is measured in millimetres with the metrics of the printer, so a line
 * that looks cut here is cut on the ticket, and the codes are the real symbols
 * at the size they will be printed.
 */
const props = defineProps({
    branches: { type: Array, default: () => [] },
    templateImages: { type: Array, default: () => [] },
    templateLimit: { type: Number, default: -1 },
    templateUsage: { type: Number, default: 0 },
    customFieldDefinitions: { type: Array, default: () => [] },
    contextTypes: { type: Array, default: () => [] },
    templateType: { type: String, default: 'ticket_venta' },
    /** Real values and table rows resolved with the records of the branch. */
    previewData: { type: Object, default: () => ({ values: {}, items: [] }) },
    // Present only when an existing template is being edited.
    printTemplate: { type: Object, default: null },
});

/** Real values of the variables, keyed without braces. */
const previewValues = computed(() => props.previewData?.values ?? {});

/** Rows the products table draws, read from the branch. */
const previewItems = computed(() => props.previewData?.items ?? []);

const isEditing = computed(() => Boolean(props.printTemplate));

const pageTitle = computed(() => (isEditing.value ? 'Editar plantilla de ticket' : 'Nueva plantilla de ticket'));

const limitReached = computed(() => {
    if (isEditing.value || props.templateLimit === -1) {
        return false;
    }

    return props.templateUsage >= props.templateLimit;
});

const form = useForm({
    name: '',
    type: props.templateType,
    context_types: ['pos'],
    is_default: false,
    branch_ids: [],
    content: {
        config: {
            paperWidth: '80mm',
            feedLines: 3,
            codepage: 'cp850',
        },
        elements: [],
    },
});

// Templates saved before the ids existed get one, so the list can key on them.
if (props.printTemplate) {
    form.name = props.printTemplate.name;
    form.type = props.printTemplate.type;
    // Templates saved before the list existed keep their single context.
    form.context_types = props.printTemplate.context_types?.length
        ? [...props.printTemplate.context_types]
        : [props.printTemplate.context_type ?? 'pos'];
    form.is_default = Boolean(props.printTemplate.is_default);
    form.branch_ids = (props.printTemplate.branches ?? []).map((branch) => branch.id);
    form.content.config = { ...form.content.config, ...(props.printTemplate.content?.config ?? {}) };
    form.content.elements = (props.printTemplate.content?.elements ?? []).map((element) => ({
        ...element,
        id: element.id || uuidv4(),
    }));

    // The loaded template is the starting point: the bar must not say
    // "Sin guardar" before the merchant touches anything.
    form.defaults();
}

const localImages = ref([...props.templateImages]);

const profile = computed(() => paperProfile(form.content.config.paperWidth));

// --- Preview zoom ------------------------------------------------------------

const previewScale = ref(DEFAULT_PREVIEW_SCALE[form.content.config.paperWidth] ?? 1.6);

// A narrower roll is shown bigger, so both papers fill the panel with the same
// amount of readable text.
watch(
    () => form.content.config.paperWidth,
    (paperWidth) => {
        previewScale.value = DEFAULT_PREVIEW_SCALE[paperWidth] ?? 1.6;
    },
);

const zoomPercent = computed(() => Math.round(previewScale.value * 100));

const zoomIn = () => {
    previewScale.value = Math.min(MAX_PREVIEW_SCALE, Number((previewScale.value + ZOOM_STEP).toFixed(2)));
};

const zoomOut = () => {
    previewScale.value = Math.max(MIN_PREVIEW_SCALE, Number((previewScale.value - ZOOM_STEP).toFixed(2)));
};

const resetZoom = () => {
    previewScale.value = DEFAULT_PREVIEW_SCALE[form.content.config.paperWidth] ?? 1.6;
};

// --- Elements ----------------------------------------------------------------

const selectedElementId = ref(null);

const settingsAnchor = ref(null);

const selectedElement = computed(
    () => form.content.elements.find((element) => element.id === selectedElementId.value) ?? null,
);

/**
 * Selects a block and brings its settings into view only when they are off
 * screen, so clicking the paper never moves the page under the pointer.
 */
const selectElement = (id) => {
    selectedElementId.value = id;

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

const addElement = (type) => {
    const element = createTicketElement(type);
    form.content.elements.push(element);
    selectElement(element.id);
};

const insertElement = (targetId, position, type) => {
    const element = createTicketElement(type);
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

const moveElement = (id, direction) => {
    const index = form.content.elements.findIndex((element) => element.id === id);
    const target = index + direction;

    if (index === -1 || target < 0 || target >= form.content.elements.length) {
        return;
    }

    const [element] = form.content.elements.splice(index, 1);
    form.content.elements.splice(target, 0, element);
};

const handleUploaded = (image) => localImages.value.unshift(image);

/** The gallery entry is gone: no block may keep pointing at the deleted file. */
const handleMediaDeleted = (image) => {
    localImages.value = localImages.value.filter((item) => item.id !== image.id);

    form.content.elements.forEach((element) => {
        if (element.data?.url === image.url) {
            element.data.url = '';
        }
    });
};

/** What the preview resolved with the records of the branch. */
const preview = computed(() => ({ values: previewValues.value, items: previewItems.value }));

/** Whether a block of the paper still prints example data. */
const hasSampleData = computed(() =>
    form.content.elements.some((element) => ticketElementUsesSampleData(element, preview.value)),
);

/** Row description of the content list: title and one-line summary. */
const describeElement = (element) => ({
    title: elementLabel(element),
    summary: elementSummary(element, previewValues.value),
});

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
                tickets.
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

                    <TemplateIdentityCard :form="form" :branches="branches" :context-types="contextTypes" />

                    <TicketPaperCard :config="form.content.config" />

                    <ElementsCard :types="TICKET_ELEMENT_TYPES" :elements="form.content.elements"
                        :selected-id="selectedElementId" title="Contenido del ticket"
                        description="Cada bloque se imprime en el orden de esta lista."
                        empty-text="La plantilla está vacía. Agrega un bloque para empezar a armar el ticket."
                        :describe="describeElement" @add="addElement" @select="selectElement"
                        @remove="removeElement" @move="moveElement" @insert="insertElement" />

                    <div ref="settingsAnchor">
                        <TicketElementSettings v-if="selectedElement" :element="selectedElement" :profile="profile"
                            :media="localImages" :custom-field-definitions="customFieldDefinitions"
                            @remove="removeElement" @move="moveElement" @uploaded="handleUploaded"
                            @deleted="handleMediaDeleted" />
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
                                    <p class="m-0 mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ profile.paperMm }} mm de papel · {{ profile.chars }} caracteres por línea ·
                                        {{ profile.printableMm }} mm útiles
                                    </p>
                                </div>

                                <div class="flex shrink-0 items-center">
                                    <Button type="button" icon="pi pi-minus" text rounded size="small"
                                        severity="secondary" aria-label="Alejar" v-tooltip.top="'Alejar'"
                                        :disabled="previewScale <= MIN_PREVIEW_SCALE" @click="zoomOut" />
                                    <span
                                        class="w-10 text-center text-xs font-medium tabular-nums text-gray-600 dark:text-gray-400">
                                        {{ zoomPercent }}%
                                    </span>
                                    <Button type="button" icon="pi pi-plus" text rounded size="small"
                                        severity="secondary" aria-label="Acercar" v-tooltip.top="'Acercar'"
                                        :disabled="previewScale >= MAX_PREVIEW_SCALE" @click="zoomIn" />
                                    <Button type="button" icon="pi pi-refresh" text rounded size="small"
                                        severity="secondary" aria-label="Tamaño original"
                                        v-tooltip.top="'Tamaño original'" @click="resetZoom" />
                                </div>
                            </header>

                            <div
                                class="max-h-[calc(100vh-14rem)] overflow-auto rounded-2xl bg-gray-100 p-4 dark:bg-[#1a1a1a]">
                                <TicketPaperPreview :elements="form.content.elements"
                                    :paper-width="form.content.config.paperWidth"
                                    :feed-lines="form.content.config.feedLines" :scale="previewScale"
                                    :selected-id="selectedElementId" :values="previewValues" :items="previewItems"
                                    @select="selectElement" />
                            </div>

                            <p class="m-0 text-xs text-gray-500 dark:text-gray-400">
                                La vista previa usa registros reales de tu sucursal: la última venta, el último producto
                                y el cliente de esa venta. Lo marcado en morado es un dato de ejemplo, porque tu sucursal
                                todavía no tiene registros de ese dato.
                            </p>
                        </section>
                    </div>
                </div>
            </form>
        </template>
    </AppLayout>
</template>

