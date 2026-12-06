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
 * Counter orders are cancelled and rescheduled inside this dialog; every order
 * that still owes money, whatever its channel, is collected here (an online cash
 * order pays when the customer picks it up). The online store orders also move
 * through their own status flow, which is how a brand new order stops being
 * "pendiente". Every money action needs an open cash session, so the cards stay
 * read only when the till is closed.
 *
 * A paid counter order that already left the store is handed to the customer
 * from its own card ("Marcar como entregado"): the order closes and the stock it
 * was reserving finally leaves the branch.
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
    // Bumped by the terminal every time an online order arrives or moves: the
    // open dialog re-reads the board without closing.
    refreshToken: { type: Number, default: 0 },
});

const emit = defineEmits(['update:visible', 'review-count']);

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
    { value: 'orders', label: 'Pedidos', icon: 'pi pi-truck', countKey: 'orders' },
    { value: 'layaway', label: 'Apartados', icon: 'pi pi-bookmark', countKey: 'layaway' },
    { value: 'credit', label: 'Créditos', icon: 'pi pi-credit-card', countKey: 'credit' },
];

/**
 * The tab bar is a line under the labels: the native underline of PrimeVue stays
 * (it marks the active tab), everything around it turns matte so the bar sits on
 * the surface of the dialog.
 */
const tabListPt = {
    root: { class: '!bg-transparent !border-b !border-gray-200 dark:!border-[#3a3a3a] !p-0 !gap-1' },
    content: { class: '!bg-transparent' },
    activeBar: { class: '!h-[2px] !rounded-full' },
    prevButton: { class: '!hidden' },
    nextButton: { class: '!hidden' },
};

/** Micro-label of the bar: the tab does not grow, the label carries the weight. */
const tabPt = {
    root: { class: '!bg-transparent !px-3 !py-2.5 !text-2xs !uppercase !tracking-widest !font-bold' },
};

/** Statuses whose due date can still be moved (`transactions.extend-layaway`). */
const EXTENDABLE_STATUSES = ['apartado', 'pendiente'];

const activeTab = ref('orders');
const orders = ref([]);
const counts = ref({});
// Badge of each tab: the whole workload of the branch, whatever tab is open.
const tabCounts = ref({});
const statuses = ref([]);
const activeStatus = ref('');
const searchTerm = ref('');
const isLoading = ref(false);
const isUpdating = ref(false);

/**
 * Channel selector of the board: both channels share the "Pedidos" tab. These
 * labels are also the copy of the button, so the toolbar always names the view
 * the cashier is looking at.
 */
const CHANNEL_FILTERS = [
    { label: 'Todos los pedidos', value: 'all', icon: 'pi pi-list' },
    { label: 'Pedidos en línea', value: 'online', icon: 'pi pi-globe' },
    { label: 'Pedidos de mostrador', value: 'counter', icon: 'pi pi-shop' },
];

/** Without the store module only the counter exists: there is nothing to split. */
const showChannelFilter = computed(() => activeTab.value === 'orders' && props.hasOnlineStore);

const channelFilter = ref('all');

/** Filter on screen: the button prints it, so the list never lies about it. */
const activeChannelFilter = computed(
    () => CHANNEL_FILTERS.find((filter) => filter.value === channelFilter.value) ?? CHANNEL_FILTERS[0],
);

// --- Channel menu ---------------------------------------------------------
// One pill with the active filter opens the three views: three chips side by
// side would squeeze the search box of a narrow dialog.
const channelMenu = ref(null);

const toggleChannelMenu = (event) => channelMenu.value?.toggle(event);

const selectChannel = (value) => {
    channelFilter.value = value;
};

/** The menu repeats the list of the button: one entry per channel view. */
const channelMenuItems = computed(() => CHANNEL_FILTERS.map((filter) => ({
    label: filter.label,
    value: filter.value,
    icon: filter.icon,
    command: () => selectChannel(filter.value),
})));

/** Matte popup of the dialog: same rounded surface as the cards. */
const channelMenuPt = {
    root: { class: '!p-1.5 !rounded-2xl' },
};

const fetchOrders = async () => {
    isLoading.value = true;

    try {
        const params = activeStatus.value ? { status: activeStatus.value } : {};
        const { data } = await axios.get(route(TAB_ENDPOINTS[activeTab.value]), { params });

        // The merged board answers with a plain list, the money tabs with paginators.
        orders.value = Array.isArray(data.orders) ? data.orders : (data.orders?.data || []);
        counts.value = data.counts || {};
        statuses.value = data.statuses || [];
        // Every tab answers with the badges of the whole board; an endpoint
        // without them must not blank the ones already on screen.
        if (data.tab_counts) tabCounts.value = data.tab_counts;

        // The board is the truth of the review badge: it even covers the case of
        // a terminal without the broadcast connection.
        if (activeTab.value === 'orders') emit('review-count', data.review_count || 0);
    } catch (error) {
        console.error('Error fetching orders:', error);
        toast.add({ severity: 'error', summary: 'Error', detail: 'No se pudieron cargar los pedidos.', life: 4000 });
    } finally {
        isLoading.value = false;
    }
};

const resetAndFetch = () => {
    activeStatus.value = '';
    searchTerm.value = '';
    channelFilter.value = 'all';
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

// --- Chip rail of the status filters ---------------------------------------
// The dialog is narrow, so the chips keep their real size and scroll sideways
// with an invisible bar the cashier can also drag, exactly like the category
// rail of the product panel. Nothing gets squeezed into a smaller chip.
const filtersRail = ref(null);
const isRailDragging = ref(false);
const railStartX = ref(0);
const railScrollLeft = ref(0);

const startRailDrag = (event) => {
    if (!filtersRail.value) return;

    isRailDragging.value = true;
    filtersRail.value.classList.add('grabbing');
    railStartX.value = event.pageX - filtersRail.value.offsetLeft;
    railScrollLeft.value = filtersRail.value.scrollLeft;
};

const stopRailDrag = () => {
    if (!filtersRail.value) return;

    isRailDragging.value = false;
    filtersRail.value.classList.remove('grabbing');
};

const dragRail = (event) => {
    if (!isRailDragging.value || !filtersRail.value) return;

    event.preventDefault();
    const x = event.pageX - filtersRail.value.offsetLeft;
    filtersRail.value.scrollLeft = railScrollLeft.value - ((x - railStartX.value) * 1.5);
};

watch(() => props.visible, (value) => {
    if (value) resetAndFetch();
});

// A new online order landed while the dialog is open: re-read the board in place.
watch(() => props.refreshToken, () => {
    if (props.visible) fetchOrders();
});

// ─── Money and due date actions ───────────────────────────
// The composable owns the three dialogs (collect, cancel, reschedule) and posts
// to the transaction endpoints, so the rules stay on the server.
const {
    collectClient, collectTotal, isPaymentModalVisible, isPaying,
    closePayment, submitPayment, openPayment,
    cancellationTarget, isCancellationModalVisible, openCancellation,
    orderToExtend, isExtendModalVisible, openExtend, closeExtend,
    deliveringOrderId, markDelivered,
} = usePosOrderActions({
    activeSession: computed(() => props.activeSession),
    onRefresh: fetchOrders,
});

/** Closing the cancellation dialog means the sale was cancelled: refresh in place. */
const handleCancellationVisible = (value) => {
    isCancellationModalVisible.value = value;

    if (!value) fetchOrders();
};

/**
 * The server decides whether the sale still takes money: a cancelled or refunded
 * one does not, and an online order without a sale has nothing to collect against.
 */
const canCollect = (order) => order.can_collect === true;

/** The due date belongs to apartados and credit sales, never to a plain order. */
const canExtend = (order) => EXTENDABLE_STATUSES.includes(order.status?.value);

/** An online order lives in its own table: it only moves status from here. */
const canCancel = (order) => order.source !== 'online';

/** The server already checked that the order is paid and still on its way. */
const canDeliver = (order) => order.can_deliver === true;

/**
 * Handing the order to the customer is a different operation per channel: a
 * counter order closes its sale and takes the stock out of the branch, while an
 * online order only moves to its own "Entregado" status.
 */
const handleDeliver = (order) => {
    if (order.source === 'online') {
        confirm.require({
            message: `El pedido #${order.order_number} pasará a "Entregado" y saldrá de la lista de pedidos.`,
            header: '¿Marcar como entregado?',
            icon: 'pi pi-box',
            acceptLabel: 'Sí, marcar entregado',
            rejectLabel: 'No',
            acceptClass: 'p-button-success',
            accept: () => updateOrderStatus(order, 'delivered'),
        });

        return;
    }

    markDelivered(order);
};

/**
 * The date picker of the extend dialog reads a full timestamp: noon keeps the
 * day the server sent without any timezone shift.
 */
const extendCurrentDate = computed(() => {
    const value = orderToExtend.value?.expiration_date;

    return value ? `${value}T12:00:00` : null;
});

// ─── Status update (online store only) ────────────────────
/**
 * The option of a status inside the card list, taken from the payload the server
 * sent. The card prints the status in its selector, so an optimistic move keeps
 * a real label instead of the raw value.
 */
const statusOption = (value, order) => {
    const option = (order.all_statuses || []).find((item) => item.value === value)
        ?? statuses.value.find((item) => item.value === value);

    return option
        ? {
            value: option.value,
            label: option.label,
            color: option.color ?? order.status?.color ?? 'secondary',
        }
        : null;
};

const handleStatusChange = (order, newStatusValue) => {
    if (!newStatusValue || newStatusValue === order.status?.value) return;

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
    const index = orders.value.findIndex((item) => item.source === 'online' && item.id === order.id);
    // The selector shows the status of the order: it moves before the server
    // answers and goes back to the previous one if the request fails.
    const previousStatus = index !== -1 ? orders.value[index].status : null;
    const nextStatus = statusOption(newStatusValue, order);

    if (index !== -1 && nextStatus) orders.value[index].status = nextStatus;

    isUpdating.value = true;

    try {
        const { data } = await axios.put(route('pos.online-orders.update-status', order.id), {
            status: newStatusValue,
        });

        if (index !== -1) {
            orders.value[index].status = data.status;
            orders.value[index].all_statuses = data.all_statuses;
        }

        toast.add({ severity: 'success', summary: 'Estado actualizado', detail: data.message, life: 3000 });

        fetchOrders();
    } catch (error) {
        if (index !== -1 && previousStatus) orders.value[index].status = previousStatus;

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

/** Badge of a tab: the server counts the whole workload of the board. */
const tabCount = (value) => tabCounts.value?.[value] ?? 0;

/** The headline badge reads the pending orders of both channels. */
const headerTotal = computed(() => tabCounts.value?.orders ?? pendingTotal.value);

/** Empty state copy: the cashier needs to know which filter emptied the list. */
const emptyStateMessage = computed(() => {
    if (searchTerm.value) return 'Ningún pedido coincide con la búsqueda.';
    if (showChannelFilter.value && channelFilter.value === 'online') return 'No hay pedidos en línea con este estado.';
    if (showChannelFilter.value && channelFilter.value === 'counter') return 'No hay pedidos de mostrador con este estado.';

    return 'No hay pedidos con este estado.';
});


/**
 * The list is already loaded, so the search runs in the terminal: folio, customer
 * and phone are what the cashier has in hand when the customer walks in. The
 * channel selector narrows the merged board to one of the two channels.
 */
const filteredOrders = computed(() => {
    const term = searchTerm.value.trim().toLowerCase();
    const channel = showChannelFilter.value ? channelFilter.value : 'all';

    return orders.value.filter((order) => {
        if (channel !== 'all' && order.source !== channel) return false;
        if (!term) return true;

        return [order.order_number, order.customer_name, order.customer_phone]
            .filter(Boolean)
            .some((field) => String(field).toLowerCase().includes(term));
    });
});

/**
 * Orders nobody has reviewed yet go first: they are the work the branch has to
 * pick up right now. The sort is stable, so every group keeps the order the
 * server sent (soonest delivery first on the counter channel).
 */
const sortedOrders = computed(() => [...filteredOrders.value]
    .sort((a, b) => Number(b.needs_review === true) - Number(a.needs_review === true)));

/** Everything the board holds in the active tab, for the "Todos" chip. */
const allStatusCount = computed(() => statuses.value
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
            <div class="flex items-start gap-3 w-full">
                <div class="w-11 h-11 rounded-full bg-accent-blue-soft dark:bg-[#1a1a1a] border border-accent-blue/20 dark:border-[#3a3a3a] flex items-center justify-center flex-shrink-0">
                    <i class="pi pi-truck !text-lg text-accent-blue-strong dark:text-accent-blue" />
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xl font-light tracking-tight text-gray-900 dark:text-white m-0">Pedidos y saldos pendientes</h2>
                        <!-- Trabajo pendiente de los dos canales -->
                        <span v-if="headerTotal > 0"
                            class="flex items-center gap-1.5 bg-accent-orange-soft text-accent-orange-strong text-2xs font-bold px-2.5 py-1 rounded-full">
                            <span class="w-1.5 h-1.5 rounded-full bg-orange-500 animate-pulse" />
                            {{ headerTotal }} pendiente{{ headerTotal !== 1 ? 's' : '' }}
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                        Entregas de mostrador, pedidos web, apartados y cuentas por cobrar.
                    </p>
                </div>
            </div>
        </template>

        <!-- Fixed-height board: the dialog keeps the same size in every tab, so
             switching only repaints the cards. The head stays still. -->
        <div class="flex flex-col h-[68vh] min-h-[420px] overflow-hidden">
            <!-- Tabs: the pending work of the branch, split by what each order needs -->
            <Tabs :value="activeTab" class="shrink-0" @update:value="switchTab" :pt="{ root: { class: '!bg-transparent' } }">
                <TabList :pt="tabListPt">
                    <Tab v-for="option in TABS" :key="option.value" :value="option.value" :pt="tabPt">
                        <span class="inline-flex items-center gap-1.5">
                            <i :class="option.icon" class="!text-xs" />
                            {{ option.label }}
                            <!-- Cuánto espera en cada pestaña: el cajero ve la carga completa -->
                            <span v-if="tabCount(option.countKey) > 0"
                                class="tabular-nums bg-gray-100 dark:bg-[#1a1a1a] text-gray-600 dark:text-gray-400 px-1.5 rounded-full">
                                {{ tabCount(option.countKey) }}
                            </span>
                        </span>
                    </Tab>
                </TabList>
            </Tabs>

            <!-- Money needs an open till: say it before the cashier taps a card -->
            <div v-if="!activeSession"
                class="flex shrink-0 items-start gap-2 bg-orange-50 dark:bg-orange-900/10 border border-orange-100 dark:border-orange-900/30 rounded-2xl px-4 py-3 mt-4">
                <i class="pi pi-exclamation-triangle !text-xs text-orange-500 mt-0.5" />
                <p class="text-xs text-orange-700 dark:text-orange-400 m-0">
                    Abre una sesión de caja para cobrar, cancelar o mover fechas.
                </p>
            </div>

            <!-- Toolbar: search above the status chips, the chips scroll sideways -->
            <div class="flex shrink-0 flex-col gap-3 mt-4 mb-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="relative w-full sm:w-72">
                        <i class="pi pi-search !text-xs absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" />
                        <!-- La búsqueda corre sobre la lista ya cargada: folio, cliente o teléfono -->
                        <InputText v-model="searchTerm" placeholder="Buscar folio, cliente o teléfono"
                            class="w-full !pl-9 !rounded-full !text-xs"
                            :pt="{ root: { class: '!bg-white dark:!bg-[#1a1a1a] !border-gray-200 dark:!border-[#3a3a3a]' } }" />
                    </div>

                    <!-- Canal del pedido: un solo botón con el filtro activo abre el menú -->
                    <Button v-if="showChannelFilter" type="button" severity="secondary" outlined
                        aria-haspopup="true" aria-controls="channel-filter-menu"
                        :aria-label="`Filtrar por canal: ${activeChannelFilter.label}`"
                        class="!rounded-full !px-3.5 !py-2 !border-gray-200 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#1a1a1a] !text-gray-600 dark:!text-gray-400 hover:!text-gray-900 dark:hover:!text-gray-200 transition-colors"
                        @click="toggleChannelMenu">
                        <span class="inline-flex items-center gap-2">
                            <i class="pi pi-sliders-h !text-xs text-gray-400 dark:text-gray-500" />
                            <span class="text-2xs uppercase tracking-widest font-bold">{{ activeChannelFilter.label }}</span>
                            <i class="pi pi-chevron-down !text-3xs opacity-70" />
                        </span>
                    </Button>

                    <!-- Las tres vistas del tablero: la palomita marca la que está en pantalla -->
                    <Menu id="channel-filter-menu" ref="channelMenu" :model="channelMenuItems" popup :pt="channelMenuPt">
                        <template #item="{ item, props }">
                            <a v-bind="props.action" class="flex items-center gap-2.5">
                                <i class="pi w-4 text-center !text-xs"
                                    :class="item.value === channelFilter
                                        ? 'pi-check text-accent-orange-strong dark:text-accent-orange'
                                        : [item.icon, 'text-gray-400 dark:text-gray-500']" />
                                <span class="text-sm whitespace-nowrap"
                                    :class="item.value === channelFilter
                                        ? 'font-bold text-gray-900 dark:text-white'
                                        : 'text-gray-700 dark:text-gray-400'">
                                    {{ item.label }}
                                </span>
                            </a>
                        </template>
                    </Menu>

                    <span class="ml-auto text-2xs text-gray-500">
                        Mostrando {{ filteredOrders.length }} registro{{ filteredOrders.length === 1 ? '' : 's' }}
                    </span>
                </div>

                <!-- Status filters: the chips keep their size and the rail scrolls
                     sideways with an invisible bar, dragged with the mouse -->
                <div ref="filtersRail" class="orders-filter-rail flex items-center pb-1 overflow-x-auto cursor-grab"
                    @mousedown.prevent="startRailDrag" @mouseleave="stopRailDrag" @mouseup="stopRailDrag"
                    @mousemove="dragRail">
                    <div class="flex items-center gap-2 px-1 py-1">
                        <button v-for="status in statuses" :key="status.value" type="button"
                            @click="filterByStatus(status.value)"
                            :class="activeStatus === status.value
                                ? 'bg-gray-900 dark:bg-white border-gray-900 dark:border-white text-white dark:text-gray-900 shadow-md scale-100'
                                : 'bg-white dark:bg-[#1a1a1a] border-gray-200 dark:border-[#3a3a3a] text-gray-600 dark:text-gray-400 hover:border-gray-400 dark:hover:border-gray-500 hover:text-gray-900 dark:hover:text-gray-200 scale-95 hover:scale-100'"
                            class="whitespace-nowrap rounded-full px-4 py-2 flex items-center gap-2 transition-all duration-300 cursor-grab active:cursor-grabbing text-2xs uppercase tracking-widest font-bold border select-none group">
                            <span>{{ status.label }}</span>
                            <span :class="activeStatus === status.value
                                    ? 'bg-gray-700 dark:bg-gray-200 text-gray-200 dark:text-gray-700'
                                    : 'bg-gray-100 dark:bg-[#2a2a2a] text-gray-500 dark:text-gray-400 group-hover:bg-gray-200 dark:group-hover:bg-[#3a3a3a]'"
                                class="px-2 py-0.5 rounded-full text-2xs font-bold tabular-nums transition-colors tracking-widest">
                                {{ getStatusCount(status.value) }}
                            </span>
                        </button>

                        <!-- Todos: la última opción del riel devuelve la lista completa -->
                        <button type="button" @click="filterByStatus('')"
                            :class="!activeStatus
                                ? 'bg-gray-900 dark:bg-white border-gray-900 dark:border-white text-white dark:text-gray-900 shadow-md scale-100'
                                : 'bg-white dark:bg-[#1a1a1a] border-gray-200 dark:border-[#3a3a3a] text-gray-600 dark:text-gray-400 hover:border-gray-400 dark:hover:border-gray-500 hover:text-gray-900 dark:hover:text-gray-200 scale-95 hover:scale-100'"
                            class="whitespace-nowrap rounded-full px-4 py-2 flex items-center gap-2 transition-all duration-300 cursor-grab active:cursor-grabbing text-2xs uppercase tracking-widest font-bold border select-none group">
                            <span>Todos</span>
                            <span :class="!activeStatus
                                    ? 'bg-gray-700 dark:bg-gray-200 text-gray-200 dark:text-gray-700'
                                    : 'bg-gray-100 dark:bg-[#2a2a2a] text-gray-500 dark:text-gray-400 group-hover:bg-gray-200 dark:group-hover:bg-[#3a3a3a]'"
                                class="px-2 py-0.5 rounded-full text-2xs font-bold tabular-nums transition-colors tracking-widest">
                                {{ allStatusCount }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Cards: the only region that scrolls, so every tab keeps the height -->
            <div class="flex-1 min-h-0 overflow-y-auto custom-scrollbar pr-1">
                <!-- Loading -->
                <div v-if="isLoading" class="flex justify-center items-center py-12">
                    <i class="pi pi-spin pi-spinner-dotted !text-3xl text-primary-500" />
                </div>

                <!-- Empty state -->
                <div v-else-if="sortedOrders.length === 0" class="flex flex-col items-center justify-center py-12 text-center">
                    <div class="w-14 h-14 bg-gray-50 dark:bg-[#1a1a1a] rounded-full flex items-center justify-center mb-4 border border-gray-200 dark:border-[#3a3a3a]">
                        <i class="pi pi-inbox !text-xl text-gray-400" />
                    </div>
                    <h3 class="text-lg font-light text-gray-900 dark:text-white tracking-tight m-0 mb-1">Sin pedidos</h3>
                    <p class="text-xs text-gray-500 m-0">
                        {{ emptyStateMessage }}
                    </p>
                </div>

                <!-- Orders list: los que nadie ha revisado van primero -->
                <div v-else class="space-y-3">
                    <OrderCard
                        v-for="order in sortedOrders"
                        :key="`${order.source}-${order.id}`"
                        :order="order"
                        :show-channel="hasOnlineStore"
                        :updating="isUpdating"
                        :can-collect="canCollect(order)"
                        :can-extend="canExtend(order)"
                        :can-cancel="canCancel(order)"
                        :can-deliver="canDeliver(order)"
                        :delivering="deliveringOrderId === order.id"
                        @status-change="(status) => handleStatusChange(order, status)"
                        @collect="openPayment(order)"
                        @cancel="openCancellation(order)"
                        @extend="openExtend(order)"
                        @deliver="handleDeliver(order)"
                    />
                </div>
            </div>
        </div>

        <template #footer>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="inline-flex items-center gap-1.5 text-2xs text-gray-500">
                    <i class="pi pi-sync !text-3xs" />
                    Los pedidos en línea se sincronizan automáticamente.
                </span>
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

<style scoped>
/* Invisible horizontal scroll of the status rail: the chips keep their size and
   the cashier can drag the rail with the mouse, like the category rail. */
.orders-filter-rail {
    scrollbar-width: none;
    -ms-overflow-style: none;
    user-select: none;
}

.orders-filter-rail::-webkit-scrollbar {
    display: none;
}

.orders-filter-rail.grabbing {
    cursor: grabbing;
    cursor: -webkit-grabbing;
}
</style>

