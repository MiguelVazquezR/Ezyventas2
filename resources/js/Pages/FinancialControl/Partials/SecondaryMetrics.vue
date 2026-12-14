<script setup>
import { computed } from 'vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    kpis: { type: Object, required: true },
    comparisonLabel: { type: String, default: 'el periodo anterior' },
});

const emit = defineEmits(['open-payments', 'open-expenses']);

const tiles = computed(() => [
    {
        key: 'payments',
        label: 'Pagos recibidos',
        description: 'Cobros completados',
        value: formatCurrency(props.kpis.payments.current),
        comparison: `vs ${formatCurrency(props.kpis.payments.previous)} de ${props.comparisonLabel}`,
        delta: props.kpis.payments.percentage_change,
        icon: 'pi pi-dollar',
        action: 'open-payments',
    },
    {
        key: 'expenses',
        label: 'Gastos del negocio',
        description: 'Egresos pagados',
        value: formatCurrency(props.kpis.expenses.current),
        comparison: `vs ${formatCurrency(props.kpis.expenses.previous)} de ${props.comparisonLabel}`,
        delta: props.kpis.expenses.percentage_change,
        icon: 'pi pi-arrow-up-right',
        action: 'open-expenses',
        invert: true,
    },
    {
        key: 'ticket',
        label: 'Ticket promedio',
        description: 'Monto por venta',
        value: formatCurrency(props.kpis.averageTicket.current),
        comparison: `vs ${formatCurrency(props.kpis.averageTicket.previous)} de ${props.comparisonLabel}`,
        delta: props.kpis.averageTicket.percentage_change,
        icon: 'pi pi-receipt',
    },
    {
        key: 'margin',
        label: 'Margen de utilidad',
        description: 'Ganancia del negocio / ventas',
        value: `${props.kpis.utilityMargin.current} %`,
        comparison: `vs ${props.kpis.utilityMargin.previous} % de ${props.comparisonLabel}`,
        delta: props.kpis.utilityMargin.change,
        icon: 'pi pi-percentage',
    },
]);

const deltaClass = (tile) => {
    if (tile.delta === null || tile.delta === undefined) {
        return 'text-gray-500 dark:text-gray-400';
    }

    const isPositive = tile.invert ? tile.delta <= 0 : tile.delta >= 0;

    return isPositive ? 'text-accent-green-strong dark:text-accent-green' : 'text-red-600 dark:text-red-400';
};
</script>

<template>
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        <button
            v-for="tile in tiles"
            :key="tile.key"
            type="button"
            class="text-left bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-3xl p-4 transition-colors hover:border-gray-300 dark:hover:border-gray-600"
            @click="tile.action ? emit(tile.action) : null"
        >
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">{{ tile.label }}</p>
                    <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-1">{{ tile.description }}</p>
                </div>

                <i :class="tile.icon" class="!text-sm text-gray-400"></i>
            </div>

            <p class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0 mt-2 tabular-nums">
                {{ tile.value }}
            </p>

            <p class="text-2xs m-0 mt-1 flex flex-wrap items-center gap-1 text-gray-500 dark:text-gray-400">
                <span class="font-bold" :class="deltaClass(tile)">
                    {{ tile.delta === null || tile.delta === undefined ? 'Sin comparación' : `${Math.abs(tile.delta).toLocaleString('es-MX', { maximumFractionDigits: 2 })} %` }}
                </span>
                <span>{{ tile.comparison }}</span>
            </p>
        </button>
    </div>
</template>
