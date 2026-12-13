<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import CashAuditBreakdown from './CashAuditBreakdown.vue';

/**
 * Audit table of the shift, shaped like MÉTODO / RECUENTO / ESPERADO /
 * DIFERENCIA. Only cash is counted: card and transfer are settled in the
 * terminal or the bank and stay as reference figures.
 */
const props = defineProps({
    session: { type: Object, required: true },
    /** Physical money the cashier counted. Empty (null) means "not counted yet". */
    modelValue: { type: Number, default: null },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

/** The concept breakdown is the reason the cashier trusts the expected figure. */
const showBreakdown = ref(false);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

const sumAmounts = (items) => items.reduce((total, item) => total + (Number(item.amount) || 0), 0);

const completedPayments = computed(() => (props.session?.payments ?? [])
    .filter((payment) => payment && payment.status === 'completado'));

const paymentsByMethod = (method) => completedPayments.value
    .filter((payment) => payment.payment_method === method);

const cashPayments = computed(() => paymentsByMethod('efectivo'));
const cardPayments = computed(() => paymentsByMethod('tarjeta'));
const transferPayments = computed(() => paymentsByMethod('transferencia'));
const storeCreditPayments = computed(() => paymentsByMethod('saldo'));

const cashMovements = computed(() => props.session?.cash_movements ?? []);
const inflows = computed(() => cashMovements.value.filter((movement) => movement.type === 'ingreso'));
const outflows = computed(() => cashMovements.value.filter((movement) => movement.type === 'egreso'));

const openingCash = computed(() => Number(props.session?.opening_cash_balance) || 0);
const cashSales = computed(() => sumAmounts(cashPayments.value));
const cardSales = computed(() => sumAmounts(cardPayments.value));
const transferSales = computed(() => sumAmounts(transferPayments.value));
const storeCreditSales = computed(() => sumAmounts(storeCreditPayments.value));
const inflowTotal = computed(() => sumAmounts(inflows.value));
const outflowTotal = computed(() => sumAmounts(outflows.value));

/** opening + cash sales + inflows - outflows (same formula the backend stores). */
const expectedCash = computed(() => openingCash.value + cashSales.value + inflowTotal.value - outflowTotal.value);
const expectedTotal = computed(() => expectedCash.value + cardSales.value + transferSales.value);

const countedCash = computed(() => (props.modelValue === null ? null : Number(props.modelValue) || 0));
const difference = computed(() => (countedCash.value === null ? null : countedCash.value - expectedCash.value));

const differenceState = computed(() => {
    if (difference.value === null) {
        return { label: 'Sin recuento', tone: 'neutral' };
    }

    if (Math.abs(difference.value) < 0.005) {
        return { label: 'Cuadra', tone: 'balanced' };
    }

    return difference.value < 0
        ? { label: `${formatCurrency(Math.abs(difference.value))} faltante`, tone: 'short' }
        : { label: `${formatCurrency(difference.value)} sobrante`, tone: 'over' };
});

const differenceClasses = {
    neutral: 'border border-dashed border-gray-300 dark:border-[#3a3a3a] text-gray-500 dark:text-gray-400',
    balanced: 'bg-accent-green-soft text-accent-green-strong',
    short: 'bg-red-50 text-red-600 dark:bg-red-900/25 dark:text-red-400',
    over: 'bg-amber-50 text-amber-600 dark:bg-amber-900/25 dark:text-amber-400',
};

/**
 * Standard payment method tones of the project: soft background plus the brand
 * icon colour. Light mode uses the exact palette; dark mode keeps the design
 * tokens so the pastel surfaces never clash with the dark theme.
 */
const methodTones = {
    cash: 'bg-[#F0FDF4] text-[#32A786] dark:bg-accent-green-soft dark:text-accent-green-strong',
    card: 'bg-[#EFF6FF] text-[#2563EB] dark:bg-accent-blue-soft dark:text-accent-blue-strong',
    transfer: 'bg-[#FFF7ED] text-[#F97F2A] dark:bg-accent-orange-soft dark:text-accent-orange-strong',
};

/** Methods that only move money outside the drawer: no count, reference only. */
const digitalMethods = computed(() => [
    { key: 'card', label: 'Tarjeta', icon: 'pi pi-credit-card', amount: cardSales.value },
    { key: 'transfer', label: 'Transferencia', icon: 'pi pi-arrows-h', amount: transferSales.value },
]);

const digitalRows = computed(() => digitalMethods.value.filter((method) => method.amount > 0));
const idleMethods = computed(() => digitalMethods.value.filter((method) => method.amount <= 0));

const setCountedCash = (value) => emit('update:modelValue', value);

/**
 * The count of cash is the only field the cashier types in the closing flow, so
 * it takes the focus as soon as the audit step is mounted. The dialog also marks
 * it with the native autofocus attribute, which is what PrimeVue focuses when
 * the overlay opens.
 */
const cashCountInput = ref(null);

const focusCashCount = async () => {
    await nextTick();
    cashCountInput.value?.$el?.querySelector('input')?.focus();
};

onMounted(focusCashCount);
</script>

<template>
    <div class="space-y-4">
        <div class="rounded-3xl border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#232323] overflow-hidden">
            <!-- Column headers (desktop only, the mobile rows carry their own labels) -->
            <div
                class="hidden md:grid md:grid-cols-[minmax(0,1fr)_9rem_8rem_11rem] items-center gap-3 px-5 py-3 bg-gray-50 dark:bg-[#1a1a1a] border-b border-gray-200 dark:border-[#3a3a3a]">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Método</span>
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Recuento</span>
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 text-right">Esperado</span>
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 text-right">Diferencia</span>
            </div>

            <!-- Cash: the only method the cashier counts -->
            <div class="border-b border-gray-200 dark:border-[#3a3a3a]">
                <div
                    class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_9rem_8rem_11rem] gap-3 px-5 py-4 md:items-center">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center shrink-0"
                            :class="methodTones.cash">
                            <i class="pi pi-money-bill !text-sm"></i>
                        </div>
                        <div class="min-w-0">
                            <p class="m-0 text-base font-medium text-gray-900 dark:text-white">Efectivo</p>
                            <button type="button"
                                class="mt-0.5 inline-flex items-center gap-1 text-2xs font-bold uppercase tracking-widest text-primary-600 dark:text-primary-400 hover:text-primary-500 dark:hover:text-primary-300 transition-colors"
                                :aria-expanded="showBreakdown" @click="showBreakdown = !showBreakdown">
                                Desglose
                                <i class="pi !text-3xs" :class="showBreakdown ? 'pi-angle-up' : 'pi-angle-down'"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <span class="md:hidden block text-2xs uppercase tracking-widest font-bold text-gray-500 mb-1">Recuento</span>
                        <InputNumber ref="cashCountInput" :modelValue="countedCash" @update:modelValue="setCountedCash"
                            mode="currency" currency="MXN" locale="es-MX" :min="0" :disabled="disabled"
                            placeholder="$0.00" aria-label="Efectivo contado" class="w-full md:w-36"
                            :pt="{ pcInputText: { root: { class: 'w-full min-w-0 !py-2 !px-3 !text-base !font-light', autofocus: true } } }" />
                    </div>

                    <div class="flex items-center justify-between gap-3 md:justify-end">
                        <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Esperado</span>
                        <span class="font-mono text-base text-gray-900 dark:text-white whitespace-nowrap">
                            {{ formatCurrency(expectedCash) }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-3 md:justify-end">
                        <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Diferencia</span>
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-2xs font-bold whitespace-nowrap"
                            :class="differenceClasses[differenceState.tone]">
                            {{ differenceState.label }}
                        </span>
                    </div>
                </div>

                <div v-if="showBreakdown" class="px-5 pb-4">
                    <CashAuditBreakdown :opening="openingCash" :expected-total="expectedCash"
                        :cash-payments="cashPayments" :inflows="inflows" :outflows="outflows" />
                </div>
            </div>

            <!-- Card and transfer: settled outside the drawer, reference only -->
            <div v-for="method in digitalRows" :key="method.key"
                class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_9rem_8rem_11rem] gap-3 px-5 py-4 md:items-center border-b border-gray-200 dark:border-[#3a3a3a]">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-2xl flex items-center justify-center shrink-0"
                        :class="methodTones[method.key]">
                        <i :class="[method.icon, '!text-sm']"></i>
                    </div>
                    <p class="m-0 text-base font-medium text-gray-900 dark:text-white truncate">{{ method.label }}</p>
                </div>

                <div class="flex items-center justify-between gap-3 md:justify-start">
                    <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Recuento</span>
                    <span class="text-sm text-gray-400 dark:text-gray-500">—</span>
                </div>

                <div class="flex items-center justify-between gap-3 md:justify-end">
                    <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Esperado</span>
                    <span class="font-mono text-base text-gray-900 dark:text-white whitespace-nowrap">
                        {{ formatCurrency(method.amount) }}
                    </span>
                </div>

                <div class="flex items-center justify-between gap-3 md:justify-end">
                    <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Diferencia</span>
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-400 dark:text-gray-500">
                        No se arquea
                    </span>
                </div>
            </div>

            <!-- Totals of the shift -->
            <div
                class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_9rem_8rem_11rem] gap-3 px-5 py-4 md:items-center bg-gray-50 dark:bg-[#1a1a1a]">
                <p class="m-0 text-sm font-bold uppercase tracking-widest text-gray-900 dark:text-white">Total</p>

                <div class="flex items-center justify-between gap-3 md:justify-start">
                    <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Recuento</span>
                    <span class="font-mono text-base font-bold text-gray-900 dark:text-white whitespace-nowrap">
                        {{ formatCurrency(countedCash) }}
                    </span>
                </div>

                <div class="flex items-center justify-between gap-3 md:justify-end">
                    <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Esperado</span>
                    <span class="font-mono text-base font-bold text-gray-900 dark:text-white whitespace-nowrap">
                        {{ formatCurrency(expectedTotal) }}
                    </span>
                </div>

                <div class="flex flex-col gap-1 md:items-end">
                    <div class="flex items-center justify-between gap-3 w-full md:justify-end">
                        <span class="md:hidden text-2xs uppercase tracking-widest font-bold text-gray-500">Diferencia</span>
                        <span
                            class="inline-flex items-center rounded-full px-3 py-1 text-2xs font-bold whitespace-nowrap"
                            :class="differenceClasses[differenceState.tone]">
                            {{ differenceState.label }}
                        </span>
                    </div>
                    <span class="text-3xs text-gray-500 dark:text-gray-400 text-right">Calculado sobre efectivo</span>
                </div>
            </div>
        </div>

        <!-- Methods with no movement: only reported, nothing to count -->
        <div v-if="idleMethods.length" class="space-y-2">
            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Sin movimiento en este turno</p>
            <div class="flex flex-wrap gap-2">
                <span v-for="method in idleMethods" :key="method.key"
                    class="inline-flex items-center gap-2 rounded-full border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#1a1a1a] pl-1.5 pr-3 py-1.5">
                    <span class="w-7 h-7 rounded-xl flex items-center justify-center shrink-0"
                        :class="methodTones[method.key]">
                        <i :class="[method.icon, '!text-2xs']"></i>
                    </span>
                    <span class="text-xs text-gray-600 dark:text-gray-400">{{ method.label }}</span>
                    <span class="font-mono text-xs text-gray-500 dark:text-gray-400">{{ formatCurrency(method.amount) }}</span>
                </span>
            </div>
        </div>

        <div class="space-y-1.5">
            <p v-if="storeCreditSales > 0" class="m-0 text-3xs leading-relaxed text-gray-500 dark:text-gray-400">
                Saldo a favor aplicado en el turno: {{ formatCurrency(storeCreditSales) }} (no es efectivo recibido).
            </p>
            <p class="m-0 text-3xs leading-relaxed text-gray-500 dark:text-gray-400">
                La diferencia se calcula únicamente sobre el efectivo contado. Tarjeta y transferencia se liquidan en la
                terminal o el banco, por eso no se cuentan en caja.
            </p>
        </div>
    </div>
</template>
