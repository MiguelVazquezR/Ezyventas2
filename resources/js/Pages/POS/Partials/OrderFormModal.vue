<script setup>
import { computed, reactive, ref, watch } from 'vue';
import {
    ADDRESS_MAX_LENGTH,
    createEmptyAddress,
    formatAddress,
    isAddressComplete,
    isAddressEmpty,
    normalizeAddress,
    toCustomerAddress,
} from '@/Composables/orderAddress';
import CustomerStep from './OrderWizard/CustomerStep.vue';
import DeliveryStep from './OrderWizard/DeliveryStep.vue';
import FulfillmentStep from './OrderWizard/FulfillmentStep.vue';

const props = defineProps({
    visible: Boolean,
    cartTotal: { type: Number, default: 0 },
    client: { type: Object, default: null },
    loading: Boolean,
});

const emit = defineEmits(['update:visible', 'submit', 'select-customer', 'customer-created']);

// Stepper values: 1 delivery modality, 2 customer, 3 logistics and address.
const LAST_STEP = 3;

const currentStep = ref(1);
const stepErrors = ref([]);

// Most orders are prepared right away, so one hour from now is the usual
// starting point; the cashier only moves it when the customer asks otherwise.
const defaultDeliveryDate = () => {
    const date = new Date();
    date.setSeconds(0, 0);
    date.setHours(date.getHours() + 1);

    return date;
};

const form = reactive({
    fulfillment: 'delivery',
    contact_name: '',
    contact_phone: '',
    address: createEmptyAddress(),
    delivery_date: defaultDeliveryDate(),
    // Starts blank so the placeholder "$0.00" shows and the cashier types
    // without clearing a zero first. A blank value means 0.
    shipping_cost: null,
    notes: '',
    save_customer_address: true,
    // 'on_delivery' (contra entrega) or 'immediate' (pago inmediato). The parent
    // decides whether the payment modal opens before the order is created.
    payment_type: 'on_delivery',
});

const isDelivery = computed(() => form.fulfillment === 'delivery');

const clientAddress = computed(() => normalizeAddress(props.client?.address));

const hasClientAddress = computed(() => !isAddressEmpty(clientAddress.value));

const shippingAddress = computed(() => (isDelivery.value ? formatAddress(form.address) : ''));

const shippingCost = computed(() => (isDelivery.value ? Math.max(Number(form.shipping_cost) || 0, 0) : 0));

const grandTotal = computed(() => (Number(props.cartTotal) || 0) + shippingCost.value);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

/**
 * One validator per step: the cashier never reaches the confirmation with
 * missing data, and the address is only required when the order is delivered.
 */
const stepValidators = {
    1: () => (['delivery', 'pickup'].includes(form.fulfillment)
        ? []
        : ['Elige cómo se entrega el pedido.']),
    2: () => {
        const errors = [];

        if (form.contact_name.trim().length < 2) errors.push('Escribe el nombre de quien recibe el pedido.');
        if (form.contact_phone.trim().length > 20) errors.push('El teléfono no puede tener más de 20 caracteres.');

        return errors;
    },
    3: () => {
        const errors = [];

        if (!form.delivery_date) errors.push('Indica la fecha y hora del pedido.');

        if (isDelivery.value && !isAddressComplete(form.address)) {
            errors.push('Completa la calle, la colonia y la ciudad de entrega.');
        }

        if (isDelivery.value && shippingAddress.value.length > ADDRESS_MAX_LENGTH) {
            errors.push(`La dirección no puede superar ${ADDRESS_MAX_LENGTH} caracteres.`);
        }

        return errors;
    },
};

const firstInvalidStep = () => [1, 2, 3].find((step) => stepValidators[step]().length > 0) ?? LAST_STEP;

const nextStep = () => {
    const errors = stepValidators[currentStep.value]();
    stepErrors.value = errors;

    if (errors.length > 0) return;

    currentStep.value = Math.min(currentStep.value + 1, LAST_STEP);
};

const previousStep = () => {
    stepErrors.value = [];
    currentStep.value = Math.max(currentStep.value - 1, 1);
};

/**
 * The selected customer prefills the contact and the delivery address. A
 * customer without a saved address leaves the address form empty so the
 * cashier can type it from scratch.
 */
const applyClient = (client) => {
    form.contact_name = client?.name ?? '';
    form.contact_phone = client?.phone ?? '';
    form.address = normalizeAddress(client?.address);
};

const resetForm = () => {
    currentStep.value = 1;
    stepErrors.value = [];
    form.fulfillment = 'delivery';
    form.contact_name = '';
    form.contact_phone = '';
    form.address = createEmptyAddress();
    form.delivery_date = defaultDeliveryDate();
    form.shipping_cost = null;
    form.notes = '';
    form.save_customer_address = true;
    form.payment_type = 'on_delivery';
};

watch(() => props.visible, (visible) => {
    if (!visible) return;

    resetForm();
    applyClient(props.client);
});

watch(() => props.client, (client) => {
    if (props.visible) applyClient(client);
});

const handleSubmit = () => {
    const errors = [1, 2, 3].flatMap((step) => stepValidators[step]());
    stepErrors.value = errors;

    if (errors.length > 0) {
        currentStep.value = firstInvalidStep();

        return;
    }

    emit('submit', {
        contact_name: form.contact_name.trim(),
        contact_phone: form.contact_phone.trim(),
        fulfillment: form.fulfillment,
        delivery_date: form.delivery_date,
        shipping_address: shippingAddress.value,
        shipping_cost: shippingCost.value,
        notes: form.notes.trim(),
        customer_address: isDelivery.value ? toCustomerAddress(form.address) : null,
        save_customer_address: isDelivery.value && form.save_customer_address && Boolean(props.client?.id),
        payment_type: form.payment_type,
    });
};
</script>

<template>
    <Dialog :visible="visible" @update:visible="(value) => emit('update:visible', value)" modal
        header="Crear un nuevo pedido" class="w-full max-w-3xl"
        :breakpoints="{ '1199px': '75vw', '575px': '95vw' }"
        :pt="{
            root: { class: 'overflow-hidden' },
            header: { class: 'px-6 md:px-8 py-5 md:py-6' },
            title: { class: 'text-xl md:text-2xl font-light tracking-tight m-0' },
            content: { class: 'px-6 md:px-8 py-0 overflow-x-hidden' },
            footer: { class: 'px-6 md:px-8 py-4 md:py-5' }
        }">

        <Stepper v-model:value="currentStep" class="w-full" @update:value="stepErrors = []">
            <!-- The step list stays pinned while the long last step scrolls. -->
            <div
                class="sticky top-0 z-10 -mx-6 md:-mx-8 px-6 md:px-8 pt-6 pb-3 bg-white dark:bg-[#232323]">
                <StepList :pt="{ root: { class: '!p-0 !overflow-x-hidden' } }">
                    <Step :value="1">Entrega</Step>
                    <!-- Going back is always allowed; moving forward stays behind "Continuar". -->
                    <Step :value="2" :disabled="currentStep < 2">Cliente</Step>
                    <Step :value="3" :disabled="currentStep < 3">Logística</Step>
                </StepList>
            </div>

            <StepPanels :pt="{ root: { class: '!p-0 !mt-6' } }">
                <StepPanel :value="1" :pt="{ root: { class: '!p-0' } }">
                    <FulfillmentStep v-model="form.fulfillment" />
                </StepPanel>

                <StepPanel :value="2" :pt="{ root: { class: '!p-0' } }">
                    <CustomerStep :client="client" :contact-name="form.contact_name"
                        :contact-phone="form.contact_phone"
                        @update:contact-name="(value) => form.contact_name = value"
                        @update:contact-phone="(value) => form.contact_phone = value"
                        @select-customer="(customer) => emit('select-customer', customer)"
                        @customer-created="(customer) => emit('customer-created', customer)" />
                </StepPanel>

                <StepPanel :value="3" :pt="{ root: { class: '!p-0' } }">
                    <DeliveryStep :form="form" :cart-total="cartTotal" :client-has-address="hasClientAddress"
                        :can-save-customer-address="Boolean(client?.id)" />
                </StepPanel>
            </StepPanels>
        </Stepper>

        <div v-if="stepErrors.length" class="flex flex-col gap-1 mt-4">
            <Message v-for="error in stepErrors" :key="error" severity="error" variant="simple" size="small">
                {{ error }}
            </Message>
        </div>

        <div class="flex justify-end mt-6 pb-6">
            <div
                class="flex flex-col items-end gap-1 px-6 py-4 rounded-3xl border border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]">
                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Total del pedido</p>
                <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 leading-none">
                    {{ formatCurrency(grandTotal) }}
                </p>
            </div>
        </div>

        <template #footer>
            <div class="flex items-center justify-between gap-3 w-full">
                <Button v-if="currentStep > 1" label="Atrás" icon="pi pi-arrow-left" severity="secondary" text
                    :disabled="loading" @click="previousStep" />
                <span v-else></span>

                <div class="flex items-center gap-3">
                    <Button label="Cancelar" severity="secondary" text :disabled="loading"
                        @click="emit('update:visible', false)" />

                    <Button v-if="currentStep < LAST_STEP" label="Continuar" icon="pi pi-arrow-right"
                        iconPos="right" :disabled="loading" @click="nextStep" />

                    <Button v-else label="Confirmar pedido" icon="pi pi-check" :disabled="loading" :loading="loading"
                        @click="handleSubmit" />
                </div>
            </div>
        </template>
    </Dialog>
</template>
