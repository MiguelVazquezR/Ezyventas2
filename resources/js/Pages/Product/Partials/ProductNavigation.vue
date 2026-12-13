<script setup>
import { ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

/**
 * Segmented switch between the local catalogue and the global base catalogue.
 * The active segment follows the page that renders the control, so it never
 * claims to be somewhere else.
 */
const page = usePage();

const currentView = ref(
    page.component.startsWith('Product/BaseCatalog') ? 'base_catalog' : 'my_products',
);

const productTypeOptions = ref([
    { label: 'Mis productos', value: 'my_products', route: 'products.index' },
    { label: 'Catálogo base', value: 'base_catalog', route: 'products.base-catalog.index' },
]);

const goTo = (event) => {
    const target = productTypeOptions.value.find((option) => option.value === event.value);

    if (!target) return;

    router.get(route(target.route));
};
</script>

<template>
    <div class="flex w-full">
        <SelectButton v-model="currentView" :options="productTypeOptions" optionLabel="label" optionValue="value"
            :allowEmpty="false" class="w-full sm:w-auto" @change="goTo" />
    </div>
</template>

