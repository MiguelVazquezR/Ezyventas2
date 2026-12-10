<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { useTemplateVariables } from '@/Composables/useTemplateVariables';
import ColorField from './ColorField.vue';
import {
    COLUMN_KIND_OPTIONS,
    DOCUMENT_ALIGN_OPTIONS,
    DOCUMENT_COLUMN_COUNT_OPTIONS,
    SHAPE_OPTIONS,
    columnItems,
    documentElementMeta,
    elementLabel,
    isAbsoluteElement,
    resizeColumnItems,
} from './documentElements';

/**
 * Properties of the selected document block.
 *
 * The options mirror what `Quote/Print.vue` reads from the template, so nothing
 * here can produce a document the print view ignores: the concept table only
 * offers the colors and the two switches it uses, an absolutely placed block
 * only offers the x/y it is drawn with, and the variables are inserted where
 * the editor keeps the cursor.
 */
const props = defineProps({
    element: { type: Object, default: null },
    /** Images already uploaded to the subscription. */
    media: { type: Array, default: () => [] },
    customFieldDefinitions: { type: Array, default: () => [] },
    /** Module of the custom fields to offer: `quotes` or `service_orders`. */
    templateModule: { type: String, default: 'quotes' },
    /** Printable area of the sheet, to warn about an image that is too wide. */
    area: { type: Object, default: () => ({ widthMm: 0, widthPx: 0 }) },
});

const emit = defineEmits(['remove', 'move', 'uploaded']);

const toast = useToast();

const { placeholderOptions } = useTemplateVariables(() => props.customFieldDefinitions, props.templateModule);

const variablesPopover = ref(null);

const isUploading = ref(false);

/** Column that received the last click, so a variable lands where it is expected. */
const activeColumnIndex = ref(0);

const data = computed(() => props.element?.data ?? {});

const meta = computed(() => documentElementMeta(props.element?.type));

const floats = computed(() => isAbsoluteElement(props.element));

/** Columns of the selected block, as the sheet renders them. */
const columns = computed(() => (Array.isArray(data.value.items) ? data.value.items : columnItems(props.element)));

/** A new block always starts editing its first column. */
watch(
    () => props.element?.id,
    () => {
        activeColumnIndex.value = 0;
    },
);

/** Grows or shrinks the block keeping the text already written in each column. */
const setColumnCount = (count) => {
    if (!props.element) {
        return;
    }

    props.element.data.items = resizeColumnItems(columns.value, count);
    activeColumnIndex.value = Math.min(activeColumnIndex.value, props.element.data.items.length - 1);
};

/** Switches a column between a text and a signature line. */
const setColumnKind = (index, kind) => {
    const column = columns.value[index];

    if (column) {
        column.kind = kind;
    }
};

const selectColumn = (index) => {
    activeColumnIndex.value = index;
};

const separatorStyles = [
    { value: 'solid', label: 'Sólida' },
    { value: 'dashed', label: 'Discontinua' },
    { value: 'dotted', label: 'Punteada' },
];

const toggleVariables = (event) => variablesPopover.value?.toggle(event);

/** Opens the variables over a column, which is where the variable will land. */
const toggleColumnVariables = (index, event) => {
    activeColumnIndex.value = index;
    toggleVariables(event);
};

/**
 * Writes a variable in the column that was clicked last: in its text when the
 * column holds a text, in its label when it holds a signature.
 */
const insertIntoColumn = (tag) => {
    const column = columns.value[Math.min(activeColumnIndex.value, columns.value.length - 1)];

    if (!column) {
        return;
    }

    if (column.kind === 'signature') {
        column.label = `${column.label ?? ''}${tag}`;

        return;
    }

    column.content = `${column.content ?? ''}${tag}`;
};

/**
 * Inserts a variable in the text block. A block that cannot hold it copies the
 * variable instead, because the merchant may be building a color or a logo path.
 */
const insertVariable = (placeholder) => {
    if (!props.element) {
        return;
    }

    const tag = ` ${placeholder} `;

    if (props.element.type === 'rich_text') {
        props.element.data.content = `${data.value.content ?? ''}${tag}`;
    } else if (props.element.type === 'columns') {
        insertIntoColumn(tag);
    } else if (props.element.type === 'signature') {
        props.element.data.label = `${data.value.label ?? ''}${tag}`;
    } else {
        navigator.clipboard?.writeText(placeholder).then(() => {
            toast.add({ severity: 'info', summary: 'Copiado', detail: 'Variable copiada al portapapeles', life: 2000 });
        });
    }

    variablesPopover.value?.hide();
};

const uploadImage = async (event) => {
    const file = event?.files?.[0];

    if (!file || !props.element) {
        return;
    }

    isUploading.value = true;
    props.element.data.isUploading = true;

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
        props.element.data.isUploading = false;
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
            <!-- Absolutely placed blocks: pixels from the top left of the printable area -->
            <div v-if="floats" class="grid grid-cols-2 gap-4">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="document-element-x"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Posición X (px)</label>
                    <InputNumber id="document-element-x" v-model="element.data.x" fluid :min="0" :step="5" />
                </div>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="document-element-y"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Posición Y (px)</label>
                    <InputNumber id="document-element-y" v-model="element.data.y" fluid :min="0" :step="5" />
                </div>
            </div>

            <!-- Rich text and columns share the same editor and the same variables -->
            <template v-if="element.type === 'rich_text'">
                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Contenido</span>
                        <Button type="button" label="Variables" icon="pi pi-plus" text size="small"
                            severity="secondary" @click="toggleVariables" />
                    </div>
                    <Editor v-model="element.data.content" editor-style="height: 200px" />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        El texto fluye con el documento y usa el ancho útil de la hoja.
                    </p>
                </div>
            </template>

            <!-- Columns: from 1 to 12 cells, each one with a text or a signature -->
            <template v-if="element.type === 'columns'">
                <div class="flex flex-col gap-1.5">
                    <label for="document-columns-count"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Cantidad de columnas
                    </label>
                    <Select id="document-columns-count" :model-value="columns.length"
                        :options="DOCUMENT_COLUMN_COUNT_OPTIONS" option-label="label" option-value="value" fluid
                        @update:model-value="setColumnCount" />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        Hasta 12 columnas. Cada una puede llevar un texto o una firma.
                    </p>
                </div>

                <div v-for="(column, index) in columns" :key="index"
                    class="flex flex-col gap-2 rounded-2xl border p-2.5 transition-colors"
                    :class="activeColumnIndex === index
                        ? 'border-accent-orange bg-accent-orange-soft/30 dark:bg-accent-orange-soft/10'
                        : 'border-gray-200 dark:border-[#3a3a3a]'" @click="selectColumn(index)">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Columna {{ index + 1 }}
                        </span>

                        <div class="flex items-center gap-1">
                            <SelectButton :model-value="column.kind" :options="COLUMN_KIND_OPTIONS" option-label="label"
                                option-value="value" size="small" :allow-empty="false"
                                @update:model-value="(kind) => setColumnKind(index, kind)">
                                <template #option="slotProps">
                                    <i :class="slotProps.option.icon" v-tooltip.top="slotProps.option.label"></i>
                                </template>
                            </SelectButton>

                            <Button type="button" label="Variables" icon="pi pi-plus" text size="small"
                                severity="secondary" @click.stop="toggleColumnVariables(index, $event)" />
                        </div>
                    </div>

                    <template v-if="column.kind === 'signature'">
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                            <div class="flex flex-col gap-1.5">
                                <label :for="`document-column-label-${index}`"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Texto debajo de la línea
                                </label>
                                <InputText :id="`document-column-label-${index}`" v-model="column.label" fluid
                                    placeholder="Firma" />
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <label :for="`document-column-line-${index}`"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Ancho de la línea
                                </label>
                                <InputText :id="`document-column-line-${index}`" v-model="column.lineWidth" fluid
                                    placeholder="100%" />
                            </div>
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Alineación
                            </span>
                            <SelectButton v-model="column.align" :options="DOCUMENT_ALIGN_OPTIONS" option-value="value"
                                :allow-empty="false" size="small">
                                <template #option="slotProps">
                                    <i :class="slotProps.option.icon" v-tooltip.top="slotProps.option.label"></i>
                                </template>
                            </SelectButton>
                        </div>
                    </template>

                    <Editor v-else v-model="column.content" editor-style="height: 120px" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="document-columns-gap"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Espacio entre columnas
                    </label>
                    <InputText id="document-columns-gap" v-model="element.data.gap" fluid placeholder="20px" />
                </div>
            </template>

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


            <!-- Concept table -->
            <template v-if="element.type === 'quote_table'">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <ColorField id="document-table-header-color" v-model="element.data.headerColor"
                        label="Fondo de la cabecera" />
                    <ColorField id="document-table-header-text" v-model="element.data.headerTextColor"
                        label="Texto de la cabecera" />
                </div>

                <div class="flex flex-col gap-2">
                    <div class="flex items-center gap-2">
                        <Checkbox v-model="element.data.showImages" binary input-id="document-table-images" />
                        <label for="document-table-images" class="text-sm text-gray-700 dark:text-gray-300">
                            Mostrar la imagen de cada concepto
                        </label>
                    </div>

                    <div class="flex items-center gap-2">
                        <Checkbox v-model="element.data.showBreakdown" binary input-id="document-table-breakdown" />
                        <label for="document-table-breakdown" class="text-sm text-gray-700 dark:text-gray-300">
                            Mostrar el desglose de totales
                        </label>
                    </div>
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Imprime cantidad, descripción, precio unitario y total de cada concepto, con el subtotal, los
                    impuestos y el total al final.
                </p>
            </template>

            <!-- Separator -->
            <template v-if="element.type === 'separator'">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="document-separator-style"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Estilo</label>
                        <Select id="document-separator-style" v-model="element.data.style" :options="separatorStyles"
                            option-label="label" option-value="value" fluid />
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="document-separator-thickness"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Grosor (px)</label>
                        <InputNumber id="document-separator-thickness" v-model="element.data.height" fluid :min="1"
                            :max="20" show-buttons />
                    </div>
                </div>

                <ColorField id="document-separator-color" v-model="element.data.color" label="Color de la línea" />

                <div class="flex flex-col gap-1.5">
                    <label for="document-separator-margin"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Espacio alrededor</label>
                    <InputText id="document-separator-margin" v-model="element.data.margin" fluid placeholder="20px" />
                </div>
            </template>

            <!-- Blank space -->
            <div v-if="element.type === 'spacer'" class="flex flex-col gap-1.5">
                <label for="document-spacer-height"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Altura (px)</label>
                <InputNumber id="document-spacer-height" v-model="element.data.height" fluid :min="1" :max="500"
                    show-buttons />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Espacio vertical que se deja entre los bloques vecinos.
                </p>
            </div>


            <!-- Signature -->
            <template v-if="element.type === 'signature'">
                <div class="flex flex-col gap-1.5">
                    <label for="document-signature-label"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Texto debajo de la línea
                    </label>
                    <InputText id="document-signature-label" v-model="element.data.label" fluid placeholder="Firma" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="document-signature-width"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Ancho de la línea
                        </label>
                        <InputText id="document-signature-width" v-model="element.data.lineWidth" fluid
                            placeholder="200px" />
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Alineación</span>
                        <SelectButton v-model="element.data.align" :options="DOCUMENT_ALIGN_OPTIONS"
                            option-value="value" :allow-empty="false">
                            <template #option="slotProps">
                                <i :class="slotProps.option.icon" v-tooltip.top="slotProps.option.label"></i>
                            </template>
                        </SelectButton>
                    </div>
                </div>

                <div>
                    <Button type="button" label="Agregar variable" icon="pi pi-plus" text size="small"
                        severity="secondary" @click="toggleVariables" />
                </div>
            </template>

            <!-- Image -->
            <template v-if="element.type === 'image'">
                <div class="flex flex-col gap-1.5">
                    <label for="document-element-image-width"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ancho (px)</label>
                    <InputNumber id="document-element-image-width" v-model="element.data.width" fluid :min="20"
                        :max="Math.round(area.widthPx || 2000)" show-buttons />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        El área útil mide {{ (area.widthMm || 0).toFixed(0) }} mm de ancho.
                    </p>
                </div>

                <div class="flex flex-col gap-3">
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

                    <div class="flex flex-col gap-1.5">
                        <label for="document-element-image-url"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            O usa una dirección
                        </label>
                        <InputText id="document-element-image-url" v-model="element.data.url" fluid
                            placeholder="https://tu-sitio.com/logo.png" />
                    </div>
                </div>
            </template>


            <!-- Shape -->
            <template v-if="element.type === 'shape'">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="document-shape-type"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Forma</label>
                        <Select id="document-shape-type" v-model="element.data.shapeType" :options="SHAPE_OPTIONS"
                            option-label="label" option-value="value" fluid />
                    </div>

                    <ColorField id="document-shape-color" v-model="element.data.color" label="Color" />
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="document-shape-width"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ancho (px)</label>
                        <InputNumber id="document-shape-width" v-model="element.data.width" fluid :min="10"
                            show-buttons />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="document-shape-height"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Alto (px)</label>
                        <InputNumber id="document-shape-height" v-model="element.data.height" fluid :min="10"
                            show-buttons />
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="document-shape-opacity"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Opacidad · {{ element.data.opacity }}%
                    </label>
                    <Slider id="document-shape-opacity" v-model="element.data.opacity" :min="0" :max="100" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="document-shape-rotation"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Giro (°)</label>
                    <InputNumber id="document-shape-rotation" v-model="element.data.rotation" fluid :min="0"
                        :max="360" :step="15" show-buttons />
                </div>
            </template>
        </div>
    </FormSectionCard>
</template>

