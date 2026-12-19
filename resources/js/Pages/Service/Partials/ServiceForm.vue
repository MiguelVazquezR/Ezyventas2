<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useConfirm } from 'primevue/useconfirm';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';

/**
 * Shared body for the service create and edit forms. The page owns the payload
 * and the submit; this component arranges the fields and keeps the variant
 * editor state local so editing a price does not remount the list.
 */
const props = defineProps({
    form: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    branches: { type: Array, default: () => [] },
    hasBilling: { type: Boolean, default: false },
    hasOnlineStore: { type: Boolean, default: false },
    storedImageUrl: { type: String, default: null },
});

const emit = defineEmits(['open-categories']);

const openPills = ref([]);

const descriptionPills = [{ key: 'description', label: 'Descripción' }];

const fiscalPills = [{ key: 'sat', label: 'Datos fiscales' }];

const satUnitOptions = [
    { value: 'H87', label: 'H87 - Pieza' },
    { value: 'E48', label: 'E48 - Unidad de servicio' },
    { value: 'KGM', label: 'KGM - Kilogramo' },
    { value: 'LTR', label: 'LTR - Litro' },
    { value: 'MTR', label: 'MTR - Metro' },
    { value: 'XBX', label: 'XBX - Caja' },
    { value: 'XPK', label: 'XPK - Paquete' },
    { value: 'DAY', label: 'DAY - Día' },
    { value: 'HUR', label: 'HUR - Hora' },
    { value: 'MON', label: 'MON - Mes' },
    { value: 'ACT', label: 'ACT - Actividad' },
];

// ──────────────────────────────────────
// Image handling
// ──────────────────────────────────────
const newImagePreviewUrl = ref(null);
const fileUploadKey = ref(0);

const displayedImageUrl = computed(() => {
    if (newImagePreviewUrl.value) return newImagePreviewUrl.value;

    return props.form.remove_image ? null : props.storedImageUrl;
});

const onImageSelect = (event) => {
    const file = event.files?.[0] ?? null;

    props.form.image = file;
    props.form.remove_image = false;

    if (newImagePreviewUrl.value) {
        URL.revokeObjectURL(newImagePreviewUrl.value);
    }

    newImagePreviewUrl.value = file ? URL.createObjectURL(file) : null;
};

const discardSelectedImage = () => {
    props.form.image = null;

    if (newImagePreviewUrl.value) {
        URL.revokeObjectURL(newImagePreviewUrl.value);
        newImagePreviewUrl.value = null;
    }

    // Remount the uploader so PrimeVue clears its internal file list.
    fileUploadKey.value += 1;
};

const removeStoredImage = () => {
    if (!props.storedImageUrl) return;

    discardSelectedImage();
    props.form.remove_image = true;
};

const undoImageRemoval = () => {
    props.form.remove_image = false;
};

onBeforeUnmount(() => {
    if (newImagePreviewUrl.value) {
        URL.revokeObjectURL(newImagePreviewUrl.value);
    }
});

// ──────────────────────────────────────
// Variants editor
// ──────────────────────────────────────
const confirm = useConfirm();

// Generamos un ID local para que Vue no pierda el foco al escribir en los inputs paginados
let localIdCounter = 0;

const variantSearch = ref('');
const first = ref(0);
const rows = ref(10);

const filteredVariants = computed(() => {
    if (!variantSearch.value.trim()) return props.form.variants;

    const term = variantSearch.value.toLowerCase().trim();

    return props.form.variants.filter(variant => (variant.name ?? '').toLowerCase().includes(term));
});

const paginatedVariants = computed(() => filteredVariants.value.slice(first.value, first.value + rows.value));

const onPage = (event) => {
    first.value = event.first;
    rows.value = event.rows;
};

// Si busca algo, regresamos a la primera página
watch(variantSearch, () => {
    first.value = 0;
});

// Activar variantes por defecto si cambia el switch
watch(() => props.form.has_variants, (hasVariants) => {
    if (hasVariants && props.form.variants.length === 0) {
        addVariant();
    }
});

const addVariant = () => {
    // Añadimos al inicio para que el usuario lo vea de inmediato
    props.form.variants.unshift({
        id: null,
        _localId: `new_${localIdCounter++}`,
        name: '',
        price: null,
        duration_estimate: '',
    });

    // Limpiamos búsqueda y mandamos a la primera página
    variantSearch.value = '';
    first.value = 0;
};

const confirmRemoveVariant = (event, variant) => {
    confirm.require({
        group: 'confirm-remove-variant',
        target: event.currentTarget,
        message: '¿Estás seguro de eliminar esta variante?',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'No',
        accept: () => {
            const index = props.form.variants.indexOf(variant);
            if (index === -1) return;

            props.form.variants.splice(index, 1);

            if (props.form.variants.length === 0) {
                props.form.has_variants = false;
            }
        },
    });
};
</script>

<template>
    <FormSectionCard title="Servicio" description="Nombre, categoría y precio que verá el cliente.">
        <template #action>
            <Button type="button" label="Categorías" icon="pi pi-cog" text size="small" severity="secondary"
                @click="emit('open-categories')" />
        </template>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="service-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre del servicio *
                </label>
                <InputText id="service-name" v-model="form.name" fluid autofocus placeholder="Ej: Cambio de pantalla" />
                <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                    {{ form.errors.name }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="service-category" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Categoría *
                </label>
                <Select id="service-category" v-model="form.category_id" :options="categories" optionLabel="name"
                    optionValue="id" placeholder="Selecciona una categoría" filter fluid />
                <Message v-if="form.errors.category_id" severity="error" variant="simple" size="small">
                    {{ form.errors.category_id }}
                </Message>
            </div>

            <div class="flex items-start gap-3 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] p-3 sm:col-span-2">
                <ToggleSwitch v-model="form.has_variants" inputId="service-has-variants" class="shrink-0" />
                <div class="min-w-0">
                    <label for="service-has-variants"
                        class="text-sm font-semibold text-gray-900 dark:text-white cursor-pointer select-none m-0">
                        Este servicio tiene varias presentaciones
                    </label>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                        Actívalo si el precio o la duración cambian según el modelo o la calidad.
                    </p>
                </div>
            </div>

            <template v-if="!form.has_variants">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="service-base-price"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Precio base *
                    </label>
                    <InputNumber id="service-base-price" v-model="form.base_price" mode="currency" currency="MXN"
                        locale="es-MX" fluid placeholder="$0.00" class="[&_input]:!text-2xl [&_input]:!font-light" />
                    <Message v-if="form.errors.base_price" severity="error" variant="simple" size="small">
                        {{ form.errors.base_price }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="service-duration"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Duración estimada
                    </label>
                    <InputText id="service-duration" v-model="form.duration_estimate" fluid
                        placeholder="Ej: 1-2 horas, 3 días hábiles" />
                    <Message v-if="form.errors.duration_estimate" severity="error" variant="simple" size="small">
                        {{ form.errors.duration_estimate }}
                    </Message>
                </div>
            </template>
        </div>

        <DisclosurePills v-model="openPills" :pills="descriptionPills" v-slot="{ isOpen }">
            <div v-if="isOpen('description')" class="mt-4 flex flex-col gap-1.5">
                <label for="service-description" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Descripción
                </label>
                <Editor v-model="form.description" editorStyle="height: 150px" />
                <Message v-if="form.errors.description" severity="error" variant="simple" size="small">
                    {{ form.errors.description }}
                </Message>
            </div>
        </DisclosurePills>
    </FormSectionCard>

    <FormSectionCard v-if="form.has_variants" title="Variantes"
        description="Cada presentación con su propio precio y duración.">
        <template #action>
            <Button type="button" label="Añadir" icon="pi pi-plus" size="small" severity="secondary" outlined
                @click="addVariant" />
        </template>

        <div class="flex flex-col gap-3">
            <IconField v-if="form.variants.length > 3" iconPosition="left">
                <InputIcon class="pi pi-search" />
                <InputText v-model="variantSearch" placeholder="Buscar variante o modelo" fluid />
            </IconField>

            <Paginator v-if="filteredVariants.length > rows" :rows="rows" :totalRecords="filteredVariants.length"
                :first="first" :rowsPerPageOptions="[10, 25, 50, 100]" @page="onPage" />

            <p v-if="filteredVariants.length === 0" class="m-0 py-4 text-center text-sm italic text-gray-500">
                No hay variantes que coincidan con la búsqueda.
            </p>

            <div v-for="variant in paginatedVariants" :key="variant._localId"
                class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-3 md:flex-row md:items-center dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <div class="flex min-w-0 flex-col gap-1.5 md:w-5/12">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Nombre de la variante *
                    </label>
                    <InputText v-model="variant.name" placeholder="Ej: iPhone 11 - OLED" fluid />
                    <Message v-if="form.errors[`variants.${form.variants.indexOf(variant)}.name`]" severity="error"
                        variant="simple" size="small">
                        {{ form.errors[`variants.${form.variants.indexOf(variant)}.name`] }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5 md:w-3/12">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Precio *</label>
                    <InputNumber v-model="variant.price" mode="currency" currency="MXN" locale="es-MX"
                        placeholder="$0.00" fluid />
                    <Message v-if="form.errors[`variants.${form.variants.indexOf(variant)}.price`]" severity="error"
                        variant="simple" size="small">
                        {{ form.errors[`variants.${form.variants.indexOf(variant)}.price`] }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5 md:w-3/12">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Duración</label>
                    <InputText v-model="variant.duration_estimate" placeholder="Ej: 2 hrs" fluid />
                </div>

                <div class="flex justify-end md:w-1/12">
                    <Button type="button" icon="pi pi-trash" severity="danger" text rounded
                        aria-label="Eliminar variante" v-tooltip.top="'Eliminar variante'"
                        @click="confirmRemoveVariant($event, variant)" />
                </div>
            </div>

            <Message v-if="form.errors.variants" severity="error" variant="simple" size="small">
                {{ form.errors.variants }}
            </Message>

            <Paginator v-if="filteredVariants.length > rows && paginatedVariants.length > 5" :rows="rows"
                :totalRecords="filteredVariants.length" :first="first" :rowsPerPageOptions="[10, 25, 50, 100]"
                @page="onPage" />
        </div>
    </FormSectionCard>

    <FormSectionCard title="Disponibilidad y factura" description="Dónde se ofrece y cómo se factura este servicio.">
        <div class="flex min-w-0 flex-col gap-1.5">
            <label for="service-branches" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                Disponible en sucursales
            </label>
            <MultiSelect id="service-branches" v-model="form.branch_ids" :options="branches" optionLabel="name"
                optionValue="id" placeholder="Selecciona las sucursales" display="chip" fluid />
            <Message v-if="form.errors.branch_ids" severity="error" variant="simple" size="small">
                {{ form.errors.branch_ids }}
            </Message>
        </div>

        <div v-if="hasOnlineStore"
            class="mt-4 flex items-start justify-between gap-4 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
            <div class="min-w-0">
                <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">Mostrar en tienda en línea</p>
                <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    Aparece en tu tienda pública para que tus clientes lo soliciten.
                </p>
            </div>
            <ToggleSwitch v-model="form.show_online" class="shrink-0" aria-label="Mostrar en tienda en línea" />
        </div>

        <DisclosurePills v-if="hasBilling" v-model="openPills" :pills="fiscalPills" v-slot="{ isOpen }">
            <div v-if="isOpen('sat')" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="service-sat-product-code"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Clave de servicio (SAT)
                    </label>
                    <InputText id="service-sat-product-code" v-model="form.sat_product_code" maxlength="8" fluid
                        placeholder="01010101" />
                    <Message v-if="form.errors.sat_product_code" severity="error" variant="simple" size="small">
                        {{ form.errors.sat_product_code }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="service-sat-unit-code"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Clave de unidad (SAT)
                    </label>
                    <Select id="service-sat-unit-code" v-model="form.sat_unit_code" :options="satUnitOptions"
                        optionLabel="label" optionValue="value" placeholder="Selecciona" filter showClear fluid />
                    <Message v-if="form.errors.sat_unit_code" severity="error" variant="simple" size="small">
                        {{ form.errors.sat_unit_code }}
                    </Message>
                </div>
            </div>
        </DisclosurePills>
    </FormSectionCard>

    <FormSectionCard title="Imagen del servicio" description="Se muestra en el catálogo y en la tienda en línea.">
        <div class="flex flex-col gap-3">
            <div v-if="displayedImageUrl"
                class="flex w-max max-w-full items-center gap-4 rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <img :src="displayedImageUrl" alt="Imagen del servicio"
                    class="h-20 w-20 rounded-xl border border-gray-200 object-cover dark:border-[#3a3a3a]" />
                <div class="flex flex-col items-start gap-1">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">
                        {{ form.image ? 'Nueva imagen' : 'Imagen actual' }}
                    </span>
                    <Button v-if="form.image" type="button" label="Descartar" icon="pi pi-times" severity="secondary"
                        text size="small" @click="discardSelectedImage" />
                    <Button v-else type="button" label="Quitar imagen" icon="pi pi-trash" severity="danger" text
                        size="small" @click="removeStoredImage" />
                </div>
            </div>

            <div v-if="form.remove_image"
                class="flex flex-wrap items-center gap-3 rounded-2xl border border-amber-100 bg-amber-50 p-3 dark:border-amber-900/40 dark:bg-amber-900/20">
                <i class="pi pi-exclamation-triangle !text-sm text-amber-600 dark:text-amber-400" aria-hidden="true"></i>
                <p class="m-0 min-w-0 flex-1 text-xs text-amber-700 dark:text-amber-300">
                    La imagen se eliminará al guardar los cambios.
                </p>
                <Button type="button" label="Deshacer" severity="secondary" text size="small"
                    @click="undoImageRemoval" />
            </div>

            <FileUpload :key="fileUploadKey" :select="onImageSelect" :auto="true" :customUpload="true" accept="image/*"
                :showUploadButton="false" :showCancelButton="false">
                <template #empty>
                    <p class="m-0 text-sm text-gray-500">
                        {{ displayedImageUrl
                            ? 'Arrastra una imagen para reemplazarla.'
                            : 'Arrastra una imagen aquí o haz clic para seleccionar.' }}
                    </p>
                </template>
            </FileUpload>

            <Message v-if="form.errors.image" severity="error" variant="simple" size="small">
                {{ form.errors.image }}
            </Message>
        </div>
    </FormSectionCard>

    <ConfirmPopup group="confirm-remove-variant" />
</template>
