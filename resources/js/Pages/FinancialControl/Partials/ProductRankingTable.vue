<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    rows: { type: Array, default: () => [] },
    sort: { type: String, default: 'sales' },
    max: {
        type: Object,
        default: () => ({ sales: 0, quantity: 0, profit: 0 }),
    },
    canViewProducts: { type: Boolean, default: false },
});

const emit = defineEmits(['sort-change', 'open-product']);

const sortOptions = [
    { label: 'Ventas', value: 'sales' },
    { label: 'Cantidad', value: 'quantity' },
    { label: 'Ganancia', value: 'profit' },
];

const quantityFormatter = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 3 });

const tablePt = computed(() => ({
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-2xs uppercase tracking-widest font-bold py-3 px-3' },
    bodyRow: {
        class: `transition-colors text-sm ${props.canViewProducts ? 'cursor-pointer' : ''}`,
    },
    bodyCell: { class: 'py-3 px-3' },
}));

const selectButtonPt = {
    root: {
        class: '!bg-gray-100 dark:!bg-[#1a1a1a] !border-0 !rounded-full !p-1',
    },
};

const progress = (row) => {
    const max = Number(props.max?.[props.sort]) || 0;

    if (max <= 0) {
        return 0;
    }

    return Math.min(100, Math.max(0, (Number(row[props.sort]) / max) * 100));
};

const quantityLabel = (row) => {
    const value = quantityFormatter.format(Number(row.quantity) || 0);

    return Number(row.quantity) === 1 ? '1 pieza' : `${value} piezas`;
};

const marginClass = (margin) => {
    const value = Number(margin) || 0;

    if (value < 0) {
        return 'text-red-500';
    }

    if (value >= 40) {
        return 'text-accent-green-strong dark:text-accent-green';
    }

    if (value >= 20) {
        return 'text-amber-600 dark:text-amber-400';
    }

    return 'text-gray-600 dark:text-gray-400';
};

const openProduct = (event) => {
    if (!props.canViewProducts || !event?.data?.id) {
        return;
    }

    emit('open-product', event.data.id);
};
</script>

<template>
    <FormSectionCard
        title="Ranking de productos"
        description="Toca un producto para ver su ficha completa."
    >
        <template #action>
            <SelectButton
                :model-value="sort"
                :options="sortOptions"
                option-label="label"
                option-value="value"
                :allow-empty="false"
                :pt="selectButtonPt"
                @update:modelValue="emit('sort-change', $event)"
            />
        </template>

        <DataTable
            :value="rows"
            data-key="id"
            :row-hover="true"
            responsive-layout="scroll"
            :pt="tablePt"
            @row-click="openProduct"
        >
            <Column header="#" style="width: 3.5rem">
                <template #body="{ index }">
                    <span class="font-mono text-sm text-gray-500 dark:text-gray-400">{{ index + 1 }}</span>
                </template>
            </Column>

            <Column header="Producto" style="min-width: 18rem">
                <template #body="{ data }">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-2xl overflow-hidden shrink-0 bg-product-image dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-center">
                            <img v-if="data.image" :src="data.image" :alt="data.name" class="w-full h-full object-contain p-1" loading="lazy" />
                            <i v-else class="pi pi-box !text-xs text-gray-400"></i>
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white m-0 truncate">{{ data.name }}</p>
                            <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-0.5 truncate">{{ data.category }}</p>
                            <div class="mt-1.5 h-1.5 w-full max-w-[12rem] rounded-full bg-gray-100 dark:bg-[#2a2a2a] overflow-hidden">
                                <div class="h-full rounded-full bg-accent-orange transition-[width] duration-300" :style="{ width: `${progress(data)}%` }"></div>
                            </div>
                        </div>
                    </div>
                </template>
            </Column>

            <Column field="quantity" header="Vendidos" style="width: 8rem">
                <template #header>
                    <span class="block w-full text-right">Vendidos</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm text-gray-700 dark:text-gray-300 tabular-nums">
                        {{ quantityLabel(data) }}
                    </span>
                </template>
            </Column>

            <Column field="sales" header="Ventas" style="width: 9rem">
                <template #header>
                    <span class="block w-full text-right">Ventas</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm font-medium text-gray-900 dark:text-white tabular-nums">
                        {{ formatCurrency(data.sales) }}
                    </span>
                </template>
            </Column>

            <Column field="profit" header="Ganancia" style="width: 9rem">
                <template #header>
                    <span class="block w-full text-right">Ganancia</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm font-medium tabular-nums" :class="marginClass(data.profit)">
                        {{ formatCurrency(data.profit) }}
                    </span>
                </template>
            </Column>

            <Column field="margin" header="Margen" style="width: 7rem">
                <template #header>
                    <span class="block w-full text-right">Margen</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm font-semibold tabular-nums" :class="marginClass(data.margin)">
                        {{ Number(data.margin).toFixed(1) }} %
                    </span>
                </template>
            </Column>

            <template #empty>
                <EmptyState
                    icon="pi pi-box"
                    title="Aún no hay productos vendidos"
                    description="Registra una venta en el punto de venta para llenar este ranking."
                />
            </template>
        </DataTable>
    </FormSectionCard>
</template>

