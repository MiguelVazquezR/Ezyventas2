<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    activeTab: {
        type: String,
        required: true,
        validator: (value) => ['sales', 'inventory'].includes(value),
    },
    salesUrl: { type: String, required: true },
    inventoryUrl: { type: String, required: true },
});

const tabs = computed(() => [
    { key: 'sales', label: 'Ventas', url: props.salesUrl },
    { key: 'inventory', label: 'Inventario', url: props.inventoryUrl },
]);
</script>

<template>
    <nav
        class="flex items-center gap-6 border-b border-gray-200 dark:border-[#3a3a3a]"
        aria-label="Secciones de reportes financieros"
    >
        <template v-for="tab in tabs" :key="tab.key">
            <span
                v-if="tab.key === activeTab"
                class="pb-2 -mb-px border-b-2 border-accent-orange text-sm font-semibold text-gray-900 dark:text-white cursor-default"
                aria-current="page"
            >
                {{ tab.label }}
            </span>

            <Link
                v-else
                :href="tab.url"
                class="pb-2 -mb-px border-b-2 border-transparent text-sm font-medium text-gray-500 hover:text-gray-700 dark:hover:text-gray-300 transition-colors"
            >
                {{ tab.label }}
            </Link>
        </template>
    </nav>
</template>
