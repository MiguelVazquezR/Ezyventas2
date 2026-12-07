<script setup>
import { computed, ref, watch } from 'vue';
import FormSectionCard from './FormSectionCard.vue';
import DisclosurePills from './DisclosurePills.vue';

const props = defineProps({
    form: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    brands: { type: Array, default: () => [] },
    providers: { type: Array, default: () => [] },
});

defineEmits(['open-category', 'open-brand', 'open-provider']);

const MAX_IMAGES = 5;

const measureUnits = ['Pza', 'Kg', 'Grs', 'Lts', 'Mts', 'Cm'];

const openPills = ref([]);

const pills = [
    { key: 'sku', label: 'SKU' },
    { key: 'description', label: 'Descripción' },
    { key: 'brand', label: 'Marca' },
    { key: 'provider', label: 'Proveedor' },
];

const images = computed(() => props.form.general_images || []);
const coverPreview = computed(() => images.value[0]?.objectURL || null);

// PrimeVue's basic uploader resets its internal list on every selection, so the
// previous photos are merged back and duplicates discarded.
const onImagesSelect = (event) => {
    const merged = [];

    [...images.value, ...event.files].forEach((file) => {
        const duplicated = merged.some((item) => item.name === file.name && item.size === file.size);

        if (!duplicated) {
            merged.push(file);
        }
    });

    props.form.general_images = merged.slice(0, MAX_IMAGES);
};

const removeImage = (index) => {
    const next = [...images.value];
    next.splice(index, 1);
    props.form.general_images = next;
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
        <div class="flex flex-col sm:flex-row gap-5">
            <div class="shrink-0 flex flex-col items-center gap-2">
                <div
                    class="w-28 h-28 rounded-2xl overflow-hidden flex items-center justify-center bg-gray-50 dark:bg-[#1a1a1a] border border-dashed border-gray-300 dark:border-[#3a3a3a]">
                    <img v-if="coverPreview" :src="coverPreview" alt="" class="w-full h-full object-cover" />

                    <div v-else class="flex flex-col items-center gap-1 text-gray-400">
                        <i class="pi pi-image !text-2xl" aria-hidden="true"></i>
                        <span class="text-3xs uppercase tracking-widest font-bold">Sin foto</span>
                    </div>
                </div>

                <FileUpload mode="basic" :multiple="true" :fileLimit="MAX_IMAGES" accept="image/*" :auto="false"
                    chooseLabel="Foto" @select="onImagesSelect" />

                <span class="text-3xs text-gray-500 dark:text-gray-400">{{ images.length }} de {{ MAX_IMAGES }}</span>
            </div>

            <div class="flex-1 min-w-0 flex flex-col gap-4">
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
                    <div class="flex flex-col gap-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <label for="product-category"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Categoría *
                            </label>
                            <Button type="button" label="Gestionar" icon="pi pi-cog" text size="small"
                                severity="secondary" @click="$emit('open-category')" />
                        </div>
                        <Select id="product-category" v-model="form.category_id" :options="categories"
                            optionLabel="name" optionValue="id" placeholder="Selecciona una categoría" filter fluid />
                        <Message v-if="form.errors.category_id" severity="error" variant="simple" size="small">
                            {{ form.errors.category_id }}
                        </Message>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="product-measure-unit"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Se vende por
                        </label>
                        <Select id="product-measure-unit" v-model="form.measure_unit" :options="measureUnits" fluid />
                        <Message v-if="form.errors.measure_unit" severity="error" variant="simple" size="small">
                            {{ form.errors.measure_unit }}
                        </Message>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="images.length" class="mt-4 flex flex-wrap items-center gap-3">
            <div v-for="(image, index) in images" :key="`${image.name}-${index}`" class="relative">
                <img :src="image.objectURL" :alt="image.name"
                    class="w-14 h-14 object-cover rounded-xl border border-gray-200 dark:border-[#3a3a3a]" />

                <Button icon="pi pi-times" rounded size="small" severity="danger" class="absolute -top-2 -right-2"
                    aria-label="Quitar foto" @click="removeImage(index)" />
            </div>
        </div>

        <Message v-if="form.errors.general_images" severity="error" variant="simple" size="small">
            {{ form.errors.general_images }}
        </Message>
        <template #footer>
            <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
                <div v-if="isOpen('sku')" class="mt-4 flex flex-col gap-1.5">
                    <label for="product-sku" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        SKU / Código interno
                    </label>
                    <InputText id="product-sku" v-model="form.sku" fluid placeholder="Ej: FUND-IP15-NEG" />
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
                    <div class="flex items-center justify-between gap-2">
                        <label for="product-brand"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Marca</label>
                        <Button type="button" label="Gestionar" icon="pi pi-cog" text size="small"
                            severity="secondary" @click="$emit('open-brand')" />
                    </div>
                    <Select id="product-brand" v-model="form.brand_id" :options="brands" optionLabel="name"
                        optionValue="id" placeholder="Selecciona una marca" filter showClear fluid />
                    <Message v-if="form.errors.brand_id" severity="error" variant="simple" size="small">
                        {{ form.errors.brand_id }}
                    </Message>
                </div>

                <div v-if="isOpen('provider')" class="mt-4 flex flex-col gap-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="product-provider"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Proveedor</label>
                        <Button type="button" label="Gestionar" icon="pi pi-cog" text size="small"
                            severity="secondary" @click="$emit('open-provider')" />
                    </div>
                    <Select id="product-provider" v-model="form.provider_id" :options="providers" optionLabel="name"
                        optionValue="id" placeholder="Selecciona un proveedor" filter showClear fluid />
                    <Message v-if="form.errors.provider_id" severity="error" variant="simple" size="small">
                        {{ form.errors.provider_id }}
                    </Message>
                </div>
            </DisclosurePills>
        </template>
    </FormSectionCard>
</template>
