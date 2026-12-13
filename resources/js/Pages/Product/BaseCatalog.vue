<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import ProductNavigation from './Partials/ProductNavigation.vue';
import { useDebounceFn } from '@vueuse/core';

const props = defineProps({
    products: Object,
    categories: Array,
    filters: Object,
    totalImportedCount: Number,
});

const page = usePage();

// The filters live in the URL: the list survives a refresh, the back button and
// a shared link, exactly like the products section.
const search = ref(props.filters?.search ?? '');
const selectedCategories = ref(
    (props.filters?.category_ids ?? [])
        .map((id) => Number(id))
        .filter((id) => Number.isFinite(id)),
);

const selectedProducts = ref([]);
const loadingImport = ref(false);

// The controller flashes success and warning through the layout; the only
// message this page renders is a rejected import.
const importError = computed(() => page.props.errors?.products ?? '');

const rows = computed(() => props.products?.data ?? []);

const hasFilters = computed(() => Boolean(search.value.trim()) || selectedCategories.value.length > 0);

/** Base products of this page that can still be imported. */
const importableIds = computed(() => rows.value.filter((item) => !item.is_imported).map((item) => item.id));

const allPageSelected = computed(
    () => importableIds.value.length > 0 && importableIds.value.every((id) => selectedProducts.value.includes(id)),
);

const isSelected = (id) => selectedProducts.value.includes(id);

const cardClass = (item) => {
    if (isSelected(item.id)) {
        return 'cursor-pointer border-accent-orange bg-accent-orange-soft/30 dark:bg-accent-orange-soft/10';
    }

    if (item.is_imported) {
        return 'border-gray-200 dark:border-[#3a3a3a]';
    }

    return 'cursor-pointer border-gray-200 hover:border-gray-300 dark:border-[#3a3a3a] dark:hover:border-gray-600';
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

const formatNumber = (value) => new Intl.NumberFormat('es-MX').format(Number(value) || 0);

const fetchProducts = (pageNumber = 1) => {
    router.get(route('products.base-catalog.index'), {
        search: search.value.trim() || undefined,
        category_ids: selectedCategories.value,
        page: pageNumber,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Typing waits a beat so a name is not searched letter by letter.
const onSearch = useDebounceFn(() => fetchProducts(1), 400);

const clearFilters = () => {
    search.value = '';
    selectedCategories.value = [];

    fetchProducts(1);
};

const toggleSelection = (id) => {
    const index = selectedProducts.value.indexOf(id);

    if (index === -1) {
        selectedProducts.value.push(id);

        return;
    }

    selectedProducts.value.splice(index, 1);
};

const toggleSelectAllPage = () => {
    if (allPageSelected.value) {
        selectedProducts.value = selectedProducts.value.filter((id) => !importableIds.value.includes(id));

        return;
    }

    importableIds.value.forEach((id) => {
        if (!selectedProducts.value.includes(id)) {
            selectedProducts.value.push(id);
        }
    });
};

const clearSelection = () => {
    selectedProducts.value = [];
};

// Success and warning come from the controller as flash messages, so the layout
// already shows them: only the selection is reset here.
const importProducts = () => {
    if (!selectedProducts.value.length) return;

    loadingImport.value = true;

    router.post(route('products.base-catalog.import'), {
        products: selectedProducts.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            selectedProducts.value = [];
        },
        onFinish: () => {
            loadingImport.value = false;
        },
    });
};

const onPageChange = (event) => fetchProducts(event.page + 1);
</script>

<template>
    <AppLayout title="Catálogo base">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-4 pb-32">
            <PageHeader title="Catálogo base" />

            <ProductNavigation />

            <FormSectionCard title="Busca en el catálogo base"
                description="Productos globales listos para importar a tu inventario.">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="base-catalog-search"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Nombre o SKU
                        </label>
                        <IconField iconPosition="left">
                            <InputIcon class="pi pi-search !text-sm" />
                            <InputText id="base-catalog-search" v-model="search" fluid class="!pl-10"
                                placeholder="Ej: playera o FUND-IP15" autocomplete="off" @input="onSearch" />
                        </IconField>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="base-catalog-categories"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Categorías
                        </label>
                        <MultiSelect id="base-catalog-categories" v-model="selectedCategories" :options="categories"
                            optionLabel="name" optionValue="id" placeholder="Todas las categorías" filter fluid
                            display="chip" :maxSelectedLabels="2" @change="fetchProducts(1)" />
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-end gap-6 border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                    <div>
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">En tu inventario</p>
                        <p class="m-0 text-2xl font-light tracking-tight text-gray-900 dark:text-white">
                            {{ formatNumber(totalImportedCount) }}
                        </p>
                    </div>

                    <div>
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Resultados</p>
                        <p class="m-0 text-2xl font-light tracking-tight text-gray-900 dark:text-white">
                            {{ formatNumber(products.total) }}
                        </p>
                    </div>

                    <Button v-if="hasFilters" label="Limpiar filtros" icon="pi pi-filter-slash" text size="small"
                        severity="secondary" class="ml-auto !rounded-full" @click="clearFilters" />
                </div>
            </FormSectionCard>

            <FormSectionCard title="Productos base"
                :description="products.total ? `${formatNumber(products.total)} productos disponibles en el catálogo global.` : ''">
                <template v-if="importableIds.length" #action>
                    <Button :label="allPageSelected ? 'Quitar selección' : 'Seleccionar página'"
                        :icon="allPageSelected ? 'pi pi-times' : 'pi pi-check-square'" text size="small"
                        severity="secondary" class="!rounded-full" @click="toggleSelectAllPage" />
                </template>

                <Message v-if="importError" severity="error" variant="simple" size="small" class="mb-4">
                    {{ importError }}
                </Message>

                <EmptyState v-if="!rows.length" icon="pi pi-box" title="Sin resultados"
                    :message="hasFilters ? 'No encontramos productos base con esta búsqueda.' : 'El catálogo base todavía no tiene productos.'">
                    <template v-if="hasFilters" #actions>
                        <Button label="Limpiar filtros" icon="pi pi-filter-slash" severity="secondary" outlined
                            size="small" @click="clearFilters" />
                    </template>
                </EmptyState>

                <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <article v-for="item in rows" :key="item.id"
                        class="flex flex-col overflow-hidden rounded-2xl border transition-colors"
                        :class="cardClass(item)" @click="!item.is_imported && toggleSelection(item.id)">
                        <div
                            class="relative flex h-32 shrink-0 items-center justify-center border-b border-gray-200 bg-product-image p-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <img v-if="item.image_url" :src="item.image_url" :alt="item.name" loading="lazy"
                                class="h-full w-full object-contain" :class="item.is_imported ? 'opacity-60' : ''" />
                            <i v-else class="pi pi-image !text-2xl text-gray-400" aria-hidden="true"></i>

                            <span v-if="item.is_imported"
                                class="absolute right-2 top-2 rounded-full bg-accent-green-soft px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-accent-green-strong">
                                Ya en tu tienda
                            </span>

                            <div v-else class="absolute right-2 top-2">
                                <Checkbox binary :modelValue="isSelected(item.id)"
                                    :aria-label="`Seleccionar ${item.name}`"
                                    @update:modelValue="toggleSelection(item.id)" @click.stop />
                            </div>
                        </div>

                        <div class="flex flex-1 flex-col gap-1 p-3">
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                {{ item.category }}
                            </p>

                            <h3 class="m-0 line-clamp-2 text-sm font-medium text-gray-900 dark:text-white"
                                :title="item.name">
                                {{ item.name }}
                            </h3>

                            <div class="mt-auto flex items-end justify-between gap-2 pt-2">
                                <span
                                    class="min-w-0 truncate text-2xs uppercase tracking-widest font-bold text-gray-500">
                                    {{ item.sku || 'Sin SKU' }}
                                </span>

                                <span
                                    class="shrink-0 text-base font-light tracking-tight text-gray-900 dark:text-white">
                                    {{ formatCurrency(item.suggested_price) }}
                                </span>
                            </div>
                        </div>
                    </article>
                </div>

                <Paginator v-if="rows.length && products.total > products.per_page" :rows="products.per_page"
                    :totalRecords="products.total" :first="(products.current_page - 1) * products.per_page"
                    class="mt-4 !border-0 !bg-transparent" @page="onPageChange" />
            </FormSectionCard>

        </div>

        <!-- Import bar: only while something is selected -->
        <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-4 opacity-0"
            enter-to-class="translate-y-0 opacity-100" leave-active-class="transition duration-200 ease-in"
            leave-from-class="translate-y-0 opacity-100" leave-to-class="translate-y-4 opacity-0">
            <div v-if="selectedProducts.length"
                class="fixed inset-x-0 bottom-24 z-40 flex justify-center px-3 lg:bottom-8">
                <div
                    class="flex w-full max-w-xl items-center gap-3 rounded-full border border-gray-200 bg-white p-2 pl-4 shadow-2xl dark:border-[#3a3a3a] dark:bg-[#232323]">
                    <div class="flex min-w-0 items-center gap-2">
                        <span
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent-orange-soft text-sm font-bold text-accent-orange-strong">
                            {{ selectedProducts.length }}
                        </span>
                        <span
                            class="hidden truncate text-2xs uppercase tracking-widest font-bold text-gray-500 sm:inline">
                            productos seleccionados
                        </span>
                    </div>

                    <div class="ml-auto flex shrink-0 items-center gap-1.5">
                        <Button icon="pi pi-times" text rounded severity="secondary" aria-label="Limpiar selección"
                            v-tooltip.top="'Limpiar selección'" @click="clearSelection" />

                        <div class="hidden sm:flex">
                            <Button :label="loadingImport ? 'Importando…' : 'Importar al inventario'"
                                icon="pi pi-download" :loading="loadingImport" class="!rounded-full"
                                @click="importProducts" />
                        </div>

                        <div class="flex sm:hidden">
                            <Button :label="loadingImport ? 'Importando…' : 'Importar'" icon="pi pi-download"
                                :loading="loadingImport" class="!rounded-full" @click="importProducts" />
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </AppLayout>
</template>
