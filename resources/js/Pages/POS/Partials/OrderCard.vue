<script setup>
/**
 * One order of the unified orders modal. It renders both channels with the same
 * layout: counter orders (pedidos creados en el POS) and online store orders.
 * Online orders can move through their own status flow; counter orders are read
 * only and link to the transaction detail.
 */
const props = defineProps({
    order: { type: Object, required: true },
    channel: { type: String, default: 'counter' },
    updating: { type: Boolean, default: false },
});

const emit = defineEmits(['status-change']);

const formatCurrency = (num) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num || 0);

const formatDate = (iso) => {
    if (!iso) return '';

    return new Date(iso).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
};

const severity = () => props.order.status?.color || 'secondary';

const deliveryLabel = () => props.order.delivery_type === 'pickup' ? 'Recoger en tienda' : 'Envío a domicilio';

const isPaid = () => (props.order.remaining_due ?? 0) <= 0.01;
</script>

<template>
    <div class="bg-gray-50 dark:bg-[#1a1a1a] rounded-2xl border border-gray-100 dark:border-[#3a3a3a] p-4 hover:border-primary-500/40 transition-colors">
        <div class="flex items-start justify-between gap-4 mb-3">
            <!-- Left: order info -->
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-3 mb-1.5">
                    <span class="font-mono font-bold text-primary-600 dark:text-primary-400 text-sm">#{{ order.order_number }}</span>
                    <Tag :value="order.status.label" :severity="severity()" class="!text-2xs !uppercase !tracking-widest !font-bold" />
                </div>
                <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ order.customer_name }}</p>
                <p v-if="order.customer_phone" class="text-xs text-gray-500 m-0 mt-0.5">{{ order.customer_phone }}</p>
                <div class="flex items-center gap-3 mt-2">
                    <span class="text-2xs text-gray-400 uppercase tracking-wider">{{ deliveryLabel() }}</span>
                    <span class="text-2xs text-gray-400">{{ formatDate(order.scheduled_at || order.created_at) }}</span>
                </div>
            </div>

            <!-- Right: total + status change -->
            <div class="flex flex-col items-end gap-2 flex-shrink-0">
                <span class="text-lg font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(order.total) }}</span>

                <div v-if="channel === 'online' && order.all_statuses?.length > 0" class="flex items-center gap-1.5">
                    <Select
                        :modelValue="null"
                        :options="order.all_statuses"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Cambiar estado"
                        class="w-[140px]"
                        :disabled="updating"
                        :pt="{ root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a]' } }"
                        @update:modelValue="(value) => emit('status-change', value)"
                    />
                </div>

                <span v-else-if="channel === 'counter'" class="text-2xs font-bold uppercase tracking-widest"
                    :class="isPaid() ? 'text-green-600 dark:text-green-400' : 'text-orange-600 dark:text-orange-400'">
                    {{ isPaid() ? 'Pagado' : `Por cobrar ${formatCurrency(order.remaining_due)}` }}
                </span>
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

        <!-- Actions: WhatsApp + detail link -->
        <div class="pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-between">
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
        </div>
    </div>
</template>
