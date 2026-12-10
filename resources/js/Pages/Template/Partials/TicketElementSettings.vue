<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import { useConfirm } from 'primevue/useconfirm';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import {
    BARCODE_MODULE_DOTS,
    DEFAULT_QR_MODULE_DOTS,
    dotsToMm,
    formatMm,
} from '@/Support/printing/paperMetrics';
import { BARCODE_TYPE_OPTIONS, renderSymbol } from '@/Support/printing/symbolImages';
import { useTemplateVariables } from '@/Composables/useTemplateVariables';
import { elementLabel, elementTypeMeta, supportsAlignment } from './ticketElements';

/**
 * Properties of the selected block. The physical size of the codes is shown
 * next to the field that changes it, because a barcode wider than the paper is
 * printed cut.
 */
const props = defineProps({
    element: { type: Object, default: null },
    /** Paper profile of the template: printable width in millimetres. */
    profile: { type: Object, required: true },
    /** Images already uploaded to the subscription. */
    media: { type: Array, default: () => [] },
    customFieldDefinitions: { type: Array, default: () => [] },
});

const emit = defineEmits(['remove', 'move', 'uploaded', 'deleted']);

const toast = useToast();
const confirm = useConfirm();

const alignmentOptions = [
    { icon: 'pi pi-align-left', value: 'left', label: 'Izquierda' },
    { icon: 'pi pi-align-center', value: 'center', label: 'Centro' },
    { icon: 'pi pi-align-right', value: 'right', label: 'Derecha' },
];

const { placeholderOptions } = useTemplateVariables(() => props.customFieldDefinitions);

const variablesPopover = ref(null);

const isUploading = ref(false);

/** Image of the gallery being deleted, so only its own button spins. */
const deletingId = ref(null);

const data = computed(() => props.element?.data ?? {});

/** Maximum width of the image as a percentage of the paper. */
const imageWidthPercent = computed(() => {
    const percent = Number(data.value.widthPercent);

    return Number.isFinite(percent) && percent > 0 ? Math.min(100, percent) : 100;
});

const imageWidthMm = computed(() => props.profile.printableMm * (imageWidthPercent.value / 100));

// Templates saved before the size existed print the image at the full width.
const imageWidth = computed({
    get: () => imageWidthPercent.value,
    set: (value) => {
        if (props.element) {
            props.element.data.widthPercent = Number(value) || 100;
        }
    },
});

const meta = computed(() => elementTypeMeta(props.element?.type));

const showAlignment = computed(() => supportsAlignment(props.element?.type));

// Templates saved before the alignment existed print to the left.
const alignment = computed({
    get: () => data.value.align ?? 'left',
    set: (value) => {
        if (props.element) {
            props.element.data.align = value;
        }
    },
});

const isCode = computed(() => ['barcode', 'qr'].includes(props.element?.type));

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
        barcodeType: data.value.type ?? 'CODE128',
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
    props.element?.type === 'qr' ? Number(data.value.size) || DEFAULT_QR_MODULE_DOTS : BARCODE_MODULE_DOTS,
);

const symbolWidthMm = computed(() => dotsToMm(measurement.value.modules * moduleDots.value));

const symbolHeightMm = computed(() =>
    props.element?.type === 'qr' ? symbolWidthMm.value : dotsToMm(Number(data.value.height) || 80),
);

const doesNotFit = computed(
    () => measurement.value.modules > 0 && symbolWidthMm.value > props.profile.printableMm,
);

const toggleVariables = (event) => variablesPopover.value?.toggle(event);

const insertVariable = (placeholder) => {
    if (props.element?.type !== 'text') {
        return;
    }

    props.element.data.text = `${data.value.text ?? ''}${placeholder}`;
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

/**
 * Removes an image from the gallery of the subscription. The blocks using it
 * are left empty, so the ticket warns instead of printing a broken logo.
 */
const removeImage = async (image) => {
    deletingId.value = image.id;

    try {
        await axios.delete(route('print-templates.media.destroy', image.id));

        if (props.element?.data.url === image.url) {
            props.element.data.url = '';
        }

        emit('deleted', image);
        toast.add({
            severity: 'success',
            summary: 'Imagen eliminada',
            detail: 'Ya no está en tu galería.',
            life: 2500,
        });
    } catch {
        toast.add({
            severity: 'error',
            summary: 'No se pudo eliminar',
            detail: 'La imagen sigue en tu galería. Intenta de nuevo.',
            life: 4000,
        });
    } finally {
        deletingId.value = null;
    }
};

/**
 * Asks before removing an image: the gallery is shared by every template of the
 * business, so a logo in use elsewhere would disappear too.
 */
const deleteImage = (image) => {
    confirm.require({
        header: 'Eliminar imagen',
        message: `¿Quitar "${image.name}" de la galería? Las plantillas que la usan se quedan sin logo.`,
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => removeImage(image),
    });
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
            <!-- Alignment: only the blocks the printer can align -->
            <div v-if="showAlignment" class="flex flex-col gap-1.5">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Alineación</span>
                <SelectButton v-model="alignment" :options="alignmentOptions" option-value="value"
                    :allow-empty="false">
                    <template #option="slotProps">
                        <i :class="slotProps.option.icon" v-tooltip.top="slotProps.option.label"></i>
                    </template>
                </SelectButton>
            </div>

            <!-- Text block -->
            <template v-if="element.type === 'text'">
                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="element-text"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Contenido
                        </label>
                        <Button type="button" label="Variables" icon="pi pi-plus" text size="small"
                            severity="secondary" @click="toggleVariables" />
                    </div>
                    <Textarea id="element-text" v-model="element.data.text" rows="6" fluid class="!font-mono !text-xs"
                        placeholder="Escribe el texto y agrega variables" />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        El texto se corta solo al llegar a {{ profile.chars }} caracteres por línea.
                    </p>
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

            <!-- Image by URL -->
            <div v-if="element.type === 'image'" class="flex flex-col gap-1.5">
                <label for="element-image-url" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Dirección de la imagen
                </label>
                <InputText id="element-image-url" v-model="element.data.url" fluid
                    placeholder="https://tu-sitio.com/logo.png" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    La impresora la centra y la ajusta al ancho que elijas abajo.
                </p>
            </div>

            <!-- Image of the business -->
            <div v-if="element.type === 'local_image'" class="flex flex-col gap-3">
                <div v-if="media.length" class="grid grid-cols-4 gap-3">
                    <div v-for="image in media" :key="image.id" class="relative">
                        <button type="button"
                            class="block w-full overflow-hidden rounded-xl border-2 bg-white transition-colors"
                            :class="element.data.url === image.url
                                ? 'border-accent-orange'
                                : 'border-transparent hover:border-gray-300'"
                            @click="element.data.url = image.url">
                            <img :src="image.url" :alt="image.name" class="h-12 w-full object-contain" />
                        </button>
                        <Button type="button" icon="pi pi-trash" rounded severity="danger" size="small"
                            class="!absolute -right-2 -top-2 !h-6 !w-6 !p-0" aria-label="Eliminar imagen"
                            v-tooltip.top="'Eliminar imagen'" :loading="deletingId === image.id"
                            @click.stop="deleteImage(image)" />
                    </div>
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

                <p v-if="media.length" class="m-0 text-xs text-gray-500 dark:text-gray-400">
                    La papelera quita la imagen de tu galería para todas las plantillas.
                </p>
            </div>

            <!-- Size of the image: the encoder shrinks it, never enlarges it -->
            <div v-if="['image', 'local_image'].includes(element.type)" class="flex flex-col gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Tamaño</span>
                    <span class="text-xs font-medium tabular-nums text-gray-900 dark:text-white">
                        {{ imageWidthPercent }} %
                    </span>
                </div>
                <Slider v-model="imageWidth" :min="10" :max="100" :step="5" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Ocupa hasta {{ formatMm(imageWidthMm) }} de los {{ formatMm(profile.printableMm) }} mm de ancho
                    del papel. Se centra sola.
                </p>
            </div>

            <!-- Barcode -->
            <template v-if="element.type === 'barcode'">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="element-barcode-type"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Tipo
                        </label>
                        <Select id="element-barcode-type" v-model="element.data.type" :options="BARCODE_TYPE_OPTIONS"
                            fluid />
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="element-barcode-height"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Alto en puntos
                        </label>
                        <InputNumber id="element-barcode-height" fluid v-model="element.data.height" :min="20" :max="200"
                            :step="10" show-buttons />
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="element-barcode-value"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Valor a codificar
                    </label>
                    <InputText id="element-barcode-value" v-model="element.data.value" fluid
                        placeholder="Ej: {{v.folio}}" />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        Admite variables: el código se genera con el folio real al imprimir.
                    </p>
                </div>
            </template>

            <!-- QR code -->
            <template v-if="element.type === 'qr'">
                <div class="flex flex-col gap-1.5">
                    <label for="element-qr-value" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Valor o enlace
                    </label>
                    <InputText id="element-qr-value" v-model="element.data.value" fluid
                        placeholder="https://ezyventas.com/ticket/{{v.folio}}" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="element-qr-size" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Tamaño del módulo (1 a 16)
                    </label>
                    <InputNumber id="element-qr-size" v-model="element.data.size" :min="1" :max="16" show-buttons />
                </div>
            </template>

            <!-- Real size of the symbol -->
            <div v-if="isCode" class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 px-3 py-2 dark:border-[#3a3a3a]">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Tamaño impreso</span>
                <span class="text-sm font-medium text-gray-900 dark:text-white tabular-nums">
                    <template v-if="measurement.pending">Calculando…</template>
                    <template v-else-if="measurement.error && !measurement.isPlaceholder">
                        <span class="text-gray-500 dark:text-gray-400">Sin calcular</span>
                    </template>
                    <template v-else>{{ formatMm(symbolWidthMm) }} × {{ formatMm(symbolHeightMm) }}</template>
                </span>
            </div>

            <!-- The encoder is missing or the value has no valid symbol: what is
                 drawn on the paper is an example, not the merchant's code -->
            <Message v-if="measurement.isPlaceholder" severity="warn" variant="simple" size="small">
                {{ measurement.error }}
                <span class="block">El código del ticket es solo una muestra.</span>
            </Message>

            <Message v-else-if="measurement.error" severity="error" variant="simple" size="small">
                {{ measurement.error }}
            </Message>

            <Message v-else-if="doesNotFit" severity="warn" variant="simple" size="small">
                El código mide {{ formatMm(symbolWidthMm) }} y el papel admite {{ formatMm(profile.printableMm) }}:
                se imprimirá cortado. Acorta el valor o usa un rollo de 80 mm.
            </Message>

            <!-- Blocks without options -->
            <p v-if="element.type === 'separator'" class="m-0 text-xs text-gray-500 dark:text-gray-400">
                Imprime una fila de guiones de lado a lado ({{ profile.chars }} caracteres).
            </p>

            <p v-if="element.type === 'line_break'" class="m-0 text-xs text-gray-500 dark:text-gray-400">
                Avanza un renglón en blanco.
            </p>

            <p v-if="element.type === 'sales_table'" class="m-0 text-xs text-gray-500 dark:text-gray-400">
                Imprime la lista de productos vendidos con las columnas cantidad, concepto y total. El concepto se
                recorta a {{ profile.chars - 15 }} caracteres para que el total siempre quepa.
            </p>
        </div>
    </FormSectionCard>
</template>

