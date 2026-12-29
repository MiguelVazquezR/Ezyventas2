<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { v4 as uuidv4 } from 'uuid';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import LabelPaperPreview from '@/Components/Printing/LabelPaperPreview.vue';
import SampleDataTag from '@/Components/Printing/SampleDataTag.vue';
import {
    MAX_LABEL_SCALE,
    MIN_LABEL_SCALE,
    defaultLabelScale,
    labelProfile,
    nextLabelScale,
} from '@/Support/printing/labelMetrics';
import { labelElementUsesSampleData } from '@/Support/printing/sampleData';
import TemplateIdentityCard from './Partials/TemplateIdentityCard.vue';
import TemplateTypeSwitcher from './Partials/TemplateTypeSwitcher.vue';
import LabelSizeCard from './Partials/LabelSizeCard.vue';
import ElementsCard from './Partials/ElementsCard.vue';
import LabelElementSettings from './Partials/LabelElementSettings.vue';
import {
    LABEL_ELEMENT_TYPES,
    createLabelElement,
    elementLabel,
    elementSummary,
} from './Partials/labelElements';

/**
 * Editor of a label template.
 *
 * The form on the left and the label on the right are the same sticker: the
 * preview is measured in millimetres with the resolution of the template, so a
 * text that does not fit is cut here just like the printer cuts it, and the
 * codes are the real symbols at the size they will be printed.
 */
const props = defineProps({
    branches: { type: Array, default: () => [] },
    templateImages: { type: Array, default: () => [] },
    templateLimit: { type: Number, default: -1 },
    templateUsage: { type: Number, default: 0 },
    customFieldDefinitions: { type: Array, default: () => [] },
    contextTypes: { type: Array, default: () => [] },
    templateType: { type: String, default: 'etiqueta' },
    /** Real values and table rows resolved with the records of the branch. */
    previewData: { type: Object, default: () => ({ values: {}, items: [] }) },
    // Present only when an existing template is being edited.
    printTemplate: { type: Object, default: null },
});

const isEditing = computed(() => Boolean(props.printTemplate));

/** Real values of the variables, keyed without braces. */
const previewValues = computed(() => props.previewData?.values ?? {});

const pageTitle = computed(() => (isEditing.value ? 'Editar plantilla de etiqueta' : 'Nueva plantilla de etiqueta'));

const limitReached = computed(() => {
    if (isEditing.value || props.templateLimit === -1) {
        return false;
    }

    return props.templateUsage >= props.templateLimit;
});

const form = useForm({
    name: '',
    type: props.templateType || 'etiqueta',
    context_types: ['pos'],
    is_default: false,
    branch_ids: [],
    content: {
        config: {
            width: 50,
            height: 25,
            unit: 'mm',
            dpi: 203,
            gap: 2,
        },
        elements: [],
    },
});

// Templates saved before the ids existed get one, so the list can key on them.
if (props.printTemplate) {
    form.name = props.printTemplate.name;
    form.type = props.printTemplate.type ?? props.templateType;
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

const profile = computed(() => labelProfile(form.content.config));

// --- Preview zoom ------------------------------------------------------------

const previewScale = ref(defaultLabelScale(profile.value));

// A wider label is shown smaller, so a huge sticker still fits the panel; the
// zoom the merchant chose is never multiplied by the editor on its own.
watch(
    () => form.content.config.width,
    () => {
        previewScale.value = defaultLabelScale(profile.value);
    },
);

const zoomPercent = computed(() => Math.round(previewScale.value * 100));

const zoomIn = () => {
    previewScale.value = nextLabelScale(previewScale.value, 1);
};

const zoomOut = () => {
    previewScale.value = nextLabelScale(previewScale.value, -1);
};

const resetZoom = () => {
    // The zoom the editor opened with: 120 %, or the fit for a huge label.
    previewScale.value = defaultLabelScale(profile.value);
};

/** Everything the label declares, in the units the printer works with. */
const paperSummary = computed(
    () =>
        `${profile.value.widthMm} × ${profile.value.heightMm} mm · ` +
        `${profile.value.widthDots} × ${profile.value.heightDots} puntos a ${profile.value.dpi} dpi`,
);

// --- Elements ----------------------------------------------------------------

const selectedElementId = ref(null);

const settingsAnchor = ref(null);

const selectedElement = computed(
    () => form.content.elements.find((element) => element.id === selectedElementId.value) ?? null,
);

/**
 * Selects a block and brings its settings into view only when they are off
 * screen, so clicking the label never moves the page under the pointer. A drag
 * asks for no scrolling (`{ scroll: false }`): the page moving under the
 * pointer would make the block jump to another position.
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

const addElement = (type) => {
    const element = createLabelElement(type);
    form.content.elements.push(element);
    selectElement(element.id);
};

const insertElement = (targetId, position, type) => {
    const element = createLabelElement(type);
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

/** The label is placed with millimetres, so this only reorders the list. */
const moveElement = (id, direction) => {
    const index = form.content.elements.findIndex((element) => element.id === id);
    const target = index + direction;

    if (index === -1 || target < 0 || target >= form.content.elements.length) {
        return;
    }

    const [element] = form.content.elements.splice(index, 1);
    form.content.elements.splice(target, 0, element);
};

/**
 * Places a block dragged over the preview. Only its millimetres change: the
 * order of the list stays as it is, because a label has no flow to reorder.
 */
const positionElement = ({ id, x, y }) => {
    const element = form.content.elements.find((item) => item.id === id);

    if (!element) {
        return;
    }

    element.data = { ...(element.data ?? {}), x, y };
};

/** What the preview resolved with the records of the branch. */
const preview = computed(() => ({ values: previewValues.value }));

/** Whether a block of the sticker still prints example data. */
const hasSampleData = computed(() =>
    form.content.elements.some((element) => labelElementUsesSampleData(element, preview.value)),
);

const describeElement = (element) => ({
    title: elementLabel(element),
    summary: elementSummary(element, previewValues.value),
});

const applySizePreset = (preset) => {
    form.content.config.width = preset.width;
    form.content.config.height = preset.height;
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
                etiquetas.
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

                    <TemplateIdentityCard :form="form" :branches="branches" :context-types="contextTypes"
                        name-placeholder="Ej: Etiqueta de producto" />

                    <LabelSizeCard :config="form.content.config" :profile="profile" @apply="applySizePreset" />

                    <ElementsCard :types="LABEL_ELEMENT_TYPES" :elements="form.content.elements"
                        :selected-id="selectedElementId" title="Contenido de la etiqueta"
                        description="Cada bloque se coloca con su posición en milímetros."
                        empty-text="La etiqueta está vacía. Agrega un texto o un código para empezar."
                        :reorderable="false" :describe="describeElement" @add="addElement" @select="selectElement"
                        @remove="removeElement" @move="moveElement" @insert="insertElement" />

                    <div ref="settingsAnchor">
                        <LabelElementSettings v-if="selectedElement" :element="selectedElement" :profile="profile"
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
                                    <p class="m-0 mt-1 text-xs text-gray-500 dark:text-gray-400">{{ paperSummary }}</p>
                                </div>

                                <div class="flex shrink-0 items-center">
                                    <Button type="button" icon="pi pi-minus" text rounded size="small"
                                        severity="secondary" aria-label="Alejar" v-tooltip.top="'Alejar'"
                                        :disabled="previewScale <= MIN_LABEL_SCALE" @click="zoomOut" />
                                    <span
                                        class="w-12 text-center text-xs font-medium tabular-nums text-gray-600 dark:text-gray-400">
                                        {{ zoomPercent }}%
                                    </span>
                                    <Button type="button" icon="pi pi-plus" text rounded size="small"
                                        severity="secondary" aria-label="Acercar" v-tooltip.top="'Acercar'"
                                        :disabled="previewScale >= MAX_LABEL_SCALE" @click="zoomIn" />
                                    <Button type="button" icon="pi pi-refresh" text rounded size="small"
                                        severity="secondary" aria-label="Zoom inicial"
                                        v-tooltip.top="'Zoom inicial'" @click="resetZoom" />
                                </div>
                            </header>

                            <div
                                class="flex max-h-[calc(100vh-14rem)] items-start justify-center overflow-auto rounded-2xl bg-gray-100 p-6 dark:bg-[#1a1a1a]">
                                <LabelPaperPreview :elements="form.content.elements" :config="form.content.config"
                                    :scale="previewScale" :selected-id="selectedElementId" :values="previewValues"
                                    @select="selectElement" @move="positionElement" />
                            </div>

                            <p class="m-0 flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-arrows-alt !text-2xs" aria-hidden="true"></i>
                                Arrastra un bloque sobre la etiqueta para moverlo; con las flechas del teclado avanza
                                0.5 mm y con shift, 5 mm.
                            </p>

                            <p class="m-0 text-xs text-gray-500 dark:text-gray-400">
                                La vista previa usa el último producto registrado en tu sucursal. Lo marcado en morado es
                                un dato de ejemplo, porque tu sucursal todavía no tiene productos o le falta ese dato; la
                                etiqueta real usa el nombre, el SKU y el código de barras de cada producto.
                            </p>
                        </section>
                    </div>
                </div>
            </form>
        </template>
    </AppLayout>
</template>

