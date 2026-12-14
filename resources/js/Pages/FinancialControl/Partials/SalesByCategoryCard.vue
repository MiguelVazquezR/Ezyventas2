<script setup>
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    categories: { type: Array, default: () => [] },
    reportUrl: { type: String, default: '' },
});
</script>

<template>
    <FormSectionCard
        title="Ventas por categoría"
        description="Participación de cada categoría sobre el total vendido"
        class="h-full"
    >
        <template #action>
            <Link
                v-if="reportUrl"
                :href="reportUrl"
                class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange"
            >
                Ver reporte
                <i class="pi pi-arrow-right !text-2xs"></i>
            </Link>
        </template>

        <ul v-if="categories.length" class="m-0 p-0 list-none divide-y divide-gray-100 dark:divide-[#3a3a3a]">
            <li v-for="category in categories" :key="category.name" class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                <div class="w-9 h-9 rounded-2xl bg-gray-100 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-center shrink-0">
                    <i class="pi pi-tag !text-xs text-gray-500"></i>
                </div>

                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ category.name }}</p>
                    <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                        {{ category.percentage.toLocaleString('es-MX', { maximumFractionDigits: 1 }) }} % del total
                    </p>
                </div>

                <p class="text-sm font-semibold text-gray-900 dark:text-white m-0 tabular-nums">
                    {{ formatCurrency(category.total) }}
                </p>
            </li>
        </ul>

        <EmptyState
            v-else
            icon="pi pi-chart-pie"
            title="Aún no hay ventas por categoría"
            description="Asigna una categoría a tus productos para ver la participación."
        />
    </FormSectionCard>
</template>
