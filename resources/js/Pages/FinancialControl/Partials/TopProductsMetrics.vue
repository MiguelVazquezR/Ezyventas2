<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    kpis: {
        type: Object,
        default: () => ({ products: 0, units: 0, sales: 0, profit: 0, margin: 0, tickets: 0 }),
    },
});

const quantityFormatter = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 3 });

const unitsLabel = computed(() => quantityFormatter.format(Number(props.kpis.units) || 0));

const productsHint = computed(() => {
    const tickets = Number(props.kpis.tickets) || 0;

    if (tickets === 0) {
        return 'Sin ventas con productos en el periodo';
    }

    return tickets === 1 ? 'En 1 venta del periodo' : `En ${tickets} ventas del periodo`;
});

const unitsHint = computed(() => {
    const products = Number(props.kpis.products) || 0;

    return products === 1 ? '1 producto único vendido' : `${products} productos únicos vendidos`;
});

const salesHint = computed(() => {
    const tickets = Number(props.kpis.tickets) || 0;

    if (tickets === 0) {
        return 'Ingreso bruto del periodo';
    }

    return `Ticket promedio de ${formatCurrency((Number(props.kpis.sales) || 0) / tickets)}`;
});

const profitHint = computed(() => `${Number(props.kpis.margin) || 0} % de margen promedio`);
</script>

<template>
    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <FormSectionCard title="Productos vendidos" class="h-full">
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums">
                {{ kpis.products }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-2">{{ productsHint }}</p>
        </FormSectionCard>

        <FormSectionCard title="Unidades vendidas" class="h-full">
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums">
                {{ unitsLabel }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-2">{{ unitsHint }}</p>
        </FormSectionCard>

        <FormSectionCard title="Ventas" class="h-full">
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums">
                {{ formatCurrency(kpis.sales) }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-2">{{ salesHint }}</p>
        </FormSectionCard>

        <FormSectionCard title="Ganancia" class="h-full">
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums">
                {{ formatCurrency(kpis.profit) }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-2">{{ profitHint }}</p>
        </FormSectionCard>
    </section>
</template>
