<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    visible: { type: Boolean, default: false },
    // Cart subtotal (list prices): the ceiling of the discount.
    subtotal: { type: Number, default: 0 },
    // Discount already applied to the cart: { mode: 'amount' | 'percent', value }.
    discount: { type: Object, default: () => ({ mode: 'amount', value: 0 }) },
});

const emit = defineEmits(['update:visible', 'apply']);

const discountModes = [
    { label: 'Monto', value: 'amount' },
    { label: 'Porcentaje', value: 'percent' },
];

const mode = ref('amount');
const value = ref(0);

const roundMoney = (amount) => Math.round((Number(amount) || 0) * 100) / 100;

// Every time the dialog opens it starts from the discount the cart already has.
watch(() => props.visible, (isVisible) => {
    if (!isVisible) return;

    mode.value = props.discount?.mode === 'percent' ? 'percent' : 'amount';
    value.value = Number(props.discount?.value) || 0;
});

/** The discount in money: a percentage is resolved against the current subtotal. */
const amountPreview = computed(() => {
    const numeric = roundMoney(value.value);

    if (mode.value === 'percent') {
        return Math.min(roundMoney(props.subtotal * (numeric / 100)), props.subtotal);
    }

    return Math.min(numeric, props.subtotal);
});

const totalPreview = computed(() => roundMoney(props.subtotal - amountPreview.value));

const validationMessage = computed(() => {
    const numeric = Number(value.value) || 0;

    if (numeric <= 0) return 'Captura un descuento mayor a cero.';
    if (mode.value === 'percent' && numeric > 100) return 'El porcentaje no puede ser mayor a 100.';
    if (mode.value === 'amount' && numeric > props.subtotal) return 'El descuento no puede ser mayor al subtotal del carrito.';

    return '';
});

const formatCurrency = (amount) => {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(amount || 0);
};

const close = () => emit('update:visible', false);

const applyDiscount = () => {
    if (validationMessage.value) return;

    emit('apply', { mode: mode.value, value: roundMoney(value.value) });
    close();
};

const removeDiscount = () => {
    emit('apply', { mode: 'amount', value: 0 });
    close();
};
</script>

<template>
    <Dialog :visible="visible" @update:visible="$emit('update:visible', $event)" modal :draggable="false"
        class="w-full max-w-md" :breakpoints="{ '640px': '92vw' }" :pt="{
            root: { class: 'dark:bg-[#232323] border-none shadow-2xl rounded-3xl overflow-hidden' },
            content: { class: 'dark:bg-[#232323] px-6 py-5' },
            footer: { class: 'dark:bg-[#232323] border-t border-gray-100 dark:border-[#3a3a3a] px-6 py-4' }
        }">
        <template #header>
            <div class="flex items-center gap-3">
                <div
                    class="w-9 h-9 rounded-full bg-primary-50 dark:bg-primary-900/30 flex items-center justify-center text-primary-500">
                    <i class="pi pi-percentage !text-sm"></i>
                </div>
                <div>
                    <h3 class="text-lg font-light tracking-tight text-gray-900 dark:text-white m-0">Descuento del carrito</h3>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Se aplica sobre el subtotal</p>
                </div>
            </div>
        </template>

        <div class="flex flex-col gap-5">
            <!-- Amount or percentage -->
            <div class="flex flex-col gap-1.5">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Tipo de descuento</label>
                <SelectButton v-model="mode" :options="discountModes" optionLabel="label" optionValue="value"
                    :allowEmpty="false" class="w-full" :pt="{
                        root: { class: '!rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border !border-gray-100 dark:!border-[#3a3a3a] !p-1' },
                        pcToggleButton: { root: { class: '!rounded-xl !border-none !bg-transparent' } }
                    }" />
            </div>

            <div class="flex flex-col gap-1.5">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    {{ mode === 'percent' ? 'Porcentaje' : 'Monto' }}
                </label>
                <InputNumber v-if="mode === 'amount'" v-model="value" mode="currency" currency="MXN" :min="0"
                    :minFractionDigits="2" :maxFractionDigits="2" class="w-full" inputId="cart-discount-amount"
                    :pt="{ input: { root: { class: 'w-full min-w-0 !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] !py-3 !text-2xl !font-light !text-gray-900 dark:!text-white' } } }" />
                <InputNumber v-else v-model="value" mode="decimal" suffix="%" :min="0" :minFractionDigits="0"
                    :maxFractionDigits="2" class="w-full" inputId="cart-discount-percent"
                    :pt="{ input: { root: { class: 'w-full min-w-0 !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] !py-3 !text-2xl !font-light !text-gray-900 dark:!text-white' } } }" />
                <Message v-if="validationMessage" severity="error" variant="simple" size="small">{{ validationMessage }}</Message>
            </div>

            <!-- Preview -->
            <div
                class="rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] p-4 flex flex-col gap-2">
                <div class="flex items-center justify-between">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Subtotal</span>
                    <span class="font-mono text-sm text-gray-700 dark:text-gray-300">{{ formatCurrency(subtotal) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Descuento</span>
                    <span class="font-mono text-sm font-bold text-red-500">-{{ formatCurrency(amountPreview) }}</span>
                </div>
                <div class="flex items-end justify-between pt-2 border-t border-gray-200 dark:border-[#3a3a3a]">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-400 m-0">Nuevo total</span>
                    <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white leading-none">{{ formatCurrency(totalPreview) }}</span>
                </div>
            </div>
        </div>

        <template #footer>
            <div class="flex items-center gap-2">
                <Button label="Cancelar" severity="secondary" text @click="close"
                    class="!rounded-full !text-xs !uppercase !tracking-widest !font-bold" />
                <Button label="Aplicar" icon="pi pi-check" :disabled="Boolean(validationMessage)"
                    @click="applyDiscount" class="!rounded-full !text-xs !uppercase !tracking-widest !font-bold" />
            </div>
        </template>
    </Dialog>
</template>

