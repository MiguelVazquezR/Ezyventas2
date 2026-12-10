<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';

const props = defineProps({
    form: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    brands: { type: Array, default: () => [] },
    providers: { type: Array, default: () => [] },
    // Fotos ya guardadas del producto. Solo llegan al editar: en el alta la
    // tarjeta trabaja exclusivamente con los archivos recién elegidos.
    media: { type: Array, default: () => [] },
    showCreatedAt: { type: Boolean, default: false },
});

const emit = defineEmits(['open-category', 'open-brand', 'open-provider']);

const MAX_IMAGES = 5;

const measureUnits = ['Pza', 'Kg', 'Grs', 'Lts', 'Mts', 'Cm'];

const openPills = ref([]);

const pills = [
    { key: 'sku', label: 'SKU' },
    { key: 'description', label: 'Descripción' },
    { key: 'brand', label: 'Marca' },
    { key: 'provider', label: 'Proveedor' },
];

// El botón de gestión vive dentro del desplegable de cada catálogo: así la
// etiqueta y el campo conservan su altura natural.
const categorySelect = ref(null);
const brandSelect = ref(null);
const providerSelect = ref(null);

const openCategoryManager = () => {
    categorySelect.value?.hide();
    emit('open-category');
};

const openBrandManager = () => {
    brandSelect.value?.hide();
    emit('open-brand');
};

const openProviderManager = () => {
    providerSelect.value?.hide();
    emit('open-provider');
};

const fileUpload = ref(null);

// The camera decodes one code and closes; the value lands in the SKU field.
const isScannerVisible = ref(false);

const handleScannedSku = (code) => {
    props.form.sku = String(code ?? '').trim();
    isScannerVisible.value = false;
};

const images = computed(() => props.form.general_images || []);

// Las fotos guardadas siguen visibles hasta que el servidor elimina el archivo:
// mientras el id esté en deleted_media_ids solo se marcan como descartadas.
const storedImages = computed(() =>
    props.media.filter(
        (item) =>
            item.collection_name === 'product-general-images' &&
            !(props.form.deleted_media_ids ?? []).includes(item.id),
    ),
);

const totalImages = computed(() => storedImages.value.length + images.value.length);

const remainingSlots = computed(() => Math.max(MAX_IMAGES - storedImages.value.length, 0));

const coverPreview = computed(
    () => images.value[0]?.objectURL ?? storedImages.value[0]?.original_url ?? null,
);

const imageLimitMessage = computed(() => `Puedes subir hasta ${MAX_IMAGES} fotos.`);

// El listado de miniaturas es la única fuente de verdad: cada selección se
// fusiona con las fotos ya elegidas y el selector nativo se vacía para que no
// conserve conteos viejos ("2 files" después de borrar).
const onImagesSelect = (event) => {
    const merged = [];

    [...images.value, ...event.files].forEach((file) => {
        const duplicated = merged.some((item) => item.name === file.name && item.size === file.size);

        if (!duplicated) {
            merged.push(file);
        }
    });

    props.form.general_images = merged.slice(0, remainingSlots.value);

    nextTick(() => fileUpload.value?.clear());
};

const removeImage = (index) => {
    const next = [...images.value];
    next.splice(index, 1);
    props.form.general_images = next;

    nextTick(() => fileUpload.value?.clear());
};

// Una foto guardada no se borra al instante: se marca y el servidor la elimina
// al guardar el producto.
const removeStoredImage = (id) => {
    props.form.deleted_media_ids ??= [];

    if (!props.form.deleted_media_ids.includes(id)) {
        props.form.deleted_media_ids.push(id);
    }
};

// Un error de validación nunca debe quedar oculto dentro de una píldora.
const revealPillOnError = (keys) => {
    keys.forEach((key) => {
        if (props.form.errors[key] && !openPills.value.includes(key)) {
            openPills.value.push(key);
        }
    });
};

watch(() => props.form.errors, () => revealPillOnError(['sku', 'description', 'brand_id', 'provider_id']), {
    deep: true,
});
</script>

<template>
    <FormSectionCard title="Identidad del producto"
        description="Con el nombre y la categoría ya puedes venderlo.">
        <div class="flex flex-col gap-5 sm:flex-row">
            <div class="shrink-0">
                <div
                    class="flex h-28 w-28 items-center justify-center overflow-hidden rounded-2xl border border-dashed border-gray-300 bg-product-image dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                    <img v-if="coverPreview" :src="coverPreview" alt="" class="h-full w-full object-cover" />

                    <div v-else class="flex flex-col items-center gap-1 text-gray-400">
                        <i class="pi pi-image !text-2xl" aria-hidden="true"></i>
                        <span class="text-3xs uppercase tracking-widest font-bold">Sin foto</span>
                    </div>
                </div>
            </div>

            <div class="flex min-w-0 flex-1 flex-col gap-4">
                <div class="flex flex-col gap-1.5">
                    <label for="product-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Nombre del producto *
                    </label>
                    <InputText id="product-name" v-model="form.name" fluid autofocus
                        placeholder="Ej: Funda de silicón" />
                    <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                        {{ form.errors.name }}
                    </Message>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <label for="product-category"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Categoría *
                        </label>
                        <Select id="product-category" ref="categorySelect" v-model="form.category_id"
                            :options="categories" optionLabel="name" optionValue="id"
                            placeholder="Selecciona una categoría" filter fluid>
                            <template #footer>
                                <div class="p-1 pt-2 border-t border-gray-200 dark:border-[#3a3a3a]">
                                    <Button type="button" label="Gestionar categorías" icon="pi pi-cog" text
                                        size="small" severity="secondary" fluid @click="openCategoryManager" />
                                </div>
                            </template>
                        </Select>
                        <Message v-if="form.errors.category_id" severity="error" variant="simple" size="small">
                            {{ form.errors.category_id }}
                        </Message>
                    </div>

                    <div class="flex min-w-0 flex-col gap-1.5">
                        <label for="product-measure-unit"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Se vende por
                        </label>
                        <Select id="product-measure-unit" v-model="form.measure_unit" :options="measureUnits" fluid />
                        <Message v-if="form.errors.measure_unit" severity="error" variant="simple" size="small">
                            {{ form.errors.measure_unit }}
                        </Message>
                    </div>

                    <!-- La fecha de alta se conserva al editar: no debe cambiar sola al guardar. -->
                    <div v-if="showCreatedAt" class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                        <label for="product-created-at"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Fecha y hora de alta
                        </label>
                        <DatePicker id="product-created-at" v-model="form.created_at" showTime hourFormat="24"
                            dateFormat="dd/mm/yy" fluid />
                        <Message v-if="form.errors.created_at" severity="error" variant="simple" size="small">
                            {{ form.errors.created_at }}
                        </Message>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <FileUpload ref="fileUpload" mode="basic" :multiple="true" :fileLimit="MAX_IMAGES" accept="image/*"
                        :auto="false" :invalidFileLimitMessage="imageLimitMessage" chooseLabel="Agregar fotos"
                        @select="onImagesSelect">
                        <template #filelabel>
                            <span class="text-xs text-gray-500 dark:text-gray-400">
                                {{ totalImages }} de {{ MAX_IMAGES }}
                            </span>
                        </template>
                    </FileUpload>

                    <span class="text-xs text-gray-500 dark:text-gray-400">JPG o PNG</span>
                </div>
            </div>
        </div>

        <div v-if="storedImages.length || images.length" class="mt-4 flex flex-wrap items-center gap-3">
            <div v-for="image in storedImages" :key="`stored-${image.id}`" class="relative">
                <img :src="image.original_url" alt=""
                    class="w-14 h-14 object-cover rounded-xl border border-gray-200 bg-product-image dark:border-[#3a3a3a]" />

                <Button icon="pi pi-times" rounded size="small" severity="danger" class="absolute -top-2 -right-2"
                    aria-label="Quitar foto" @click="removeStoredImage(image.id)" />
            </div>

            <div v-for="(image, index) in images" :key="`${image.name}-${index}`" class="relative">
                <img :src="image.objectURL" :alt="image.name"
                    class="w-14 h-14 object-cover rounded-xl border border-gray-200 bg-product-image dark:border-[#3a3a3a]" />

                <Button icon="pi pi-times" rounded size="small" severity="danger" class="absolute -top-2 -right-2"
                    aria-label="Quitar foto" @click="removeImage(index)" />
            </div>
        </div>

        <Message v-if="form.errors.general_images" severity="error" variant="simple" size="small">
            {{ form.errors.general_images }}
        </Message>
        <template #footer>
            <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedSku" />

            <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
                <div v-if="isOpen('sku')" class="mt-4 flex flex-col gap-1.5">
                    <label for="product-sku" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        SKU / Código interno
                    </label>
                    <div class="flex items-center gap-2">
                        <InputText id="product-sku" v-model="form.sku" fluid class="flex-1"
                            placeholder="Ej: FUND-IP15-NEG" />
                        <Button type="button" icon="pi pi-camera" severity="secondary" outlined rounded
                            aria-label="Escanear código con la cámara" v-tooltip.top="'Escanear con la cámara'"
                            @click="isScannerVisible = true" />
                    </div>
                    <Message v-if="form.errors.sku" severity="error" variant="simple" size="small">
                        {{ form.errors.sku }}
                    </Message>
                </div>

                <div v-if="isOpen('description')" class="mt-4 flex flex-col gap-1.5">
                    <label for="product-description"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Descripción
                    </label>
                    <Editor v-model="form.description" editorStyle="height: 150px" />
                    <Message v-if="form.errors.description" severity="error" variant="simple" size="small">
                        {{ form.errors.description }}
                    </Message>
                </div>

                <div v-if="isOpen('brand')" class="mt-4 flex flex-col gap-1.5">
                    <label for="product-brand"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Marca</label>
                    <Select id="product-brand" ref="brandSelect" v-model="form.brand_id" :options="brands"
                        optionLabel="name" optionValue="id" placeholder="Selecciona una marca" filter showClear fluid>
                        <template #footer>
                            <div class="p-1 pt-2 border-t border-gray-200 dark:border-[#3a3a3a]">
                                <Button type="button" label="Gestionar marcas" icon="pi pi-cog" text size="small"
                                    severity="secondary" fluid @click="openBrandManager" />
                            </div>
                        </template>
                    </Select>
                    <Message v-if="form.errors.brand_id" severity="error" variant="simple" size="small">
                        {{ form.errors.brand_id }}
                    </Message>
                </div>

                <div v-if="isOpen('provider')" class="mt-4 flex flex-col gap-1.5">
                    <label for="product-provider"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Proveedor</label>
                    <Select id="product-provider" ref="providerSelect" v-model="form.provider_id" :options="providers"
                        optionLabel="name" optionValue="id" placeholder="Selecciona un proveedor" filter showClear fluid>
                        <template #footer>
                            <div class="p-1 pt-2 border-t border-gray-200 dark:border-[#3a3a3a]">
                                <Button type="button" label="Gestionar proveedores" icon="pi pi-cog" text size="small"
                                    severity="secondary" fluid @click="openProviderManager" />
                            </div>
                        </template>
                    </Select>
                    <Message v-if="form.errors.provider_id" severity="error" variant="simple" size="small">
                        {{ form.errors.provider_id }}
                    </Message>
                </div>
            </DisclosurePills>
        </template>
    </FormSectionCard>
</template>
