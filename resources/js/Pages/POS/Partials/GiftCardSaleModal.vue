<script setup>
import { computed, ref, watch } from 'vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';
import GiftCardPreview from '@/Components/GiftCards/GiftCardPreview.vue';

const props = defineProps({
    visible: { type: Boolean, default: false },
    // The sale is registered right after this dialog, so the button waits for it.
    loading: { type: Boolean, default: false },
    minAmount: { type: Number, default: 1 },
    maxAmount: { type: Number, default: 10000 },
    // Identity the card wears: the business logo, or the one of the platform.
    businessName: { type: String, default: null },
    businessLogoUrl: { type: String, default: null },
    // Artwork designed by the business in its gift card template.
    design: { type: Object, default: null },
});

const emit = defineEmits(['update:visible', 'submit']);

/** Mexican WhatsApp numbers are captured as ten digits, nothing else. */
const PHONE_LENGTH = 10;

// A gift card is valid for half a year, a full year or forever.
const expiryOptions = [
    { label: '6 meses', value: 6 },
    { label: '12 meses', value: 12 },
    { label: 'Sin vencimiento', value: null },
];

// Optional data stays folded behind its chip: the happy path is just the amount.
const pills = [
    { key: 'recipient', label: 'Para quién es' },
    { key: 'sender', label: 'De parte de' },
    { key: 'message', label: 'Mensaje' },
];

const amount = ref(null);
const recipientName = ref('');
const recipientPhone = ref('');
const senderName = ref('');
const message = ref('');
const expiresInMonths = ref(6);
const openPills = ref([]);
// Validation stays quiet until the cashier interacts with the dialog.
const touched = ref(false);

const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value || 0);
};

const roundMoney = (value) => Math.round((Number(value) || 0) * 100) / 100;

/** Typing and pasting both end up as digits only, never past a phone number. */
const sanitizePhone = (value) => String(value ?? '').replace(/\D/g, '').slice(0, PHONE_LENGTH);

const expiryLabel = computed(() => {
    return expiresInMonths.value === null ? 'Sin vencimiento' : `${expiresInMonths.value} meses`;
});

const resetForm = () => {
    amount.value = null;
    recipientName.value = '';
    recipientPhone.value = '';
    senderName.value = '';
    message.value = '';
    expiresInMonths.value = 6;
    openPills.value = [];
    touched.value = false;
};

watch(() => props.visible, (isVisible) => {
    if (isVisible) resetForm();
});

const isPhoneIncomplete = computed(() => {
    return recipientPhone.value !== '' && recipientPhone.value.length < PHONE_LENGTH;
});

const validationMessage = computed(() => {
    if (!touched.value) return '';

    const numeric = roundMoney(amount.value);

    if (numeric <= 0) return 'Captura el monto de la tarjeta de regalo.';
    if (numeric < props.minAmount) return `El monto mínimo es de ${formatCurrency(props.minAmount)}.`;
    if (numeric > props.maxAmount) return `El monto máximo es de ${formatCurrency(props.maxAmount)}.`;
    if (isPhoneIncomplete.value) return 'El teléfono del destinatario debe tener 10 dígitos.';

    return '';
});

const close = () => emit('update:visible', false);

const submit = () => {
    touched.value = true;

    if (validationMessage.value) {
        // An error inside a folded chip would never be seen: the chip opens.
        if (isPhoneIncomplete.value && !openPills.value.includes('recipient')) {
            openPills.value = [...openPills.value, 'recipient'];
        }

        return;
    }

    emit('submit', {
        amount: roundMoney(amount.value),
        recipient_name: recipientName.value.trim() || null,
        recipient_phone: recipientPhone.value || null,
        sender_name: senderName.value.trim() || null,
        message: message.value.trim() || null,
        expires_in_months: expiresInMonths.value,
    });
};

defineExpose({ resetForm });
</script>

<template>
    <Dialog :visible="visible" @update:visible="$emit('update:visible', $event)" modal :draggable="false"
        class="w-full max-w-lg" :breakpoints="{ '640px': '92vw' }" :pt="{
            root: { class: 'overflow-hidden' },
            content: { class: 'px-6 py-5 max-h-[72vh] overflow-y-auto overscroll-contain' },
            footer: { class: 'px-6 py-4' }
        }">
        <template #header>
            <div class="flex items-center gap-3">
                <div
                    class="w-9 h-9 rounded-full bg-primary-50 dark:bg-primary-900/30 flex items-center justify-center text-primary-500">
                    <i class="pi pi-gift !text-sm"></i>
                </div>
                <div>
                    <h3 class="text-lg font-light tracking-tight text-gray-900 dark:text-white m-0">Nueva tarjeta de regalo</h3>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Se cobra como una venta independiente</p>
                </div>
            </div>
        </template>

        <div class="flex flex-col gap-4">
            <!-- The card the customer will hold, updated while the form is filled -->
            <GiftCardPreview :design="design" :amount="roundMoney(amount)" :recipient-name="recipientName"
                :sender-name="senderName" :expiry-label="expiryLabel" :business-name="businessName"
                :business-logo-url="businessLogoUrl" />

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1.5">
                    <label for="gift-card-amount"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Monto *</label>
                    <InputNumber fluid v-model="amount" mode="currency" currency="MXN" locale="es-MX" placeholder="$0.00"
                        :min="0" :max="maxAmount" :minFractionDigits="2" :maxFractionDigits="2" class="w-full"
                        inputId="gift-card-amount" @input="touched = true"
                        :pt="{ input: { root: { class: 'w-full min-w-0 !py-3 !text-2xl !font-light' } } }" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="gift-card-expiry"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Vigencia</label>
                    <Select v-model="expiresInMonths" :options="expiryOptions" optionLabel="label" optionValue="value"
                        placeholder="Selecciona la vigencia" inputId="gift-card-expiry" class="w-full" fluid />
                </div>
            </div>

            <Message v-if="validationMessage" severity="error" variant="simple" size="small">
                {{ validationMessage }}
            </Message>


            <!-- Optional data: each chip unfolds its own fields -->
            <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
                <div v-if="isOpen('recipient')" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="gift-card-recipient"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Para quién es</label>
                        <InputText id="gift-card-recipient" v-model="recipientName" placeholder="Nombre del destinatario"
                            maxlength="120" class="w-full" :pt="{ root: { class: '!rounded-2xl' } }" />
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="gift-card-phone"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">WhatsApp del destinatario</label>
                        <InputText id="gift-card-phone" :model-value="recipientPhone"
                            @update:model-value="recipientPhone = sanitizePhone($event)" placeholder="10 dígitos"
                            maxlength="10" inputmode="numeric" class="w-full"
                            :pt="{ root: { class: '!rounded-2xl' } }" />
                        <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                            Solo números · {{ recipientPhone.length }}/{{ PHONE_LENGTH }}
                        </p>
                    </div>
                </div>

                <div v-if="isOpen('sender')" class="mt-4 flex flex-col gap-1.5">
                    <label for="gift-card-sender"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">De parte de</label>
                    <InputText id="gift-card-sender" v-model="senderName" placeholder="Nombre de quien la envía"
                        maxlength="120" class="w-full" :pt="{ root: { class: '!rounded-2xl' } }" />
                </div>

                <div v-if="isOpen('message')" class="mt-4 flex flex-col gap-1.5">
                    <label for="gift-card-message"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Mensaje</label>
                    <Textarea id="gift-card-message" v-model="message" rows="2" maxlength="300" autoResize
                        placeholder="Escribe unas palabras para quien la recibe" class="w-full"
                        :pt="{ root: { class: '!rounded-2xl' } }" />
                </div>
            </DisclosurePills>
        </div>

        <template #footer>
            <div class="flex items-center gap-2">
                <Button label="Cancelar" severity="secondary" text @click="close" :disabled="loading"
                    class="!text-xs !uppercase !tracking-widest !font-bold" />
                <Button label="Cobrar tarjeta" icon="pi pi-arrow-right" iconPos="right" :loading="loading"
                    :disabled="Boolean(validationMessage) || loading" @click="submit"
                    class="!text-xs !uppercase !tracking-widest !font-bold" />
            </div>
        </template>
    </Dialog>
</template>

