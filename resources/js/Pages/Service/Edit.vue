<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import ManageCategoriesModal from '@/Components/ManageCategoriesModal.vue';
import ServiceForm from './Partials/ServiceForm.vue';

const props = defineProps({
    service: Object,
    categories: Array,
    branches: Array,
});

const hasBilling = computed(() => usePage().props.auth.active_modules?.includes('module_billing'));
const hasOnlineStore = computed(() => usePage().props.auth.active_modules?.includes('module_online_store'));

const storedImageUrl = computed(() =>
    props.service.media && props.service.media.length > 0 ? props.service.media[0].original_url : null
);

// Variants keep their _localId so Vue does not lose focus while typing.
const initVariants = () => {
    if (!props.service.variants) return [];

    return JSON.parse(JSON.stringify(props.service.variants)).map(variant => ({
        ...variant,
        _localId: `db_${variant.id}`,
    }));
};

const form = useForm({
    _method: 'PUT',
    name: props.service.name,
    description: props.service.description,
    category_id: props.service.category_id,
    base_price: props.service.base_price,
    duration_estimate: props.service.duration_estimate,
    show_online: props.service.show_online,
    image: null,
    remove_image: false,
    sat_product_code: props.service.sat_product_code || '',
    sat_unit_code: props.service.sat_unit_code || '',
    branch_ids: props.service.branches.map(branch => branch.id),
    has_variants: props.service.variants && props.service.variants.length > 0,
    variants: initVariants(),
});

// ──────────────────────────────────────
// Categories (inline management)
// ──────────────────────────────────────
const localCategories = ref([...props.categories]);
const showCategoryModal = ref(false);

const handleNewCategory = (newCategory) => {
    localCategories.value.push(newCategory);
    form.category_id = newCategory.id;
};

const handleCategoryUpdate = (updatedCategory) => {
    const index = localCategories.value.findIndex(category => category.id === updatedCategory.id);
    if (index !== -1) {
        localCategories.value[index] = updatedCategory;
    }
};

const handleCategoryDelete = (deletedCategoryId) => {
    localCategories.value = localCategories.value.filter(category => category.id !== deletedCategoryId);
    if (form.category_id === deletedCategoryId) {
        form.category_id = null;
    }
};

// ──────────────────────────────────────
// Submit
// ──────────────────────────────────────
const submit = () => {
    if (form.has_variants) {
        form.base_price = 0;
        form.duration_estimate = null;
    } else {
        form.variants = [];
    }

    // Strip the client only key before sending the payload.
    form.transform((data) => ({
        ...data,
        variants: data.variants.map(({ _localId, ...rest }) => rest),
    })).post(route('services.update', props.service.id));
};

const cancel = () => router.visit(route('services.index'));
</script>

<template>
    <Head :title="`Editar ${service.name}`" />
    <AppLayout>
        <FormActionBar :title="`Editar ${service.name}`" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Guardar cambios" submit-label-compact="Guardar" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <ServiceForm :form="form" :categories="localCategories" :branches="branches" :has-billing="hasBilling"
                :has-online-store="hasOnlineStore" :stored-image-url="storedImageUrl"
                @open-categories="showCategoryModal = true" />
        </form>

        <ManageCategoriesModal v-model:visible="showCategoryModal" categoryType="service" @created="handleNewCategory"
            @updated="handleCategoryUpdate" @deleted="handleCategoryDelete" />
    </AppLayout>
</template>
