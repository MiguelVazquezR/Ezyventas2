<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';

const props = defineProps({
    visible: { type: Boolean, default: false },
    // Money the cart can still take: the card discounts at most this amount.
    maxAmount: { type: Number, default: 0 },
});

const emit = defineEmits(['update:visible', 'apply']);

const code = ref('');
const isChecking = ref(false);
const errorMessage = ref('');
// Card validated by the server: it carries the balance and the status.
const giftCard = ref(null);
const isScannerVisible = ref(false);

const resetState = () => {
    code.value = '';
    isChecking.value = false;
    errorMessage.value = '';
    giftCard.value = null;
};

watch(() => props.visible, (isVisible) => {
    if (isVisible) resetState();
});

const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value || 0);
};

/** Balance of the card that the cart can actually use right now. */
const appliedAmount = computed(() => {
    if (!giftCard.value) return 0;

    return Math.min(Number(giftCard.value.balance) || 0, Math.max(Number(props.maxAmount) || 0, 0));
});

const canApply = computed(() => Boolean(giftCard.value) && appliedAmount.value > 0);

const checkCode = async () => {
    const typed = code.value.trim();

    if (!typed) {
        errorMessage.value = 'Captura el código de la tarjeta de regalo.';
        return;
    }

    isChecking.value = true;
    errorMessage.value = '';
    giftCard.value = null;

    try {
        const { data } = await axios.post(route('pos.gift-cards.validate'), { code: typed });
        giftCard.value = data.gift_card;
    } catch (error) {
        errorMessage.value = error?.response?.data?.message
            || 'No se pudo validar el código de la tarjeta.';
    } finally {
        isChecking.value = false;
    }
};

/** The camera read the code: it lands in the field and is validated at once. */
const handleScanned = (scannedCode) => {
    isScannerVisible.value = false;
    code.value = String(scannedCode || '').toUpperCase();
    void checkCode();
};

const close = () => emit('update:visible', false);

const apply = () => {
    if (!canApply.value) return;

    emit('apply', { ...giftCard.value, applied_amount: appliedAmount.value });
    close();
};
</script>

<template>
    <Dialog :visible="visible" @update:visible="$emit('update:visible', $event)" modal :draggable="false"
        class="w-full max-w-md" :breakpoints="{ '640px': '92vw' }" :pt="{
            root: { class: 'overflow-hidden' },
            content: { class: 'px-6 py-5' },
            footer: { class: 'px-6 py-4' }
        }">
        <template #header>
            <div class="flex items-center gap-3">
                <div
                    class="w-9 h-9 rounded-full bg-accent-orange-soft dark:bg-primary-900/30 flex items-center justify-center text-accent-orange-strong">
                    <i class="pi pi-gift !text-sm"></i>
                </div>
                <div>
                    <h3 class="text-lg font-light tracking-tight text-gray-900 dark:text-white m-0">Tarjeta de regalo</h3>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Se aplica como descuento en el carrito</p>
                </div>
            </div>
        </template>

        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-1.5">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Código</label>
                <div class="flex items-center gap-2">
                    <InputText v-model="code" placeholder="XXXX-XXXX-XXXX-XXXX" maxlength="40" inputId="gift-card-code"
                        class="w-full font-mono !tracking-wider" autocomplete="off"
                        @keydown.enter.prevent="checkCode" />
                    <Button icon="pi pi-camera" severity="secondary" outlined rounded
                        v-tooltip.bottom="'Escanear con la cámara'" aria-label="Escanear código"
                        class="!w-10 !h-10 shrink-0" @click="isScannerVisible = true" />
                </div>
                <Message v-if="errorMessage" severity="error" variant="simple" size="small">{{ errorMessage }}</Message>
            </div>

            <Button label="Validar código" icon="pi pi-search" severity="secondary" outlined :loading="isChecking"
                :disabled="!code.trim() || isChecking" @click="checkCode" class="!rounded-full" />

            <!-- Card found: balance, status and what the sale would take -->
            <div v-if="giftCard"
                class="rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] p-4 flex flex-col gap-2">
                <div class="flex items-center justify-between gap-3">
                    <span class="font-mono text-sm font-semibold tracking-wider text-gray-900 dark:text-white break-all">
                        {{ giftCard.code }}
                    </span>
                    <Badge :value="giftCard.status?.label" :severity="giftCard.status?.color || 'secondary'" class="!text-2xs" />
                </div>

                <div class="flex items-center justify-between">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Saldo disponible</span>
                    <span class="text-sm tabular-nums text-gray-700 dark:text-gray-300">{{ formatCurrency(giftCard.balance) }}</span>
                </div>

                <div v-if="giftCard.expires_at_label" class="flex items-center justify-between">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Vence</span>
                    <span class="text-sm tabular-nums text-gray-700 dark:text-gray-300">{{ giftCard.expires_at_label }}</span>
                </div>

                <div class="flex items-end justify-between pt-2 border-t border-gray-200 dark:border-[#3a3a3a]">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-400 m-0">Se aplicará</span>
                    <span class="text-2xl font-light tracking-tight tabular-nums text-red-500 leading-none">
                        -{{ formatCurrency(appliedAmount) }}
                    </span>
                </div>

                <p v-if="appliedAmount < Number(giftCard.balance)" class="text-3xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    El saldo restante queda guardado en la tarjeta.
                </p>
            </div>
        </div>

        <template #footer>
            <div class="flex items-center gap-2">
                <Button label="Cancelar" severity="secondary" text @click="close"
                    class="!text-xs !uppercase !tracking-widest !font-bold" />
                <Button label="Aplicar" icon="pi pi-check" :disabled="!canApply" @click="apply"
                    class="!text-xs !uppercase !tracking-widest !font-bold" />
            </div>
        </template>

        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScanned" />
    </Dialog>
</template>
