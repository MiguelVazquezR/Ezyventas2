<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import {
    DEFAULT_QR_MAGNIFICATION,
    LABEL_BARCODE_MODULE_DOTS,
    LABEL_FONT_OPTIONS,
    dotsToLabelMm,
    formatLabelMm,
    labelCharsThatFit,
    labelTextWidthMm,
} from '@/Support/printing/labelMetrics';
import { renderSymbol } from '@/Support/printing/symbolImages';
import { resolveSampleText } from '@/Support/printing/ticketSamples';
import { useTemplateVariables } from '@/Composables/useTemplateVariables';
import {
    LABEL_BARCODE_TYPE_OPTIONS,
    barcodeFormatFor,
    elementLabel,
    elementTypeMeta,
    isSymbol,
    supportsRotation,
} from './labelElements';

/**
 * Properties of the selected label block. Every size is reported next to the
 * field that changes it, because a label printer does not shrink anything: a
 * text or a code wider than the label is cut at the edge of the paper.
 */
const props = defineProps({
    element: { type: Object, default: null },
    /** Label profile: millimetres, dots and resolution. */
    profile: { type: Object, required: true },
    /** Images already uploaded to the subscription. */
    media: { type: Array, default: () => [] },
    customFieldDefinitions: { type: Array, default: () => [] },
});

const emit = defineEmits(['remove', 'move', 'uploaded']);

const toast = useToast();

const { placeholderOptions } = useTemplateVariables(() => props.customFieldDefinitions, 'etiqueta');

const variablesPopover = ref(null);

const isUploading = ref(false);

const data = computed(() => props.element?.data ?? {});

const meta = computed(() => elementTypeMeta(props.element?.type));

const canRotate = computed(() => supportsRotation(props.element?.type));

const isCode = computed(() => isSymbol(props.element?.type));

/** Value as it will be printed, with the placeholders resolved. */
const sampleValue = computed(() => resolveSampleText(data.value.value));

// --- Size of a text ---------------------------------------------------------

const textWidthMm = computed(() =>
    labelTextWidthMm(sampleValue.value, { fontSize: data.value.font_size, xScale: data.value.x_scale }, props.profile.dpi),
);

const textCharacters = computed(() =>
    labelCharsThatFit(
        props.profile.widthMm - (Number(data.value.x) || 0),
        { fontSize: data.value.font_size, xScale: data.value.x_scale },
        props.profile.dpi,
    ),
);

const textOverflowMm = computed(
    () => (Number(data.value.x) || 0) + textWidthMm.value - props.profile.widthMm,
);

// --- Size of a code ---------------------------------------------------------

/** Symbol measured by the encoder, to report its real millimetres. */
const measurement = ref({ modules: 0, error: null, isPlaceholder: false, pending: false });

// A slower measurement must never overwrite the answer of a newer one.
let measureId = 0;

const measure = async () => {
    if (!isCode.value) {
        measurement.value = { modules: 0, error: null, isPlaceholder: false, pending: false };

        return;
    }

    const id = ++measureId;
    measurement.value = { modules: 0, error: null, isPlaceholder: false, pending: true };

    const result = await renderSymbol({
        kind: props.element.type,
        value: data.value.value,
        barcodeType: barcodeFormatFor(data.value.type),
    });

    if (id === measureId) {
        measurement.value = {
            modules: result.modules,
            error: result.error,
            isPlaceholder: Boolean(result.isPlaceholder),
            pending: false,
        };
    }
};

watch(() => [props.element?.id, props.element?.type, data.value.value, data.value.type], measure, {
    immediate: true,
});

const moduleDots = computed(() =>
    props.element?.type === 'qr'
        ? Number(data.value.magnification) || DEFAULT_QR_MAGNIFICATION
        : LABEL_BARCODE_MODULE_DOTS,
);

const symbolWidthMm = computed(() => dotsToLabelMm(measurement.value.modules * moduleDots.value, props.profile.dpi));

const symbolHeightMm = computed(() =>
    props.element?.type === 'qr'
        ? symbolWidthMm.value
        : dotsToLabelMm(Number(data.value.height) || 50, props.profile.dpi),
);

const symbolOverflowMm = computed(
    () => (Number(data.value.x) || 0) + symbolWidthMm.value - props.profile.widthMm,
);

// --- Actions ----------------------------------------------------------------

const toggleVariables = (event) => variablesPopover.value?.toggle(event);

const insertVariable = (placeholder) => {
    if (props.element?.type !== 'text') {
        return;
    }

    props.element.data.value = `${data.value.value ?? ''}${placeholder}`;
    variablesPopover.value?.hide();
};

const uploadImage = async (event) => {
    const file = event?.files?.[0];

    if (!file || !props.element) {
        return;
    }

    isUploading.value = true;

    const payload = new FormData();
    payload.append('image', file);

    try {
        const { data: uploaded } = await axios.post(route('print-templates.media.store'), payload);

        props.element.data.url = uploaded.url;
        emit('uploaded', uploaded);
        toast.add({
            severity: 'success',
            summary: 'Imagen lista',
            detail: 'Ya está seleccionada en la plantilla.',
            life: 2500,
        });
    } catch {
        toast.add({
            severity: 'error',
            summary: 'No se pudo subir',
            detail: 'Revisa que la imagen pese menos de 2 MB.',
            life: 4000,
        });
    } finally {
        isUploading.value = false;
    }
};
</script>

<template>
    <FormSectionCard v-if="element" :title="`Ajustes · ${elementLabel(element)}`" :description="meta.description">
        <template #action>
            <div class="flex items-center gap-1">
                <Button type="button" icon="pi pi-arrow-up" text rounded size="small" severity="secondary"
                    aria-label="Mover arriba" v-tooltip.top="'Mover arriba'" @click="emit('move', element.id, -1)" />
                <Button type="button" icon="pi pi-arrow-down" text rounded size="small" severity="secondary"
                    aria-label="Mover abajo" v-tooltip.top="'Mover abajo'" @click="emit('move', element.id, 1)" />
                <Button type="button" icon="pi pi-trash" text rounded size="small" severity="danger"
                    aria-label="Eliminar bloque" v-tooltip.top="'Eliminar bloque'"
                    @click="emit('remove', element.id)" />
            </div>
        </template>

        <div class="flex flex-col gap-4">
            <!-- Position: millimetres from the top left corner of the label -->
            <div class="grid grid-cols-3 gap-4">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="label-element-x"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Posición X (mm)</label>
                    <InputNumber id="label-element-x" v-model="element.data.x" fluid :min="0" :max="300" :step="0.5"
                        :max-fraction-digits="1" />
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="label-element-y"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Posición Y (mm)</label>
                    <InputNumber id="label-element-y" v-model="element.data.y" fluid :min="0" :max="300" :step="0.5"
                        :max-fraction-digits="1" />
                </div>

                <div v-if="canRotate" class="flex min-w-0 flex-col gap-1.5">
                    <label for="label-element-rotation"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Giro (°)</label>
                    <InputNumber id="label-element-rotation" v-model="element.data.rotation" fluid :min="0" :max="270"
                        :step="90" show-buttons />
                </div>
            </div>

            <!-- Text -->
            <template v-if="element.type === 'text'">
                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="label-element-text"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Contenido</label>
                        <Button type="button" label="Variables" icon="pi pi-plus" text size="small"
                            severity="secondary" @click="toggleVariables" />
                    </div>
                    <Textarea id="label-element-text" v-model="element.data.value" rows="3" fluid
                        class="!font-mono !text-xs" placeholder="Escribe el texto y agrega variables" />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        Una sola línea: caben {{ textCharacters }} caracteres desde aquí.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="label-element-font"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Fuente</label>
                        <Select id="label-element-font" v-model="element.data.font_size" :options="LABEL_FONT_OPTIONS"
                            option-label="label" option-value="value" fluid />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="flex flex-col gap-1.5">
                            <label for="label-element-x-scale"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ancho ×</label>
                            <InputNumber id="label-element-x-scale" v-model="element.data.x_scale" fluid :min="1"
                                :max="10" show-buttons />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="label-element-y-scale"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Alto ×</label>
                            <InputNumber id="label-element-y-scale" v-model="element.data.y_scale" fluid :min="1"
                                :max="10" show-buttons />
                        </div>
                    </div>
                </div>

                <Popover ref="variablesPopover">
                    <div class="max-h-72 w-72 overflow-y-auto">
                        <div v-for="group in placeholderOptions" :key="group.group" class="mb-3 last:mb-0">
                            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-1.5">
                                {{ group.group }}
                            </p>
                            <div class="flex flex-wrap gap-1">
                                <Button v-for="item in group.items" :key="item.value" :label="item.label"
                                    severity="secondary" outlined size="small" @click="insertVariable(item.value)" />
                            </div>
                        </div>
                    </div>
                </Popover>
            </template>


            <!-- Barcode -->
            <template v-if="element.type === 'barcode'">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="label-element-barcode-type"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Tipo</label>
                        <Select id="label-element-barcode-type" v-model="element.data.type"
                            :options="LABEL_BARCODE_TYPE_OPTIONS" option-label="label" option-value="value" fluid />
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="label-element-height"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Alto en puntos
                        </label>
                        <InputNumber id="label-element-height" v-model="element.data.height" fluid :min="20" :max="200"
                            :step="10" show-buttons />
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="label-element-barcode-value"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Valor a codificar</label>
                    <InputText id="label-element-barcode-value" v-model="element.data.value" fluid
                        placeholder="Ej: {{p.codigo_barras}}" />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        Admite variables: el código se genera con el valor real al imprimir.
                    </p>
                </div>
            </template>

            <!-- QR code -->
            <template v-if="element.type === 'qr'">
                <div class="flex flex-col gap-1.5">
                    <label for="label-element-qr-value"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Valor o enlace</label>
                    <InputText id="label-element-qr-value" v-model="element.data.value" fluid
                        placeholder="Ej: {{p.sku}}" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="label-element-magnification"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Tamaño del módulo (1 a 16)
                    </label>
                    <InputNumber id="label-element-magnification" v-model="element.data.magnification" :min="1"
                        :max="16" show-buttons />
                </div>
            </template>

            <!-- Image by URL -->
            <div v-if="element.type === 'image'" class="flex flex-col gap-1.5">
                <label for="label-element-image-url"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Dirección de la imagen</label>
                <InputText id="label-element-image-url" v-model="element.data.url" fluid
                    placeholder="https://tu-sitio.com/logo.png" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    La impresora la ajusta a {{ formatLabelMm(profile.widthMm) }} de ancho.
                </p>
            </div>

            <!-- Image of the business -->
            <div v-if="element.type === 'local_image'" class="flex flex-col gap-3">
                <div v-if="media.length" class="grid grid-cols-4 gap-2">
                    <button v-for="image in media" :key="image.id" type="button"
                        class="overflow-hidden rounded-xl border-2 bg-white transition-colors"
                        :class="element.data.url === image.url
                            ? 'border-accent-orange'
                            : 'border-transparent hover:border-gray-300'"
                        @click="element.data.url = image.url">
                        <img :src="image.url" :alt="image.name" class="h-12 w-full object-contain" />
                    </button>
                </div>

                <p v-else class="m-0 text-xs text-gray-500 dark:text-gray-400">
                    Todavía no hay imágenes en tu galería.
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <FileUpload mode="basic" accept="image/*" :auto="true" custom-upload choose-label="Subir imagen"
                        :disabled="isUploading" @uploader="uploadImage" />
                    <span v-if="isUploading" class="flex items-center gap-1.5 text-xs text-gray-500">
                        <i class="pi pi-spin pi-spinner !text-xs" aria-hidden="true"></i> Subiendo…
                    </span>
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    La impresora la ajusta a {{ formatLabelMm(profile.widthMm) }} de ancho.
                </p>
            </div>


            <!-- Real size of the block -->
            <div v-if="element.type === 'text'"
                class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 px-3 py-2 dark:border-[#3a3a3a]">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Tamaño impreso</span>
                <span class="text-sm font-medium text-gray-900 dark:text-white tabular-nums">
                    {{ formatLabelMm(textWidthMm) }} de ancho
                </span>
            </div>

            <div v-if="isCode"
                class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 px-3 py-2 dark:border-[#3a3a3a]">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Tamaño impreso</span>
                <span class="text-sm font-medium text-gray-900 dark:text-white tabular-nums">
                    <template v-if="measurement.pending">Calculando…</template>
                    <template v-else-if="measurement.error && !measurement.isPlaceholder">
                        <span class="text-gray-500 dark:text-gray-400">Sin calcular</span>
                    </template>
                    <template v-else>{{ formatLabelMm(symbolWidthMm) }} × {{ formatLabelMm(symbolHeightMm) }}</template>
                </span>
            </div>

            <!-- The encoder is missing or the value has no valid symbol: what is
                 drawn on the label is an example, not the merchant's code -->
            <Message v-if="measurement.isPlaceholder" severity="warn" variant="simple" size="small">
                {{ measurement.error }}
                <span class="block">El código de la etiqueta es solo una muestra.</span>
            </Message>

            <Message v-else-if="measurement.error" severity="error" variant="simple" size="small">
                {{ measurement.error }}
            </Message>

            <Message v-else-if="isCode && symbolOverflowMm > 0" severity="warn" variant="simple" size="small">
                El código mide {{ formatLabelMm(symbolWidthMm) }} y la etiqueta admite
                {{ formatLabelMm(profile.widthMm) }}: se imprimirá cortado. Muévelo a la izquierda, acorta el valor
                o sube el ancho de la etiqueta.
            </Message>

            <Message v-else-if="element.type === 'text' && textOverflowMm > 0" severity="warn" variant="simple"
                size="small">
                El texto mide {{ formatLabelMm(textWidthMm) }} y la etiqueta admite
                {{ formatLabelMm(profile.widthMm) }}: se imprimirá cortado. Acorta el texto, baja el ancho × o usa
                una fuente menor.
            </Message>
        </div>
    </FormSectionCard>
</template>

