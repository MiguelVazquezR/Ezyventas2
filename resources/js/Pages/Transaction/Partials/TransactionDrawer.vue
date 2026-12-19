<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { usePermissions } from '@/Composables';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import QuickViewHeader from '@/Components/Drawers/QuickViewHeader.vue';
import { drawerPt as baseDrawerPt } from '@/Components/Tables/pt';

const props = defineProps({
    visible: Boolean,
    transaction: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['update:visible']);

const { hasPermission } = usePermissions();

// --- Computada para el v-model bidireccional ---
const isVisible = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

// --- Formateadores ---
const formatCurrency = (value) => {
    if (value === null || value === undefined) return '';

    const numberValue = Number(value);

    if (isNaN(numberValue)) return '';

    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(numberValue);
};

const formatFriendlyDate = (dateString) => {
    if (!dateString) return '';

    try {
        const date = new Date(dateString);
        const day = date.getDate();
        const month = new Intl.DateTimeFormat('es-MX', { month: 'short' }).format(date);
        let hour = date.getHours();
        const minute = date.getMinutes().toString().padStart(2, '0');
        const ampm = hour >= 12 ? 'pm' : 'am';
        hour = hour % 12;
        hour = hour ? hour : 12;

        return `${day} ${month}, ${hour}:${minute} ${ampm}`;
    } catch (e) {
        return dateString;
    }
};

const getStatusSeverity = (status) => {
    const map = {
        completado: 'success',
        pendiente: 'warn',
        cancelado: 'danger',
        reembolsado: 'info',
        apartado: 'warn',
        por_entregar: 'info',
        en_ruta: 'info',
        entregado_por_pagar: 'warn',
    };

    return map[status] || 'secondary';
};

const formatStatusLabel = (status) => {
    if (!status) return '';

    const text = status.replace(/_/g, ' ');

    return text.charAt(0).toUpperCase() + text.slice(1).toLowerCase();
};

// Etiqueta Comanda/Pedido según el tipo guardado (con fallback por entrega/estado).
const orderLabel = (transaction) => {
    const type = transaction.contact_info?.type;
    if (type === 'comanda') return 'Comanda';
    if (type === 'pedido') return 'Pedido';

    const pedidoStatuses = ['por_entregar', 'en_ruta', 'entregado_por_pagar'];
    if (pedidoStatuses.includes(transaction.status) || transaction.delivery_date) return 'Pedido';

    return 'Comanda';
};

const isOrderLike = (transaction) => {
    return transaction.delivery_date
        || ['por_entregar', 'en_ruta', 'entregado_por_pagar'].includes(transaction.status)
        || !!transaction.contact_info?.type;
};

const getMethodKey = (method) => (typeof method === 'object' ? method.value : (method || 'efectivo'));

// --- Helpers Matemáticos ---
const getPayments = (transaction) => (Array.isArray(transaction?.payments) ? transaction.payments : []);

const getTransactionTotalPaid = (transaction) => getPayments(transaction)
    .reduce((sum, payment) => sum + parseFloat(payment.amount || 0), 0);

const getTransactionPending = (transaction) => {
    if (!transaction) return 0;

    const total = parseFloat(transaction.total || 0);
    const paid = getTransactionTotalPaid(transaction);

    return Math.max(0, total - paid);
};

// --- TESLA UI PASS-THROUGH (PT) ---
const tagPt = {
    root: { class: '!px-2 !py-0.5 !text-3xs !uppercase !tracking-widest !font-bold' },
};

const drawerPt = {
    ...baseDrawerPt,
    content: { class: 'p-0 !h-auto !overflow-hidden custom-scrollbar flex flex-col' },
    footer: { class: 'p-0' },
    mask: { class: 'backdrop-blur-sm' },
};
</script>

<template>
    <Drawer v-model:visible="isVisible" position="right" class="!w-full sm:!w-[30rem] lg:!w-[36rem]" :pt="drawerPt">
        <template #header>
            <QuickViewHeader icon="pi pi-receipt" title="Venta" />
        </template>

        <!-- Contenedor scrolleable -->
        <div v-if="transaction" class="custom-scrollbar min-h-0 flex-1 space-y-4 overflow-y-auto p-4 md:p-6">

            <!-- Identidad, estatus y monto -->
            <section class="rounded-3xl border border-gray-200 bg-white p-5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Folio</p>
                        <p class="m-0 mt-1 truncate font-mono text-xl font-semibold leading-tight text-gray-900 dark:text-white">{{ transaction.folio }}</p>
                    </div>
                    <Tag class="shrink-0" :value="formatStatusLabel(transaction.status)" :severity="getStatusSeverity(transaction.status)" :pt="tagPt" />
                </div>

                <div class="mt-4 flex items-end justify-between gap-4 border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                    <div class="min-w-0">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Total de venta</p>
                        <p class="m-0 mt-1 flex items-center gap-1.5 text-sm text-gray-600 dark:text-gray-400">
                            <i class="pi pi-calendar !text-xs text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                            {{ formatFriendlyDate(transaction.created_at) }}
                        </p>
                    </div>
                    <p class="m-0 shrink-0 text-3xl font-light leading-none tracking-tight text-gray-900 dark:text-white">
                        {{ formatCurrency(transaction.total) }}
                    </p>
                </div>
            </section>

            <!-- Información general -->
            <FormSectionCard title="Información general" description="Cliente atendido y cajero responsable.">
                <dl class="m-0 flex flex-col divide-y divide-gray-200 dark:divide-[#3a3a3a]">
                    <div class="flex items-start justify-between gap-4 py-3 first:pt-0">
                        <dt class="m-0 shrink-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Cliente</dt>
                        <dd class="m-0 min-w-0 text-right">
                            <span v-if="transaction.customer" class="inline-flex max-w-full items-center gap-1.5 text-sm font-medium text-gray-900 dark:text-white">
                                <span class="truncate" :title="transaction.customer.name">{{ transaction.customer.name }}</span>
                                <Tag v-if="isOrderLike(transaction)" severity="info" :value="orderLabel(transaction)" :pt="tagPt" />
                            </span>
                            <span v-else-if="transaction.contact_info && transaction.contact_info.name" class="inline-flex max-w-full items-center gap-1.5 text-sm font-medium text-gray-900 dark:text-white">
                                <span class="truncate" :title="transaction.contact_info.name">{{ transaction.contact_info.name }}</span>
                                <Tag v-if="transaction.channel !== 'tienda_en_linea'" severity="info" :value="orderLabel(transaction)" :pt="tagPt" />
                            </span>
                            <span v-else class="text-sm italic text-gray-500 dark:text-gray-400">Público general</span>
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-3 last:pb-0">
                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Cajero</dt>
                        <dd class="m-0 max-w-[60%] truncate text-sm font-medium text-gray-900 dark:text-white" :title="transaction.user?.name">
                            {{ transaction.user?.name || 'N/A' }}
                        </dd>
                    </div>
                </dl>
            </FormSectionCard>


            <!-- Artículos registrados -->
            <FormSectionCard title="Artículos registrados" description="Productos y servicios cobrados en esta venta.">
                <ul v-if="transaction.items && transaction.items.length" class="m-0 flex list-none flex-col divide-y divide-gray-200 p-0 dark:divide-[#3a3a3a]">
                    <li v-for="item in transaction.items" :key="item.id" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <p class="m-0 text-sm leading-tight text-gray-900 dark:text-white">
                                <span class="mr-1 font-mono text-2xs text-gray-500 dark:text-gray-400">{{ Math.round(item.quantity) }}x</span>
                                {{ item.description }}
                            </p>
                        </div>
                        <span class="shrink-0 font-mono text-sm text-gray-900 dark:text-white">{{ formatCurrency(item.line_total) }}</span>
                    </li>
                </ul>

                <p v-else class="m-0 text-sm italic text-gray-500 dark:text-gray-400">
                    No hay artículos registrados en esta venta.
                </p>
            </FormSectionCard>

            <!-- Historial de pagos -->
            <FormSectionCard title="Historial de pagos" description="Abonos, devoluciones y forma de pago.">
                <ul v-if="getPayments(transaction).length > 0"
                    class="m-0 ml-1 flex list-none flex-col gap-4 border-l border-gray-200 py-1 pl-4 pr-0 dark:border-[#3a3a3a]">
                    <li v-for="payment in getPayments(transaction)" :key="payment.id" class="relative flex flex-col">
                        <span class="absolute -left-[21px] top-1.5 h-2 w-2 rounded-full"
                            :class="payment.amount < 0 ? 'bg-red-500' : 'bg-accent-green'"
                            aria-hidden="true"></span>

                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="truncate text-sm font-medium capitalize text-gray-900 dark:text-white">
                                    {{ (getMethodKey(payment.payment_method) || 'Desconocido').replace(/_/g, ' ') }}
                                </span>
                                <Tag v-if="payment.amount < 0" severity="danger" value="Devolución" :pt="tagPt" />
                            </div>

                            <span class="shrink-0 font-mono text-sm font-semibold"
                                :class="payment.amount < 0 ? 'text-red-600 dark:text-red-400' : 'text-accent-green-strong'">
                                {{ formatCurrency(payment.amount) }}
                            </span>
                        </div>

                        <!-- Información bancaria (si aplica) -->
                        <p v-if="payment.bank_account" class="m-0 mt-1 flex items-center gap-1 truncate text-2xs text-gray-500 dark:text-gray-400">
                            <i class="pi pi-building !text-3xs" aria-hidden="true"></i>
                            <span class="truncate">{{ payment.bank_account.bank_name }} - {{ payment.bank_account.account_name }}</span>
                            <span v-if="payment.bank_account.account_number || payment.bank_account.card_number" class="shrink-0 italic">
                                (***{{ (payment.bank_account.account_number || payment.bank_account.card_number).slice(-4) }})
                            </span>
                        </p>

                        <span class="mt-1 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            {{ formatFriendlyDate(payment.created_at) }}
                        </span>
                    </li>
                </ul>

                <p v-else class="m-0 text-sm italic text-gray-500 dark:text-gray-400">
                    No se han registrado pagos en esta venta.
                </p>
            </FormSectionCard>
        </div>


        <!-- Footer fijo: resumen financiero y acciones -->
        <template #footer>
            <div v-if="transaction" class="flex flex-col gap-3 border-t border-gray-200 bg-white p-4 dark:border-[#3a3a3a] dark:bg-[#232323] md:p-6">
                <div class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                    <div class="flex items-center justify-between gap-4 border-b border-gray-200 pb-3 text-sm text-gray-700 dark:border-[#3a3a3a] dark:text-gray-300">
                        <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Abonado</span>
                        <span class="font-mono text-accent-green-strong">{{ formatCurrency(getTransactionTotalPaid(transaction)) }}</span>
                    </div>
                    <div class="flex items-end justify-between gap-4 pt-1">
                        <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Resta por cobrar</span>
                        <span class="m-0 text-3xl font-light leading-none tracking-tight"
                            :class="getTransactionPending(transaction) > 0 ? 'text-red-600 dark:text-red-400' : 'text-accent-green-strong'">
                            {{ formatCurrency(getTransactionPending(transaction)) }}
                        </span>
                    </div>
                </div>

                <Button v-if="hasPermission('transactions.see_details')"
                    label="Ver detalles completos"
                    icon="pi pi-eye"
                    rounded
                    fluid
                    @click="router.visit(route('transactions.show', transaction.id))" />
            </div>
        </template>
    </Drawer>
</template>

