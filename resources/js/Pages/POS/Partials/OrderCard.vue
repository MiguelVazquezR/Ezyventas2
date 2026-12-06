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
 * dialog enables them one by one because it knows the order. A paid order that
 * already left the store also offers to be handed to the customer, and the
 * dialog decides when that action is valid.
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
    // Paid order still on its way: it can be marked as delivered.
    canDeliver: { type: Boolean, default: false },
    // The delivery request of this card is in flight.
    delivering: { type: Boolean, default: false },
});

const emit = defineEmits(['status-change', 'collect', 'cancel', 'extend', 'deliver']);

/** Orders from the online store never touch the till: they only move status. */
const isOnline = computed(() => props.order.source === 'online');

/**
 * The online store tints the card so a mixed list reads at a glance, and an order
 * nobody has reviewed yet wears the amber of the pending work.
 */
const cardClass = computed(() => {
    if (props.order.needs_review) {
        return 'bg-amber-50/70 dark:bg-amber-900/10 border-amber-300 dark:border-amber-900/40';
    }

    return isOnline.value
        ? 'bg-accent-blue-soft/40 dark:bg-blue-900/10 border-accent-blue/30 dark:border-blue-900/30'
        : 'bg-gray-50 dark:bg-[#1a1a1a] border-gray-200 dark:border-[#3a3a3a]';
});

const channelLabel = computed(() => isOnline.value ? 'Tienda en línea' : 'Mostrador POS');

const channelIcon = computed(() => isOnline.value ? 'pi pi-globe' : 'pi pi-shop');

/** How the customer pays: cash arrives at the counter, the gateway does the rest. */
const paymentMethod = computed(() => {
    if (!props.order.payment_method_label) return null;

    return {
        label: props.order.payment_method_label,
        icon: props.order.payment_method === 'cash' ? 'pi pi-money-bill' : 'pi pi-credit-card',
    };
});

const formatCurrency = (num) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num || 0);

/** Delivery moment as the cashier reads it: today, tomorrow or the plain date. */
const formatSchedule = (iso) => {
    if (!iso) return '';

    const date = new Date(iso);
    const today = new Date();
    const tomorrow = new Date(today);
    tomorrow.setDate(today.getDate() + 1);

    const time = date.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });

    if (date.toDateString() === today.toDateString()) return `Hoy, ${time}`;
    if (date.toDateString() === tomorrow.toDateString()) return `Mañana, ${time}`;

    return `${date.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })}, ${time}`;
};

/** Due dates arrive as a plain date, so they are read without any time shift. */
const formatDueDate = (value) => {
    if (!value) return '';

    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });
};

const severity = () => props.order.status?.color || 'secondary';

const deliveryLabel = () => props.order.delivery_type === 'pickup' ? 'Recoger en tienda' : 'Envío a domicilio';

const deliveryIcon = () => props.order.delivery_type === 'pickup' ? 'pi pi-shopping-bag' : 'pi pi-map-marker';

const isPaid = () => props.order.is_paid ?? (Number(props.order.remaining_due ?? 0) <= 0.01);

/**
 * The status select is the status of the order, not an empty action field: it
 * only reports a real move, so the card never shows a status the order no
 * longer has.
 */
const onStatusSelected = (value) => {
    if (!value || value === props.order.status?.value) return;

    emit('status-change', value);
};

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
        <div class="flex flex-wrap items-start justify-between gap-4 mb-3">
            <!-- Left: folio, channel and customer -->
            <div class="flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2 mb-1.5">
                    <span class="font-bold tabular-nums text-primary-600 dark:text-primary-400 text-sm">#{{ order.order_number }}</span>
                    <!-- Canal del pedido: mostrador o tienda en línea -->
                    <Tag v-if="showChannel" :value="channelLabel" :icon="channelIcon"
                        :severity="isOnline ? 'info' : 'secondary'"
                        class="!text-2xs !uppercase !tracking-widest !font-bold !rounded-full" />
                    <!-- Nadie ha revisado el pedido: hay que moverle el estado. El punto
                         punzante lo separa de las etiquetas que solo informan. -->
                    <span v-if="order.needs_review"
                        class="inline-flex items-center gap-1.5 bg-accent-orange-soft text-accent-orange-strong dark:bg-orange-900/25 dark:text-orange-300 text-2xs uppercase tracking-widest font-bold px-2.5 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-orange-500 animate-pulse" />
                        Por revisar
                    </span>
                    <!-- Los pedidos de mostrador no tienen selector de estado -->
                    <Tag v-if="!isOnline" :value="order.status.label" :severity="severity()"
                        class="!text-2xs !uppercase !tracking-widest !font-bold !rounded-full" />
                </div>

                <div class="flex flex-wrap items-baseline gap-2">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ order.customer_name }}</p>
                    <span v-if="order.customer_phone" class="text-xs text-gray-500">{{ order.customer_phone }}</span>
                </div>

                <div class="flex flex-wrap items-center gap-3 mt-1.5">
                    <span class="inline-flex items-center gap-1 text-2xs text-gray-500">
                        <i :class="deliveryIcon()" class="!text-3xs" />
                        {{ deliveryLabel() }}
                    </span>
                    <span class="inline-flex items-center gap-1 text-2xs text-gray-500">
                        <i class="pi pi-clock !text-3xs" />
                        {{ formatSchedule(order.scheduled_at || order.created_at) }}
                    </span>
                    <span v-if="order.expiration_date"
                        class="text-2xs font-bold uppercase tracking-widest px-2 py-0.5 rounded-full border"
                        :class="expirationClass()">
                        {{ formatDueDate(order.expiration_date) }} · {{ expirationLabel() }}
                    </span>
                </div>
            </div>

            <!-- Right: total, status and money -->
            <div class="flex flex-col items-end gap-1.5 flex-shrink-0">
                <span class="text-3xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(order.total) }}</span>

                <div v-if="isOnline && order.all_statuses?.length > 0" class="flex flex-col items-end gap-1">
                    <!-- El selector no es un campo vacío: imprime el estado que el
                         pedido tiene ahora y desde aquí se mueve al siguiente. -->
                    <Select
                        :modelValue="order.status?.value ?? null"
                        :options="order.all_statuses"
                        optionLabel="label"
                        optionValue="value"
                        :optionDisabled="(option) => option.value === order.status?.value"
                        class="w-[178px]"
                        :disabled="updating"
                        :pt="{
                            root: {
                                class: [
                                    '!rounded-2xl !bg-white dark:!bg-[#1a1a1a]',
                                    order.needs_review
                                        ? '!border-amber-400 dark:!border-amber-500/70'
                                        : '!border-gray-200 dark:!border-[#3a3a3a]',
                                ],
                            },
                        }"
                        @update:modelValue="onStatusSelected"
                    />
                    <!-- Marca de trabajo pendiente: el pedido deja de estarlo al cambiar de estado -->
                    <span v-if="order.needs_review"
                        class="inline-flex items-center gap-1 text-2xs font-bold uppercase tracking-widest text-amber-700 dark:text-amber-400">
                        <i class="pi pi-arrow-up !text-3xs" />
                        Confírmalo para revisarlo
                    </span>
                </div>

                <!-- El dinero sigue siendo de la venta: la tarjeta dice si ya se cobró -->
                <div class="flex flex-col items-end gap-0.5">
                    <span class="inline-flex items-center gap-1 text-2xs font-bold uppercase tracking-widest"
                        :class="isPaid() ? 'text-accent-green-strong dark:text-green-400' : 'text-orange-600 dark:text-orange-400'">
                        <i :class="isPaid() ? 'pi pi-check-circle' : 'pi pi-exclamation-circle'" class="!text-3xs" />
                        {{ isPaid() ? 'Pagado' : `Por cobrar ${formatCurrency(order.remaining_due)}` }}
                    </span>
                    <span v-if="paymentMethod" class="inline-flex items-center gap-1 text-2xs text-gray-500">
                        <i :class="paymentMethod.icon" class="!text-3xs" />
                        {{ paymentMethod.label }}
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
                <span class="text-gray-500 ml-2 flex-shrink-0 tabular-nums">{{ item.quantity }} x {{ formatCurrency(item.unit_price) }}</span>
            </div>
        </div>

        <!-- Actions: WhatsApp + detail link + delivery + money actions -->
        <div class="pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-4">
                <a v-if="order.whats_app_link" :href="order.whats_app_link" target="_blank"
                    class="inline-flex items-center gap-1.5 text-2xs font-bold uppercase tracking-widest text-accent-green-strong hover:text-green-700 dark:hover:text-green-300 transition-colors">
                    <i class="pi pi-whatsapp !text-xs" />
                    WhatsApp
                </a>
                <a v-if="order.order_detail_url" :href="order.order_detail_url" target="_blank"
                    class="inline-flex items-center gap-1.5 text-2xs font-bold uppercase tracking-widest text-primary-600 dark:text-primary-400 hover:text-primary-700 dark:hover:text-primary-300 transition-colors">
                    <i class="pi pi-external-link !text-xs" />
                    Ver detalle
                </a>
            </div>

            <div v-if="canDeliver || canCollect || canExtend || canCancel" class="flex flex-wrap items-center gap-1">
                <!-- Pedido pagado que ya salió de la tienda: se entrega al cliente -->
                <Button v-if="canDeliver" label="Marcar entregado" icon="pi pi-box" text size="small" severity="success"
                    class="!text-2xs !uppercase !tracking-widest !font-bold !px-2"
                    :loading="delivering"
                    @click="emit('deliver')" />
                <!-- Money actions the cashier can take without leaving the terminal -->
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
