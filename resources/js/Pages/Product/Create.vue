<script setup>
import { ref } from 'vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ManageCategoriesModal from '@/Components/ManageCategoriesModal.vue';
import ManageBrandsModal from '@/Components/ManageBrandsModal.vue';
import ManageProvidersModal from '@/Components/ManageProvidersModal.vue';
import ManageAttributesModal from './Partials/ManageAttributesModal.vue';

import IdentityCard from './Partials/Create/IdentityCard.vue';
import PricingCard from './Partials/Create/PricingCard.vue';
import InventoryCard from './Partials/Create/InventoryCard.vue';
import VariantsCard from './Partials/Create/VariantsCard.vue';

const props = defineProps({
    categories: Array,
    brands: Array,
    providers: Array,
    attributeDefinitions: Array,
    branches: Array,
    current_branch_id: Number,
    productLimitReached: Boolean,
});

// El payload no cambia: las tarjetas solo reorganizan cómo lo ve el comerciante.
const form = useForm({
    name: '',
    description: '',
    sku: '',
    sat_product_code: '',
    sat_unit_code: '',
    location: '',
    branch_ids: [props.current_branch_id],
    category_id: null,
    brand_id: null,
    provider_id: null,
    cost_price: null,
    selling_price: null,
    show_in_pos: true,
    show_online: false,
    online_price: null,
    is_featured: false,
    price_tiers: [],
    product_type: 'simple',
    current_stock: 0,
    min_stock: null,
    max_stock: null,
    measure_unit: 'Pza',
    variants_matrix: [],
    composite_items: [],
    general_images: [],
    variant_images: {},
});

// Modales de gestión de catálogos
const showCategoryModal = ref(false);
const showBrandModal = ref(false);
const showProviderModal = ref(false);
const showAttributesModal = ref(false);

const localCategories = ref([...props.categories]);
const localBrands = ref([...props.brands]);
const localProviders = ref([...props.providers]);
// Copia reactiva de los atributos: el modal notifica sus cambios y el generador de
// variantes se actualiza al instante sin recargar la página.
const localAttributeDefinitions = ref(props.attributeDefinitions.map((attribute) => ({ ...attribute })));

const handleNewCategory = (category) => {
    localCategories.value.push(category);
    form.category_id = category.id;
};

const handleCategoryUpdate = (category) => {
    const index = localCategories.value.findIndex((item) => item.id === category.id);

    if (index !== -1) {
        localCategories.value[index] = category;
    }
};

const handleCategoryDelete = (id) => {
    localCategories.value = localCategories.value.filter((item) => item.id !== id);

    if (form.category_id === id) {
        form.category_id = null;
    }
};

const handleNewBrand = (brand) => {
    localBrands.value.push(brand);
    form.brand_id = brand.id;
};

const handleBrandUpdate = (brand) => {
    const index = localBrands.value.findIndex((item) => item.id === brand.id);

    if (index !== -1) {
        localBrands.value[index] = brand;
    }
};

const handleBrandDelete = (id) => {
    localBrands.value = localBrands.value.filter((item) => item.id !== id);

    if (form.brand_id === id) {
        form.brand_id = null;
    }
};

const handleNewProvider = (provider) => {
    localProviders.value.push(provider);
    form.provider_id = provider.id;
};

const handleProviderUpdate = (provider) => {
    const index = localProviders.value.findIndex((item) => item.id === provider.id);

    if (index !== -1) {
        localProviders.value[index] = provider;
    }
};

const handleProviderDelete = (id) => {
    localProviders.value = localProviders.value.filter((item) => item.id !== id);

    if (form.provider_id === id) {
        form.provider_id = null;
    }
};

// Reemplaza únicamente los atributos de la categoría editada
const handleAttributesUpdated = ({ categoryId, attributes }) => {
    const otherCategories = localAttributeDefinitions.value.filter(
        (attribute) => Number(attribute.category_id) !== Number(categoryId),
    );

    localAttributeDefinitions.value = [...otherCategories, ...attributes]
        .sort((first, second) => first.name.localeCompare(second.name));
};

const submit = () => {
    // Se descartan los identificadores temporales que solo usa la interfaz
    form.transform((data) => ({
        ...data,
        variants_matrix: data.variants_matrix.map(({ _localId, ...rest }) => rest),
    })).post(route('products.store'));
};
</script>

<template>
    <Head title="Crear producto" />
    <AppLayout>
        <div v-if="productLimitReached"
            class="max-w-2xl mx-auto mt-6 bg-white dark:bg-[#232323] rounded-3xl border border-gray-200 dark:border-[#3a3a3a] p-8 text-center">
            <div class="mb-5 flex justify-center">
                <div class="w-20 h-20 rounded-full flex items-center justify-center bg-gray-100 dark:bg-[#1a1a1a]">
                    <i class="pi pi-lock !text-4xl text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                </div>
            </div>

            <h1 class="text-xl font-semibold text-gray-900 dark:text-white m-0">Límite de productos alcanzado</h1>
            <p class="text-sm text-gray-600 dark:text-gray-400 mt-2 mb-6 max-w-md mx-auto">
                Tu plan actual ya no permite más productos. Mejora tu suscripción para seguir ampliando el catálogo.
            </p>

            <div class="flex flex-col sm:flex-row justify-center gap-3">
                <Link :href="route('subscription.manage')">
                    <Button label="Mejorar suscripción" icon="pi pi-arrow-up" />
                </Link>
                <Link :href="route('products.index')">
                    <Button label="Volver al catálogo" icon="pi pi-arrow-left" severity="secondary" outlined />
                </Link>
            </div>
        </div>

        <template v-else>
            <div
                class="sticky top-16 z-10 -mx-3 px-3 py-3 mb-4 bg-page/95 backdrop-blur border-b border-gray-200 dark:border-[#3a3a3a]">
                <div class="max-w-2xl mx-auto flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2 h-2 rounded-full bg-accent-orange animate-pulse shrink-0"></span>
                        <h1 class="text-lg font-semibold text-gray-900 dark:text-white m-0 truncate">Nuevo producto
                        </h1>
                        <Tag v-if="form.isDirty" value="Sin guardar" severity="warn" />
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <Link :href="route('products.index')">
                            <Button type="button" label="Cancelar" text severity="secondary" />
                        </Link>
                        <Button type="button" label="Crear producto" icon="pi pi-check" :loading="form.processing"
                            @click="submit" />
                    </div>
                </div>
            </div>

            <form class="max-w-2xl mx-auto flex flex-col gap-4 pb-12" @submit.prevent="submit">
                <IdentityCard :form="form" :categories="localCategories" :brands="localBrands"
                    :providers="localProviders" @open-category="showCategoryModal = true"
                    @open-brand="showBrandModal = true" @open-provider="showProviderModal = true" />

                <PricingCard :form="form" />

                <InventoryCard :form="form" :branches="branches" />

                <VariantsCard :form="form" :attribute-definitions="localAttributeDefinitions"
                    @open-attributes="showAttributesModal = true" />
            </form>
        </template>

        <!-- Modales independientes -->
        <ManageCategoriesModal v-model:visible="showCategoryModal" categoryType="product" @created="handleNewCategory"
            @updated="handleCategoryUpdate" @deleted="handleCategoryDelete" />
        <ManageBrandsModal v-model:visible="showBrandModal" @created="handleNewBrand" @updated="handleBrandUpdate"
            @deleted="handleBrandDelete" />
        <ManageProvidersModal v-model:visible="showProviderModal" @created="handleNewProvider"
            @updated="handleProviderUpdate" @deleted="handleProviderDelete" />
        <ManageAttributesModal v-if="form.category_id" v-model:visible="showAttributesModal"
            :category-id="form.category_id" @updated="handleAttributesUpdated" />

    </AppLayout>
</template>
