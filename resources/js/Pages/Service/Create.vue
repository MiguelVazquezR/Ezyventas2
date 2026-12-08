<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import ManageCategoriesModal from '@/Components/ManageCategoriesModal.vue';
import ServiceForm from './Partials/ServiceForm.vue';

const props = defineProps({
    categories: Array,
    current_branch_id: Number,
    branches: Array,
    serviceLimitReached: Boolean,
});

const hasBilling = computed(() => usePage().props.auth.active_modules?.includes('module_billing'));
const hasOnlineStore = computed(() => usePage().props.auth.active_modules?.includes('module_online_store'));

const form = useForm({
    name: '',
    description: '',
    category_id: null,
    base_price: null,
    duration_estimate: '',
    show_online: false,
    image: null,
    sat_product_code: '',
    sat_unit_code: '',
    has_variants: false,
    branch_ids: [props.current_branch_id],
    variants: [],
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
    })).post(route('services.store'));
};

const cancel = () => router.visit(route('services.index'));
</script>

<template>
    <Head title="Nuevo servicio" />
    <AppLayout>
        <template v-if="serviceLimitReached">
            <div
                class="mx-auto flex max-w-3xl flex-col items-center gap-3 rounded-3xl border border-gray-200 bg-white p-8 text-center dark:border-[#3a3a3a] dark:bg-[#232323]">
                <i class="pi pi-exclamation-triangle !text-5xl text-accent-orange" aria-hidden="true"></i>
                <h1 class="m-0 text-xl font-semibold text-gray-900 dark:text-white">Límite de servicios alcanzado</h1>
                <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                    Has alcanzado la cantidad máxima de servicios o variantes de tu plan actual.
                    Mejora tu suscripción para seguir ampliando tu catálogo.
                </p>
                <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                    <Link :href="route('services.index')">
                        <Button label="Volver al catálogo" severity="secondary" outlined class="!rounded-full" />
                    </Link>
                    <a :href="route('subscription.manage')" target="_blank" rel="noopener noreferrer">
                        <Button label="Mejorar mi plan" icon="pi pi-arrow-up" class="!rounded-full" />
                    </a>
                </div>
            </div>
        </template>

        <template v-else>
            <FormActionBar title="Nuevo servicio" :dirty="form.isDirty" :processing="form.processing"
                submit-label="Guardar servicio" submit-label-compact="Guardar" @submit="submit" @cancel="cancel" />

            <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
                <ServiceForm :form="form" :categories="localCategories" :branches="branches" :has-billing="hasBilling"
                    :has-online-store="hasOnlineStore" :stored-image-url="null"
                    @open-categories="showCategoryModal = true" />
            </form>
        </template>

        <ManageCategoriesModal v-model:visible="showCategoryModal" categoryType="service" @created="handleNewCategory"
            @updated="handleCategoryUpdate" @deleted="handleCategoryDelete" />
    </AppLayout>
</template>
