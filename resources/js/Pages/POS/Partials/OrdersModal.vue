<script setup>
/**
 * Unified orders dialog: one single place for every order the cashier has to keep
 * an eye on, whatever channel it came from. The tabs split the work by what the
 * order still needs, so the cashier goes from tracking a delivery to collecting
 * an apartado without leaving the terminal.
 *
 * - "Pedidos": pending deliveries of both channels, counter and online store,
 *   told apart by the channel tag of each card.
 * - "Apartados": layaways that still owe money.
 * - "Créditos": credit sales and orders delivered but not settled.
 *
 * Counter orders, apartados and credit sales are collected, cancelled and
 * rescheduled inside this dialog; the online store orders only change status,
 * because they live in their own table. Every money action needs an open cash
 * session, so the cards stay read only when the till is closed.
 */
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import { useConfirm } from 'primevue/useconfirm';
import PaymentModal from '@/Components/PaymentModal.vue';
import TransactionCancellationModal from '@/Pages/Transaction/Partials/TransactionCancellationModal.vue';
import ExtendLayawayModal from '@/Pages/Transaction/Partials/ExtendLayawayModal.vue';
import { usePosOrderActions } from '@/Composables/usePosOrderActions';
import OrderCard from './OrderCard.vue';

const props = defineProps({
    visible: { type: Boolean, default: false },
    // Without the store module there is no online channel to tell apart.
    hasOnlineStore: { type: Boolean, default: false },
    // Open cash session of the terminal: collecting money is impossible without it.
    activeSession: { type: Object, default: null },
    // Bank accounts offered when a cancellation refunds by transfer.
    bankAccounts: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:visible']);

const toast = useToast();
const confirm = useConfirm();

/** Tab → endpoint that feeds the list. */
const TAB_ENDPOINTS = {
    orders: 'pos.counter-orders',
    layaway: 'pos.layaway-orders',
    credit: 'pos.credit-orders',
};

/** Tabs of the dialog, ordered by how often the cashier needs them. */
const TABS = [
    // Counter and online store deliveries share this tab.
    { value: 'orders', label: 'Pedidos', icon: 'pi pi-truck' },
    { value: 'layaway', label: 'Apartados', icon: 'pi pi-bookmark' },
    { value: 'credit', label: 'Créditos', icon: 'pi pi-credit-card' },
];

/** Statuses whose due date can still be moved (`transactions.extend-layaway`). */
const EXTENDABLE_STATUSES = ['apartado', 'pendiente'];

const activeTab = ref('orders');
const orders = ref([]);
const counts = ref({});
const statuses = ref([]);
const activeStatus = ref('');
const isLoading = ref(false);
const isUpdating = ref(false);

const fetchOrders = async () => {
    isLoading.value = true;

    try {
        const params = activeStatus.value ? { status: activeStatus.value } : {};
        const { data } = await axios.get(route(TAB_ENDPOINTS[activeTab.value]), { params });

        // The merged board answers with a plain list, the money tabs with paginators.
        orders.value = Array.isArray(data.orders) ? data.orders : (data.orders?.data || []);
        counts.value = data.counts || {};
        statuses.value = data.statuses || [];
    } catch (error) {
        console.error('Error fetching orders:', error);
        toast.add({ severity: 'error', summary: 'Error', detail: 'No se pudieron cargar los pedidos.', life: 4000 });
    } finally {
        isLoading.value = false;
    }
};

const resetAndFetch = () => {
    activeStatus.value = '';
    fetchOrders();
};

const switchTab = (value) => {
    if (activeTab.value === value) return;

    activeTab.value = value;
    resetAndFetch();
};

const filterByStatus = (status) => {
    activeStatus.value = status;
    fetchOrders();
};

watch(() => props.visible, (value) => {
    if (value) resetAndFetch();
});

// ─── Money and due date actions ───────────────────────────
// The composable owns the three dialogs (collect, cancel, reschedule) and posts
// to the transaction endpoints, so the rules stay on the server.
const {
    collectClient, collectTotal, isPaymentModalVisible, isPaying,
    closePayment, submitPayment, openPayment,
    cancellationTarget, isCancellationModalVisible, openCancellation,
    orderToExtend, isExtendModalVisible, openExtend, closeExtend,
} = usePosOrderActions({
    activeSession: computed(() => props.activeSession),
    onRefresh: fetchOrders,
});

/** Closing the cancellation dialog means the sale was cancelled: refresh in place. */
const handleCancellationVisible = (value) => {
    isCancellationModalVisible.value = value;

    if (!value) fetchOrders();
};

/** Only a sale that still owes money can be collected. */
const canCollect = (order) => order.source !== 'online' && Number(order.remaining_due ?? 0) > 0.01;

/** The due date belongs to apartados and credit sales, never to a plain order. */
const canExtend = (order) => EXTENDABLE_STATUSES.includes(order.status?.value);

/** An online order lives in its own table: it only moves status from here. */
const canCancel = (order) => order.source !== 'online';

/**
 * The date picker of the extend dialog reads a full timestamp: noon keeps the
 * day the server sent without any timezone shift.
 */
const extendCurrentDate = computed(() => {
    const value = orderToExtend.value?.expiration_date;

    return value ? `${value}T12:00:00` : null;
});

// ─── Status update (online store only) ────────────────────
const handleStatusChange = (order, newStatusValue) => {
    if (newStatusValue === 'cancelled') {
        confirm.require({
            message: `El stock del pedido #${order.order_number} será repuesto en el inventario. Los pagos realizados por el cliente deberán gestionarse manualmente (reembolso en efectivo desde caja o registro de gasto).`,
            header: '¿Cancelar este pedido?',
            icon: 'pi pi-exclamation-triangle',
            acceptLabel: 'Sí, cancelar pedido',
            rejectLabel: 'No',
            acceptClass: 'p-button-danger',
            accept: () => updateOrderStatus(order, newStatusValue),
        });

        return;
    }

    updateOrderStatus(order, newStatusValue);
};

const updateOrderStatus = async (order, newStatusValue) => {
    isUpdating.value = true;

    try {
        const { data } = await axios.put(route('pos.online-orders.update-status', order.id), {
            status: newStatusValue,
        });

        const index = orders.value.findIndex((item) => item.source === 'online' && item.id === order.id);

        if (index !== -1) {
            orders.value[index].status = data.status;
            orders.value[index].all_statuses = data.all_statuses;
        }

        toast.add({ severity: 'success', summary: 'Estado actualizado', detail: data.message, life: 3000 });

        fetchOrders();
    } catch (error) {
        const message = error.response?.data?.message || 'No se pudo actualizar el estado.';
        toast.add({ severity: 'error', summary: 'Error', detail: message, life: 4000 });
    } finally {
        isUpdating.value = false;
    }
};

// ─── Helpers ──────────────────────────────────────────────
const getStatusCount = (statusValue) => counts.value?.[statusValue] || 0;

/** Statuses that no longer need work: the badge of the dialog skips them. */
const CLOSED_STATUSES = ['completado', 'cancelado', 'reembolsado', 'cambiado', 'delivered', 'cancelled'];

/** Orders still waiting for something on the active tab, printed as the badge. */
const pendingTotal = computed(() => statuses.value
    .filter((status) => !CLOSED_STATUSES.includes(status.value))
    .reduce((total, status) => total + getStatusCount(status.value), 0));
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        class="w-full max-w-5xl"
        :breakpoints="{ '960px': '90vw', '640px': '95vw' }"
        :pt="{
            root: { class: 'overflow-hidden' },
            header: { class: 'px-6 py-5' },
            title: { class: 'text-xl font-light tracking-tight m-0' },
            content: { class: 'px-6 py-5' },
            footer: { class: 'px-6 py-4' }
        }"
        @update:visible="emit('update:visible', $event)"
    >
        <template #header>
            <div class="flex items-center gap-3">
                <h2 class="text-xl font-light tracking-tight text-gray-900 dark:text-white m-0">Pedidos y saldos pendientes</h2>
                <span v-if="pendingTotal > 0" class="flex items-center gap-1.5 bg-orange-50 dark:bg-orange-900/20 text-orange-700 dark:text-orange-400 text-2xs font-bold px-2.5 py-1 rounded-full border border-orange-200 dark:border-orange-900/30">
                    <span class="w-1.5 h-1.5 rounded-full bg-orange-500 shadow-[0_0_6px_rgba(249,115,22,0.8)] animate-pulse" />
                    {{ pendingTotal }} pendiente{{ pendingTotal !== 1 ? 's' : '' }}
                </span>
            </div>
        </template>

        <!-- Tabs: the pending work of the branch, split by what each order needs -->
        <div class="flex flex-wrap gap-2 mb-3">
            <Button
                v-for="option in TABS"
                :key="option.value"
                :label="option.label"
                :icon="option.icon"
                :severity="activeTab === option.value ? 'primary' : 'secondary'"
                :outlined="activeTab !== option.value"
                size="small"
                class="!text-2xs !uppercase !tracking-widest !font-bold"
                @click="switchTab(option.value)"
            />
        </div>

        <!-- Money needs an open till: say it before the cashier taps a card -->
        <div v-if="!activeSession"
            class="flex items-start gap-2 bg-orange-50 dark:bg-orange-900/10 border border-orange-100 dark:border-orange-900/30 rounded-2xl px-4 py-3 mb-4">
            <i class="pi pi-exclamation-triangle !text-xs text-orange-500 mt-0.5" />
            <p class="text-xs text-orange-700 dark:text-orange-400 m-0">
                Abre una sesión de caja para cobrar, cancelar o mover fechas.
            </p>
        </div>

        <!-- Status filters -->
        <div class="flex flex-wrap gap-2 mb-5">
            <Button
                label="Todos"
                :severity="!activeStatus ? 'primary' : 'secondary'"
                :outlined="!!activeStatus"
                size="small"
                class="!text-2xs !uppercase !tracking-widest !font-bold"
                @click="filterByStatus('')"
            />
            <Button
                v-for="status in statuses"
                :key="status.value"
                :label="`${status.label} (${getStatusCount(status.value)})`"
                :severity="activeStatus === status.value ? 'primary' : 'secondary'"
                :outlined="activeStatus !== status.value"
                size="small"
                class="!text-2xs !uppercase !tracking-widest !font-bold"
                @click="filterByStatus(status.value)"
            />
        </div>

        <!-- Loading -->
        <div v-if="isLoading" class="flex justify-center items-center py-12">
            <i class="pi pi-spin pi-spinner-dotted !text-3xl text-primary-500" />
        </div>

        <!-- Empty state -->
        <div v-else-if="orders.length === 0" class="flex flex-col items-center justify-center py-12 text-center">
            <div class="w-14 h-14 bg-gray-50 dark:bg-[#1a1a1a] rounded-full flex items-center justify-center mb-4 border border-gray-100 dark:border-[#3a3a3a]">
                <i class="pi pi-inbox !text-xl text-gray-400" />
            </div>
            <h3 class="text-lg font-light text-gray-900 dark:text-white tracking-tight m-0 mb-1">Sin pedidos</h3>
            <p class="text-xs text-gray-500 m-0">No hay pedidos con este estado.</p>
        </div>

        <!-- Orders list -->
        <div v-else class="space-y-3 max-h-[55vh] overflow-y-auto custom-scrollbar pr-1">
            <OrderCard
                v-for="order in orders"
                :key="`${order.source}-${order.id}`"
                :order="order"
                :show-channel="hasOnlineStore"
                :updating="isUpdating"
                :can-collect="canCollect(order)"
                :can-extend="canExtend(order)"
                :can-cancel="canCancel(order)"
                @status-change="(status) => handleStatusChange(order, status)"
                @collect="openPayment(order)"
                @cancel="openCancellation(order)"
                @extend="openExtend(order)"
            />
        </div>

        <template #footer>
            <div class="flex justify-end">
                <Button
                    label="Cerrar"
                    icon="pi pi-times"
                    text
                    severity="secondary"
                    class="!uppercase !tracking-widest !text-2xs !font-bold"
                    @click="emit('update:visible', false)"
                />
            </div>
        </template>
    </Dialog>

    <!-- Cobro del saldo: el mismo procesador de pagos del POS, sin salir de aquí.
         Modo "flexible" = el mismo flujo de abono que usa el detalle de la venta. -->
    <PaymentModal
        :visible="isPaymentModalVisible"
        @update:visible="closePayment"
        :total-amount="collectTotal"
        :client="collectClient"
        :allow-credit="false"
        :allow-layaway="false"
        :loading="isPaying"
        payment-mode="flexible"
        @submit="submitPayment"
    />

    <!-- Cancelación: si ya hay dinero cobrado pregunta qué hacer con él -->
    <TransactionCancellationModal
        :visible="isCancellationModalVisible"
        @update:visible="handleCancellationVisible"
        :transaction="cancellationTarget"
        :active-session="activeSession"
        :bank-accounts="bankAccounts"
    />

    <!-- Nueva fecha límite de un apartado o de un crédito -->
    <ExtendLayawayModal
        v-if="orderToExtend"
        :visible="isExtendModalVisible"
        @update:visible="isExtendModalVisible = $event"
        :transaction-id="orderToExtend.id"
        :current-date="extendCurrentDate"
        @success="closeExtend"
    />
</template>
