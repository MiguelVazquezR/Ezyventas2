<script setup>
import { computed, nextTick, ref } from 'vue';
import { useVirtualNumpad } from '@/Composables/useVirtualNumpad';

// Read only mirror of the order breakdown. The shipping fee is the only value
// edited here: it sits next to the total it changes instead of in a loose field.
const props = defineProps({
    cartTotal: { type: Number, default: 0 },
    shippingCost: { type: Number, default: 0 },
    grandTotal: { type: Number, default: 0 },
    isDelivery: Boolean,
    paymentType: { type: String, default: 'on_delivery' },
});

const emit = defineEmits(['update:shippingCost']);

const { isEnabled: numpadEnabled, open: openNumpad, close: closeNumpad } = useVirtualNumpad();

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

/**
 * Every payment mode owns an icon and a tone so switching it inside the
 * breakdown reads at a glance, not only by the copy.
 */
const paymentNote = computed(() => {
    if (props.paymentType === 'immediate') {
        return {
            key: 'immediate',
            icon: 'pi pi-wallet',
            title: 'Pago inmediato',
            description: `El cobro se registra al confirmar el pedido: se cobrarán ${formatCurrency(props.grandTotal)} y el pedido sigue en la lista de pendientes de entrega.`,
            surface: 'bg-accent-green-soft border-accent-green/30',
            accent: 'text-accent-green-strong',
        };
    }

    return {
        key: 'on_delivery',
        icon: 'pi pi-clock',
        title: 'Pago contra entrega',
        description: 'El cobro se registra cuando el cliente recibe o recoge el pedido.',
        surface: 'bg-accent-blue-soft border-accent-blue/30',
        accent: 'text-accent-blue-strong',
    };
});

const isEditingShipping = ref(false);
const shippingEditor = ref(null);

// A zero travels as null so the editor starts on the '$0.00' placeholder and
// the cashier types the amount instead of clearing a zero first.
const shippingInputValue = computed(() => (props.shippingCost > 0 ? props.shippingCost : null));

const startEditingShipping = async () => {
    isEditingShipping.value = true;

    await nextTick();
    shippingEditor.value?.querySelector('input')?.focus();
};

const stopEditingShipping = () => {
    isEditingShipping.value = false;
    closeNumpad();
};

const setShippingCost = (value) => emit('update:shippingCost', value ?? null);

const openShippingNumpad = (event) => openNumpad({
    get: () => shippingInputValue.value,
    set: (value) => emit('update:shippingCost', value),
    mode: 'currency',
    label: 'Cargo por envío',
    element: event.target,
});
</script>

<template>
    <div class="flex flex-col gap-4 p-5 rounded-3xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]">
        <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Desglose del pedido</p>

        <!-- The note swaps icon, copy and tone with the selected payment method. -->
        <Transition name="payment-note" mode="out-in">
            <div :key="paymentNote.key" class="flex items-start gap-3 p-4 rounded-2xl border"
                :class="paymentNote.surface">
                <div class="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0 bg-white dark:bg-[#232323]"
                    :class="paymentNote.accent">
                    <i :class="[paymentNote.icon, '!text-base']"></i>
                </div>
                <div class="flex flex-col gap-1">
                    <span class="text-sm font-semibold m-0" :class="paymentNote.accent">{{ paymentNote.title }}</span>
                    <span class="text-xs text-gray-600 dark:text-gray-400 leading-relaxed">
                        {{ paymentNote.description }}
                    </span>
                </div>
            </div>
        </Transition>

        <div class="flex flex-col gap-2">
            <div class="flex items-center justify-between gap-4">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Productos</span>
                <span class="text-sm text-gray-700 dark:text-gray-300">{{ formatCurrency(cartTotal) }}</span>
            </div>

            <div v-if="isDelivery" class="flex items-center justify-between gap-4">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Envío</span>

                <!-- Both the amount and the pencil switch the row into edit mode. -->
                <button v-if="!isEditingShipping" type="button" aria-label="Editar cargo por envío"
                    class="group flex items-center gap-2 rounded-full pl-3 pr-2 py-1 transition-colors hover:bg-white dark:hover:bg-[#232323]"
                    @click="startEditingShipping">
                    <span class="text-sm font-medium"
                        :class="shippingCost > 0 ? 'text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400'">
                        {{ formatCurrency(shippingCost) }}
                    </span>
                    <i class="pi pi-pencil !text-xs text-gray-400 transition-colors group-hover:text-primary-500"></i>
                </button>

                <span v-else ref="shippingEditor" class="inline-flex">
                    <InputNumber :model-value="shippingInputValue" :min="0" :readonly="numpadEnabled" mode="currency"
                        currency="MXN" locale="es-MX" placeholder="$0.00"
                        :pt="{ pcInputText: { root: { class: 'w-36 transition-colors !py-1.5 !text-sm' } } }"
                        @update:model-value="setShippingCost" @focus="openShippingNumpad" @blur="stopEditingShipping"
                        @keydown.enter="stopEditingShipping" />
                </span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.payment-note-enter-active,
.payment-note-leave-active {
    transition: opacity 0.2s ease, transform 0.2s ease;
}

.payment-note-enter-from {
    opacity: 0;
    transform: translateY(-6px) scale(0.98);
}

.payment-note-leave-to {
    opacity: 0;
    transform: translateY(6px) scale(0.98);
}
</style>
