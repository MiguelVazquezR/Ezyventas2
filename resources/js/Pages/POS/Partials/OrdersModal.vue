<script setup>
/**
 * Unified orders modal: one single place for every order a cashier has to keep
 * an eye on, whatever channel it came from.
 *
 * - "Mostrador": pedidos created in the POS that are still to be delivered or
 *   paid (read only, they link to the transaction detail).
 * - "Tienda en línea": orders from the online store, whose status can be moved
 *   forward from here when the branch has the store enabled.
 */
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import { useConfirm } from 'primevue/useconfirm';
import OrderCard from './OrderCard.vue';

const props = defineProps({
    visible: { type: Boolean, default: false },
    hasOnlineStore: { type: Boolean, default: false },
});

const emit = defineEmits(['update:visible']);

const toast = useToast();
const confirm = useConfirm();

/** Channel → endpoint that feeds the list. */
const CHANNEL_ENDPOINTS = {
    counter: 'pos.counter-orders',
    online: 'pos.online-orders',
};

const channel = ref('counter');
const orders = ref([]);
const counts = ref({});
const statuses = ref([]);
const activeStatus = ref('');
const isLoading = ref(false);
const isUpdating = ref(false);

const channels = computed(() => {
    const options = [{ label: 'Mostrador', value: 'counter', icon: 'pi pi-shop' }];

    if (props.hasOnlineStore) {
        options.push({ label: 'Tienda en línea', value: 'online', icon: 'pi pi-globe' });
    }

    return options;
});

const fetchOrders = async () => {
    isLoading.value = true;

    try {
        const params = activeStatus.value ? { status: activeStatus.value } : {};
        const { data } = await axios.get(route(CHANNEL_ENDPOINTS[channel.value]), { params });

        orders.value = data.orders?.data || [];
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

const switchChannel = (value) => {
    if (channel.value === value) return;

    channel.value = value;
    resetAndFetch();
};

const filterByStatus = (status) => {
    activeStatus.value = status;
    fetchOrders();
};

watch(() => props.visible, (value) => {
    if (value) resetAndFetch();
});

watch(() => props.hasOnlineStore, (hasStore) => {
    if (!hasStore && channel.value === 'online') {
        channel.value = 'counter';
    }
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

        const index = orders.value.findIndex((item) => item.id === order.id);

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

/** Pending orders of the active channel, printed as the pulsing badge. */
const pendingTotal = computed(() => {
    if (channel.value === 'online') return getStatusCount('pending');

    return Object.values(counts.value || {}).reduce((total, count) => total + Number(count), 0);
});
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        class="w-full max-w-5xl"
        :breakpoints="{ '960px': '90vw', '640px': '95vw' }"
        :pt="{
            root: { class: 'dark:bg-[#232323] border-none shadow-2xl rounded-3xl overflow-hidden' },
            header: { class: 'dark:bg-[#232323] border-b border-gray-100 dark:border-[#3a3a3a] px-6 py-5' },
            title: { class: 'text-xl font-light tracking-tight text-gray-900 dark:text-white m-0' },
            content: { class: 'dark:bg-[#232323] px-6 py-5' },
            footer: { class: 'dark:bg-[#232323] border-t border-gray-100 dark:border-[#3a3a3a] px-6 py-4' }
        }"
        @update:visible="emit('update:visible', $event)"
    >
        <template #header>
            <div class="flex items-center gap-3">
                <h2 class="text-xl font-light tracking-tight text-gray-900 dark:text-white m-0">Pedidos</h2>
                <span v-if="pendingTotal > 0" class="flex items-center gap-1.5 bg-orange-50 dark:bg-orange-900/20 text-orange-700 dark:text-orange-400 text-2xs font-bold px-2.5 py-1 rounded-full border border-orange-200 dark:border-orange-900/30">
                    <span class="w-1.5 h-1.5 rounded-full bg-orange-500 shadow-[0_0_6px_rgba(249,115,22,0.8)] animate-pulse" />
                    {{ pendingTotal }} pendiente{{ pendingTotal !== 1 ? 's' : '' }}
                </span>
            </div>
        </template>

        <!-- Channel tabs (the online store tab only exists when the store does) -->
        <div v-if="channels.length > 1" class="flex flex-wrap gap-2 mb-4">
            <Button
                v-for="option in channels"
                :key="option.value"
                :label="option.label"
                :icon="option.icon"
                :severity="channel === option.value ? 'primary' : 'secondary'"
                :outlined="channel !== option.value"
                size="small"
                class="!rounded-full !text-2xs !uppercase !tracking-widest !font-bold"
                @click="switchChannel(option.value)"
            />
        </div>

        <!-- Status filters -->
        <div class="flex flex-wrap gap-2 mb-5">
            <Button
                label="Todos"
                :severity="!activeStatus ? 'primary' : 'secondary'"
                :outlined="!!activeStatus"
                size="small"
                class="!rounded-full !text-2xs !uppercase !tracking-widest !font-bold"
                @click="filterByStatus('')"
            />
            <Button
                v-for="status in statuses"
                :key="status.value"
                :label="`${status.label} (${getStatusCount(status.value)})`"
                :severity="activeStatus === status.value ? 'primary' : 'secondary'"
                :outlined="activeStatus !== status.value"
                size="small"
                class="!rounded-full !text-2xs !uppercase !tracking-widest !font-bold"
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
                :key="`${channel}-${order.id}`"
                :order="order"
                :channel="channel"
                :updating="isUpdating"
                @status-change="(status) => handleStatusChange(order, status)"
            />
        </div>

        <template #footer>
            <div class="flex justify-end">
                <Button
                    label="Cerrar"
                    icon="pi pi-times"
                    text
                    severity="secondary"
                    class="!rounded-xl !uppercase !tracking-widest !text-2xs !font-bold"
                    @click="emit('update:visible', false)"
                />
            </div>
        </template>
    </Dialog>
</template>
