<script setup>
import { computed, ref } from 'vue';

/**
 * Concept by concept breakdown of the drawer: opening float, cash sales and the
 * manual movements of the shift. Every concept that has movements can be opened
 * to see the receipts that build it up, so the cashier can audit the numbers
 * before typing the physical count.
 */
const props = defineProps({
    opening: { type: Number, default: 0 },
    expectedTotal: { type: Number, default: 0 },
    cashPayments: { type: Array, default: () => [] },
    inflows: { type: Array, default: () => [] },
    outflows: { type: Array, default: () => [] },
});

const openConcept = ref(null);

const toggleConcept = (key) => {
    openConcept.value = openConcept.value === key ? null : key;
};

const sumAmounts = (items) => items.reduce((total, item) => total + (Number(item.amount) || 0), 0);

const cashSales = computed(() => sumAmounts(props.cashPayments));
const inflowTotal = computed(() => sumAmounts(props.inflows));
const outflowTotal = computed(() => sumAmounts(props.outflows));

const concepts = computed(() => [
    {
        key: 'opening',
        label: 'Fondo de apertura',
        count: 0,
        amount: props.opening,
        negative: false,
        items: [],
    },
    {
        key: 'sales',
        label: 'Ventas en efectivo',
        count: props.cashPayments.length,
        amount: cashSales.value,
        negative: false,
        items: props.cashPayments,
    },
    {
        key: 'inflows',
        label: 'Ingresos de caja',
        count: props.inflows.length,
        amount: inflowTotal.value,
        negative: false,
        items: props.inflows,
    },
    {
        key: 'outflows',
        label: 'Retiros de caja',
        count: props.outflows.length,
        amount: outflowTotal.value,
        negative: true,
        items: props.outflows,
    },
]);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

const formatTime = (value) => {
    if (!value) return '';

    return new Date(value).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
};

/** Sales show their folio and customer; manual movements show their reason. */
const itemTitle = (concept, item) => {
    if (concept.key === 'sales') return item.transaction?.folio || 'Venta';

    return item.description || (concept.key === 'inflows' ? 'Ingreso manual' : 'Retiro manual');
};

const itemSubtitle = (concept, item) => {
    const parts = [];

    if (concept.key === 'sales') parts.push(item.transaction?.customer?.name || 'Público en general');
    if (item.user?.name) parts.push(item.user.name);
    if (item.created_at) parts.push(formatTime(item.created_at));

    return parts.join(' · ');
};
</script>

<template>
    <div class="rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] overflow-hidden">
        <div v-for="concept in concepts" :key="concept.key"
            class="border-b border-gray-200 dark:border-[#3a3a3a] last:border-b-0">
            <button type="button"
                class="w-full flex items-center justify-between gap-3 px-4 py-2.5 text-left transition-colors"
                :class="concept.items.length ? 'hover:bg-gray-100 dark:hover:bg-[#232323]' : 'cursor-default'"
                :disabled="!concept.items.length" @click="toggleConcept(concept.key)">
                <span class="flex items-center gap-2 min-w-0">
                    <i class="pi !text-2xs w-3"
                        :class="[
                            concept.items.length
                                ? (openConcept === concept.key ? 'pi-angle-up' : 'pi-angle-down')
                                : 'pi-angle-right opacity-0',
                            concept.items.length ? 'text-primary-600 dark:text-primary-400' : 'text-gray-400',
                        ]"></i>
                    <span class="text-sm text-gray-700 dark:text-gray-300 truncate m-0">{{ concept.label }}</span>
                    <span v-if="concept.count"
                        class="shrink-0 rounded-full bg-gray-200 dark:bg-[#2a2a2a] px-1.5 py-0.5 text-3xs font-bold text-gray-600 dark:text-gray-400">
                        {{ concept.count }}
                    </span>
                </span>
                <span class="font-mono text-sm whitespace-nowrap"
                    :class="concept.negative ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'">
                    {{ concept.negative ? '-' : '' }}{{ formatCurrency(concept.amount) }}
                </span>
            </button>

            <div v-if="concept.items.length && openConcept === concept.key" class="px-4 pb-3">
                <div class="max-h-40 overflow-y-auto pr-1">
                    <div v-for="item in concept.items" :key="item.id"
                        class="flex items-center justify-between gap-3 py-1.5 border-b border-gray-200 dark:border-[#2a2a2a] last:border-b-0">
                        <div class="min-w-0">
                            <p class="m-0 font-mono text-xs text-gray-900 dark:text-gray-200 truncate">
                                {{ itemTitle(concept, item) }}
                            </p>
                            <p class="m-0 text-3xs text-gray-500 dark:text-gray-400 truncate">
                                {{ itemSubtitle(concept, item) }}
                            </p>
                        </div>
                        <span class="font-mono text-xs whitespace-nowrap"
                            :class="concept.negative ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'">
                            {{ concept.negative ? '-' : '' }}{{ formatCurrency(item.amount) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3 px-4 py-3 bg-white dark:bg-[#232323]">
            <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Esperado en caja</span>
            <span class="font-mono text-base font-bold text-gray-900 dark:text-white whitespace-nowrap">
                {{ formatCurrency(expectedTotal) }}
            </span>
        </div>
    </div>
</template>
