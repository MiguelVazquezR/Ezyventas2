<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ManageCategoriesModal from '@/Components/ManageCategoriesModal.vue';
import ManageBrandsModal from '@/Components/ManageBrandsModal.vue';
import ManageProvidersModal from '@/Components/ManageProvidersModal.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';

// Las mismas tarjetas del alta: crear y editar comparten una sola interfaz.
import IdentityCard from './Partials/Create/IdentityCard.vue';
import PricingCard from './Partials/Create/PricingCard.vue';
import InventoryCard from './Partials/Create/InventoryCard.vue';
import VariantsCard from './Partials/Create/VariantsCard.vue';

const pad = (value) => String(value).padStart(2, '0');

// El formulario viaja como multipart (lleva archivos), así que la fecha se
// serializa a mano en lugar de confiar en cómo la convierte FormData.
const toDateTimeString = (date) =>
    date
        ? `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`
        : null;

const props = defineProps({
    product: Object,
    categories: Array,
    brands: Array,
    providers: Array,
    branches: Array,
});

// Todas las fotos del producto: la tarjeta de identidad se queda con las
// generales y la de variantes con las que llevan variant_key.
const productMedia = computed(() => props.product.media ?? []);

// Transformamos los product_attributes de la BD al formato del Frontend (variants_matrix)
const initialVariantsMatrix = (props.product.product_attributes || []).map((attribute) => ({
    id: attribute.id,
    _localId: `db_${attribute.id}`,
    attributes: attribute.attributes ?? {},
    sku: attribute.sku_suffix || '',
    location: attribute.location || '',
    selling_price_modifier: parseFloat(attribute.selling_price_modifier || 0),
    final_price:
        parseFloat(props.product.selling_price || 0) + parseFloat(attribute.selling_price_modifier || 0),
    current_stock: attribute.current_stock || 0,
    min_stock: attribute.min_stock !== undefined ? attribute.min_stock : null,
    max_stock: attribute.max_stock !== undefined ? attribute.max_stock : null,
}));

// Inyección de la data de la Base de datos al formulario reactivo
const form = useForm({
    _method: 'PUT',
    name: props.product.name,
    description: props.product.description,
    sku: props.product.sku,
    sat_product_code: props.product.sat_product_code || '',
    sat_unit_code: props.product.sat_unit_code || '',
    location: props.product.location,
    branch_ids: props.product.branches ? props.product.branches.map((branch) => branch.id) : [],
    category_id: props.product.category_id,
    brand_id: props.product.brand_id,
    provider_id: props.product.provider_id,
    cost_price: props.product.cost_price ? parseFloat(props.product.cost_price) : null,
    show_in_pos: props.product.show_in_pos ?? true,
    show_online: props.product.show_online ?? false,
    online_price: props.product.online_price ? parseFloat(props.product.online_price) : null,
    is_featured: props.product.is_featured ?? false,
    selling_price: props.product.selling_price ? parseFloat(props.product.selling_price) : null,
    price_tiers: props.product.price_tiers || [],
    created_at: props.product.created_at ? new Date(props.product.created_at) : null,

    // Evaluación dinámica del tipo de producto incluyendo 'bulk' (Granel)
    product_type: props.product.is_bulk
        ? 'bulk'
        : props.product.composite_items && props.product.composite_items.length > 0
            ? 'composite'
            : props.product.product_attributes?.length > 0
                ? 'variant'
                : 'simple',

    current_stock: props.product.current_stock,
    min_stock: props.product.min_stock,
    max_stock: props.product.max_stock,
    measure_unit: props.product.measure_unit || 'Pza',
    variants_matrix: initialVariantsMatrix,

    // Inyección de componentes del kit
    composite_items: props.product.composite_items || [],

    general_images: [],
    variant_images: {},
    variant_image_keys: [],
    deleted_media_ids: [], // Arreglo vital para borrar fotos existentes
});

// Modales de gestión de catálogos
const showCategoryModal = ref(false);
const showBrandModal = ref(false);
const showProviderModal = ref(false);

const localCategories = ref([...props.categories]);
const localBrands = ref([...props.brands]);
const localProviders = ref([...props.providers]);

// Callbacks de los modales: lo recién creado queda seleccionado al instante.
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

const submit = () => {
    form.transform((data) => ({
        ...data,
        // Los identificadores temporales solo existen para que Vue pueda pintar
        // las filas; el precio final se recalcula en el servidor.
        variants_matrix: data.variants_matrix.map(({ _localId, final_price, ...rest }) => rest),
        created_at: toDateTimeString(data.created_at),
        price_tiers: (data.price_tiers || [])
            .filter((tier) => tier.min_quantity > 1 && tier.price > 0)
            .sort((a, b) => a.min_quantity - b.min_quantity),
    })).post(route('products.update', props.product.id), { preserveScroll: true });
};

const cancel = () => router.visit(route('products.show', props.product.id));
</script>

<template>
    <Head :title="`Editar: ${form.name}`" />
    <AppLayout>
        <FormActionBar :title="`Editar: ${form.name}`" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Guardar cambios" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <IdentityCard :form="form" :categories="localCategories" :brands="localBrands"
                :providers="localProviders" :media="productMedia" show-created-at
                @open-category="showCategoryModal = true" @open-brand="showBrandModal = true"
                @open-provider="showProviderModal = true" />

            <PricingCard :form="form" />

            <InventoryCard :form="form" :branches="branches" />

            <VariantsCard :form="form" :product-media="productMedia" />
        </form>

        <!-- Modales independientes -->
        <ManageCategoriesModal v-model:visible="showCategoryModal" categoryType="product" @created="handleNewCategory"
            @updated="handleCategoryUpdate" @deleted="handleCategoryDelete" />
        <ManageBrandsModal v-model:visible="showBrandModal" @created="handleNewBrand" @updated="handleBrandUpdate"
            @deleted="handleBrandDelete" />
        <ManageProvidersModal v-model:visible="showProviderModal" @created="handleNewProvider"
            @updated="handleProviderUpdate" @deleted="handleProviderDelete" />
    </AppLayout>
</template>