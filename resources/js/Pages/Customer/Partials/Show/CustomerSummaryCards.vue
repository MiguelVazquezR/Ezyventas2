<script setup>
import { computed } from 'vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    customer: { type: Object, required: true },
    summary: {
        type: Object,
        default: () => ({ count: 0, total: 0, items: 0, last_purchase_at: null, last_purchase_total: 0 }),
    },
});

const balanceClass = computed(() => {
    if (Number(props.customer.balance) > 0) {
        return 'text-accent-green-strong dark:text-accent-green';
    }

    if (Number(props.customer.balance) < 0) {
        return 'text-red-600 dark:text-red-400';
    }

    return 'text-gray-900 dark:text-white';
});

const purchasesHint = computed(() => {
    const count = Number(props.summary.count) || 0;

    return count === 1 ? '1 compra registrada' : `${count} compras registradas`;
});

const lastPurchaseDate = computed(() => {
    if (!props.summary.last_purchase_at) {
        return 'Sin compras registradas';
    }

    return new Date(props.summary.last_purchase_at).toLocaleDateString('es-MX', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
});

const itemsLabel = computed(() => {
    const items = Number(props.summary.items) || 0;
    const formatted = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 3 }).format(items);

    return items === 1 ? '1 artículo vendido' : `${formatted} artículos vendidos`;
});
</script>

<template>
    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <article class="bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-3xl p-5">
            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Saldo actual</p>
            <p class="text-3xl font-light tracking-tight m-0 mt-2 tabular-nums" :class="balanceClass">
                {{ formatCurrency(customer.balance) }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1">
                Crédito disponible {{ formatCurrency(customer.available_credit) }}
            </p>
        </article>

        <article class="bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-3xl p-5">
            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Total comprado</p>
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 mt-2 tabular-nums">
                {{ formatCurrency(summary.total) }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1">{{ purchasesHint }}</p>
        </article>

        <article class="bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-3xl p-5">
            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Compras</p>
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 mt-2 tabular-nums">
                {{ summary.count }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1">{{ itemsLabel }}</p>
        </article>

        <article class="bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-3xl p-5">
            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Última compra</p>
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 mt-2 tabular-nums">
                {{ formatCurrency(summary.last_purchase_total) }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1">{{ lastPurchaseDate }}</p>
        </article>
    </section>
</template>
