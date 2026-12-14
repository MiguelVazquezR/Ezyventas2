<script setup>
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    products: { type: Array, default: () => [] },
    reportUrl: { type: String, default: '' },
});

const quantityLabel = (quantity) => {
    const value = Number(quantity) || 0;
    const formatted = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 3 }).format(value);

    return value === 1 ? '1 pieza vendida' : `${formatted} piezas vendidas`;
};
</script>

<template>
    <FormSectionCard
        title="Lo más vendido"
        description="Productos con más piezas vendidas en el periodo"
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

        <ul v-if="products.length" class="m-0 p-0 list-none divide-y divide-gray-100 dark:divide-[#3a3a3a]">
            <li v-for="product in products" :key="product.id" class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                <div class="w-10 h-10 rounded-2xl bg-product-image dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-center shrink-0 overflow-hidden">
                    <img
                        v-if="product.image"
                        :src="product.image"
                        :alt="product.name"
                        loading="lazy"
                        class="h-full w-full object-contain p-1"
                    />
                    <i v-else class="pi pi-box !text-xs text-gray-400"></i>
                </div>

                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ product.name }}</p>
                    <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-0.5 truncate">
                        <span v-if="product.sku">{{ product.sku }} · </span>{{ quantityLabel(product.quantity) }}
                    </p>
                </div>

                <p class="text-sm font-semibold text-gray-900 dark:text-white m-0 tabular-nums">
                    {{ formatCurrency(product.total) }}
                </p>
            </li>
        </ul>

        <EmptyState
            v-else
            icon="pi pi-box"
            title="Aún no hay productos vendidos"
            description="Registra una venta en el punto de venta para llenar este reporte."
        />
    </FormSectionCard>
</template>
