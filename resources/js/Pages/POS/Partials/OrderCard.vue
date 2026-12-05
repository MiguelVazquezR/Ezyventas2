<script setup>
/**
 * One order of the unified orders dialog. It renders every tab with the same
 * layout: counter orders (pedidos creados en el POS), apartados, credit sales and
 * online store orders.
 *
 * Both channels share the "Pedidos" tab, so the card tells them apart with a
 * channel tag and a softer surface for the online store. Online orders move
 * through their own status flow. The rest expose the money actions the POS can
 * take without leaving the dialog (collect, cancel and move the due date); the
 * dialog enables them one by one because it knows the order.
 */
import { computed } from 'vue';

const props = defineProps({
    order: { type: Object, required: true },
    // Both channels share a tab: the card labels where the order came from.
    showChannel: { type: Boolean, default: false },
    updating: { type: Boolean, default: false },
    // Money is still owed: the card offers to collect it.
    canCollect: { type: Boolean, default: false },
    // Apartados and credit sales: the due date can be moved.
    canExtend: { type: Boolean, default: false },
    // Cancelling returns the stock and settles the money on the server.
    canCancel: { type: Boolean, default: false },
});

const emit = defineEmits(['status-change', 'collect', 'cancel', 'extend']);

/** Orders from the online store never touch the till: they only move status. */
const isOnline = computed(() => props.order.source === 'online');

/** The online store tints the card so a mixed list reads at a glance. */
const cardClass = computed(() => isOnline.value
    ? 'bg-blue-50/60 dark:bg-blue-900/10 border-blue-100 dark:border-blue-900/30'
    : 'bg-gray-50 dark:bg-[#1a1a1a] border-gray-200 dark:border-[#3a3a3a]');

const channelLabel = computed(() => isOnline.value ? 'Tienda en línea' : 'Mostrador');

const channelIcon = computed(() => isOnline.value ? 'pi pi-globe' : 'pi pi-shop');

const formatCurrency = (num) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num || 0);

const formatDate = (iso) => {
    if (!iso) return '';

    return new Date(iso).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
};

/** Due dates arrive as a plain date, so they are read without any time shift. */
const formatDueDate = (value) => {
    if (!value) return '';

    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });
};

const severity = () => props.order.status?.color || 'secondary';

const deliveryLabel = () => props.order.delivery_type === 'pickup' ? 'Recoger en tienda' : 'Envío a domicilio';

const isPaid = () => (props.order.remaining_due ?? 0) <= 0.01;

/** Chip colour of the due date: red once overdue, orange when it is close. */
const expirationClass = () => {
    const days = props.order.days_to_expire;

    if (days === null || days === undefined) return '';
    if (days < 0) return 'bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 border-red-100 dark:border-red-900/30';
    if (days <= 3) return 'bg-orange-50 dark:bg-orange-900/20 text-orange-700 dark:text-orange-400 border-orange-100 dark:border-orange-900/30';

    return 'bg-gray-100 dark:bg-[#232323] text-gray-600 dark:text-gray-400 border-gray-200 dark:border-[#3a3a3a]';
};

const expirationLabel = () => {
    const days = props.order.days_to_expire;

    if (days === null || days === undefined) return '';
    if (days < 0) return `Venció hace ${Math.abs(days)} día${Math.abs(days) === 1 ? '' : 's'}`;
    if (days === 0) return 'Vence hoy';

    return `Vence en ${days} día${days === 1 ? '' : 's'}`;
};
</script>

<template>
    <div class="rounded-2xl border p-4 hover:border-primary-500/40 transition-colors" :class="cardClass">
        <div class="flex items-start justify-between gap-4 mb-3">
            <!-- Left: order info -->
            <div class="flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2 mb-1.5">
                    <span class="font-bold tabular-nums text-primary-600 dark:text-primary-400 text-sm">#{{ order.order_number }}</span>
                    <Tag :value="order.status.label" :severity="severity()" class="!text-2xs !uppercase !tracking-widest !font-bold" />
                    <!-- Canal del pedido: mostrador o tienda en línea -->
                    <Tag v-if="showChannel" :value="channelLabel" :icon="channelIcon"
                        :severity="isOnline ? 'info' : 'secondary'"
                        class="!text-2xs !uppercase !tracking-widest !font-bold" />
                </div>
                <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ order.customer_name }}</p>
                <p v-if="order.customer_phone" class="text-xs text-gray-500 m-0 mt-0.5">{{ order.customer_phone }}</p>
                <div class="flex flex-wrap items-center gap-3 mt-2">
                    <span class="text-2xs text-gray-400 uppercase tracking-wider">{{ deliveryLabel() }}</span>
                    <span class="text-2xs text-gray-400">{{ formatDate(order.scheduled_at || order.created_at) }}</span>
                    <span v-if="order.expiration_date"
                        class="text-2xs font-bold uppercase tracking-widest px-2 py-0.5 rounded-full border"
                        :class="expirationClass()">
                        {{ formatDueDate(order.expiration_date) }} · {{ expirationLabel() }}
                    </span>
                </div>
            </div>

            <!-- Right: total + status change -->
            <div class="flex flex-col items-end gap-2 flex-shrink-0">
                <span class="text-lg font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(order.total) }}</span>

                <div v-if="isOnline && order.all_statuses?.length > 0" class="flex items-center gap-1.5">
                    <Select
                        :modelValue="null"
                        :options="order.all_statuses"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Cambiar estado"
                        class="w-[140px]"
                        :disabled="updating"
                        @update:modelValue="(value) => emit('status-change', value)"
                    />
                </div>

                <div v-else-if="!isOnline" class="flex flex-col items-end gap-0.5">
                    <span class="text-2xs font-bold uppercase tracking-widest"
                        :class="isPaid() ? 'text-green-600 dark:text-green-400' : 'text-orange-600 dark:text-orange-400'">
                        {{ isPaid() ? 'Pagado' : `Por cobrar ${formatCurrency(order.remaining_due)}` }}
                    </span>
                    <span v-if="!isPaid() && (order.paid_amount ?? 0) > 0.01" class="text-2xs text-gray-500">
                        Abonado {{ formatCurrency(order.paid_amount) }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Product items list -->
        <div class="mb-3 space-y-1">
            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-1.5">Productos ({{ order.items_count }})</p>
            <div v-for="(item, index) in order.items" :key="index" class="flex items-center justify-between text-xs">
                <span class="text-gray-700 dark:text-gray-300 truncate flex-1 min-w-0">{{ item.product_name }}</span>
                <span class="text-gray-400 ml-2 flex-shrink-0">{{ item.quantity }} x {{ formatCurrency(item.unit_price) }}</span>
            </div>
        </div>

        <!-- Actions: WhatsApp + detail link + money actions -->
        <div class="pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <a v-if="order.whats_app_link" :href="order.whats_app_link" target="_blank"
                    class="inline-flex items-center gap-1.5 text-2xs font-medium text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300 transition-colors">
                    <i class="pi pi-whatsapp !text-xs" />
                    WhatsApp
                </a>
                <a v-if="order.order_detail_url" :href="order.order_detail_url" target="_blank"
                    class="inline-flex items-center gap-1.5 text-2xs font-medium text-primary-600 dark:text-primary-400 hover:text-primary-700 dark:hover:text-primary-300 transition-colors">
                    <i class="pi pi-external-link !text-xs" />
                    Ver detalle
                </a>
            </div>

            <!-- Money actions the cashier can take without leaving the terminal -->
            <div v-if="canCollect || canExtend || canCancel" class="flex items-center gap-1">
                <Button v-if="canCollect" label="Cobrar" icon="pi pi-wallet" text size="small" severity="primary"
                    class="!text-2xs !uppercase !tracking-widest !font-bold !px-2"
                    @click="emit('collect')" />
                <Button v-if="canExtend" label="Extender" icon="pi pi-calendar-plus" text size="small" severity="secondary"
                    class="!text-2xs !uppercase !tracking-widest !font-bold !px-2"
                    @click="emit('extend')" />
                <Button v-if="canCancel" label="Cancelar" icon="pi pi-times" text size="small" severity="danger"
                    class="!text-2xs !uppercase !tracking-widest !font-bold !px-2"
                    @click="emit('cancel')" />
            </div>
        </div>
    </div>
</template>
