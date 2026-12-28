<script setup>
import { computed, ref, watch } from 'vue';
import { ADDRESS_MAX_LENGTH, formatAddress } from '@/Composables/orderAddress';
import { MEXICAN_STATES } from '@/constants/mexicanStates';
import OrderSummaryCard from './OrderSummaryCard.vue';

// The wizard owns the reactive state; this step only edits the fields it renders.
const props = defineProps({
    form: { type: Object, required: true },
    cartTotal: { type: Number, default: 0 },
    clientHasAddress: Boolean,
    canSaveCustomerAddress: Boolean,
});

const isDelivery = computed(() => props.form.fulfillment === 'delivery');

// The cashier decides here whether the money is collected now or on delivery.
// "Pago inmediato" opens the payment modal as soon as the order is confirmed.
// Each option carries the icon and tone the breakdown repeats at the bottom.
const paymentTypeOptions = [
    { label: 'Pago contra entrega', value: 'on_delivery', icon: 'pi pi-clock', tone: 'text-accent-blue-strong' },
    { label: 'Pago inmediato', value: 'immediate', icon: 'pi pi-wallet', tone: 'text-accent-green-strong' },
];

const selectedPaymentType = computed(
    () => paymentTypeOptions.find((option) => option.value === props.form.payment_type) ?? null,
);

const addressPreview = computed(() => formatAddress(props.form.address));

const shippingCost = computed(() => (isDelivery.value ? Math.max(Number(props.form.shipping_cost) || 0, 0) : 0));

const grandTotal = computed(() => (Number(props.cartTotal) || 0) + shippingCost.value);

const setShippingCost = (value) => { props.form.shipping_cost = value; };

// A customer that already has an address arrives with the form filled, so the
// panel stays collapsed; a customer without one needs it open to be typed.
const expandedPanels = ref(props.clientHasAddress ? [] : ['address']);

watch(() => props.clientHasAddress, (hasAddress) => {
    expandedPanels.value = hasAddress ? [] : ['address'];
});

// Stored addresses may hold a value that is not in the list (an abbreviation or
// an old typo): it stays selectable instead of being silently dropped.
const stateOptions = computed(() => {
    const current = (props.form.address.state || '').trim();

    if (!current || MEXICAN_STATES.includes(current)) return MEXICAN_STATES;

    return [current, ...MEXICAN_STATES];
});
</script>

<template>
    <div class="flex flex-col gap-6">
        <!-- 1. Dirección: define si el pedido lleva envío, así que abre el paso. -->
        <div v-if="isDelivery"
            class="rounded-3xl border border-gray-100 dark:border-[#3a3a3a] overflow-hidden [--p-accordion-panel-border-width:0px] [--p-accordion-header-border-width:0px] [--p-accordion-header-first-border-width:0px] [--p-accordion-header-background:transparent] [--p-accordion-header-hover-background:transparent] [--p-accordion-header-active-background:transparent] [--p-accordion-header-active-hover-background:transparent] [--p-accordion-header-padding:1rem] [--p-accordion-content-border-width:0px] [--p-accordion-content-background:transparent] [--p-accordion-content-padding:0_1rem_1rem_1rem]">
            <Accordion v-model:value="expandedPanels">
                <AccordionPanel value="address">
                    <AccordionHeader :pt="{ toggleicon: { class: '!size-4' } }">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-full flex items-center justify-center border"
                                :class="addressPreview
                                    ? 'bg-gray-50 dark:bg-[#1a1a1a] border-gray-100 dark:border-[#3a3a3a] text-gray-500'
                                    : 'bg-red-50 dark:bg-red-900/20 border-red-100 dark:border-red-900/40 text-red-500 dark:text-red-400'">
                                <i class="!text-sm"
                                    :class="addressPreview ? 'pi pi-map-marker' : 'pi pi-exclamation-triangle'"></i>
                            </div>
                            <div class="flex flex-col text-left">
                                <span class="text-sm font-medium text-gray-900 dark:text-white m-0">Dirección</span>
                                <span v-if="addressPreview"
                                    class="text-xs text-gray-600 dark:text-gray-400 m-0 leading-relaxed break-words">
                                    {{ addressPreview }}
                                </span>
                                <span v-else
                                    class="flex items-center gap-1.5 text-2xs uppercase tracking-widest font-bold text-red-500 dark:text-red-400 m-0">
                                    <i class="pi pi-exclamation-triangle !text-xs"></i>
                                    Sin dirección registrada
                                </span>
                            </div>
                        </div>
                    </AccordionHeader>

                    <AccordionContent>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="flex flex-col gap-2 md:col-span-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Calle *</label>
                                <InputText v-model="form.address.street" placeholder="Ej. Av. Hidalgo"
                                    class="w-full transition-colors !py-3" />
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">No. exterior</label>
                                <InputText v-model="form.address.exterior_number" placeholder="Ej. 120"
                                    class="w-full transition-colors !py-3" />
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">No. interior</label>
                                <InputText v-model="form.address.interior_number" placeholder="Ej. 3"
                                    class="w-full transition-colors !py-3" />
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Colonia *</label>
                                <InputText v-model="form.address.neighborhood" placeholder="Ej. Centro"
                                    class="w-full transition-colors !py-3" />
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ciudad *</label>
                                <InputText v-model="form.address.city" placeholder="Ej. León"
                                    class="w-full transition-colors !py-3" />
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Estado</label>
                                <Select v-model="form.address.state" :options="stateOptions" filter
                                    placeholder="Selecciona un estado" filterPlaceholder="Buscar estado" class="w-full"
                                    :pt="{
                                        root: { class: 'w-full min-w-0 transition-colors' },
                                        label: { class: '!py-3 !text-sm' }
                                    }" />
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">C.P.</label>
                                <InputText v-model="form.address.zip_code" placeholder="Ej. 37000" maxlength="10"
                                    class="w-full transition-colors !py-3" />
                            </div>
                            <div class="flex flex-col gap-2 md:col-span-2">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Referencias</label>
                                <InputText v-model="form.address.notes" placeholder="Ej. Portón negro, timbre 2"
                                    class="w-full transition-colors !py-3" />
                            </div>
                        </div>

                        <div class="flex flex-col gap-1 p-4 mt-4 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]">
                            <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Dirección que se guardará</span>
                            <p class="text-sm text-gray-700 dark:text-gray-300 m-0 break-words">
                                {{ addressPreview || 'Completa la calle, la colonia y la ciudad.' }}
                            </p>
                            <span class="text-2xs m-0 mt-1" :class="addressPreview.length > ADDRESS_MAX_LENGTH
                                ? 'text-red-500 dark:text-red-400'
                                : 'text-gray-400'">
                                {{ addressPreview.length }} / {{ ADDRESS_MAX_LENGTH }} caracteres
                            </span>
                        </div>

                        <div v-if="canSaveCustomerAddress"
                            class="flex items-start justify-between gap-4 p-4 mt-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a]">
                            <div class="flex flex-col gap-1">
                                <label for="save-customer-address" class="text-sm font-medium text-gray-900 dark:text-white m-0 cursor-pointer">
                                    Guardar dirección al cliente
                                </label>
                                <span class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">
                                    Se actualizará la dirección del cliente para sus próximos pedidos.
                                </span>
                            </div>
                            <ToggleSwitch v-model="form.save_customer_address" input-id="save-customer-address"
                                class="flex-shrink-0"
                                :pt="{ root: { class: '!w-10 !h-5' } }" />
                        </div>
                    </AccordionContent>
                </AccordionPanel>
            </Accordion>
        </div>

        <!-- 2. Cuándo y cómo se cobra: dos columnas para leerse como una sola decisión. -->
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    {{ isDelivery ? 'Fecha y hora de entrega *' : 'Fecha y hora de recolección *' }}
                </label>
                <DatePicker v-model="form.delivery_date" showTime hourFormat="12" dateFormat="dd/mm/yy"
                    placeholder="Selecciona fecha y hora" class="w-full"
                    :pt="{
                        pcInputText: { root: { class: 'w-full transition-colors !py-3' } }
                    }" />
            </div>

            <div class="flex flex-col gap-2">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Forma de pago *</label>
                <Select v-model="form.payment_type" :options="paymentTypeOptions" optionLabel="label"
                    optionValue="value" class="w-full"
                    :pt="{
                        root: { class: 'w-full min-w-0 transition-colors' },
                        label: { class: '!py-3 !text-sm' }
                    }">
                    <template #value>
                        <span v-if="selectedPaymentType" class="flex items-center gap-2 min-w-0">
                            <i :class="[selectedPaymentType.icon, selectedPaymentType.tone, '!text-sm']"
                                aria-hidden="true"></i>
                            <span class="truncate">{{ selectedPaymentType.label }}</span>
                        </span>
                        <span v-else class="text-gray-400">Selecciona una forma de pago</span>
                    </template>

                    <template #option="{ option }">
                        <span class="flex items-center gap-2">
                            <i :class="[option.icon, option.tone, '!text-sm']" aria-hidden="true"></i>
                            <span class="text-sm">{{ option.label }}</span>
                        </span>
                    </template>
                </Select>
            </div>
        </div>

        <!-- Recolección: sin dirección el paso se explica solo con este aviso. -->
        <div v-if="!isDelivery"
            class="flex items-start gap-4 p-4 rounded-2xl border border-blue-100 dark:border-blue-900/30 bg-blue-50 dark:bg-blue-900/10">
            <div class="w-9 h-9 rounded-full bg-blue-100 dark:bg-blue-900/40 text-blue-600 dark:text-blue-400 flex items-center justify-center flex-shrink-0">
                <i class="pi pi-shop !text-base"></i>
            </div>
            <div>
                <p class="text-sm font-medium text-blue-900 dark:text-blue-300 m-0">Recolección en sucursal</p>
                <p class="text-xs text-blue-800 dark:text-blue-200/70 m-0 mt-1 leading-relaxed">
                    El pedido no lleva costo de envío. El inventario se reserva desde ahora y el cliente lo recoge en la fecha indicada.
                </p>
            </div>
        </div>

        <!-- 3. Notas internas: lo último que se escribe antes de revisar el desglose. -->
        <div class="flex flex-col gap-2">
            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Notas internas</label>
            <Textarea v-model="form.notes" rows="2" autoResize placeholder="Ej. Empacar en caja de regalo..."
                class="w-full transition-colors resize-none" />
        </div>

        <!-- 4. Desglose: cierra el paso con el resumen y el único importe editable. -->
        <OrderSummaryCard :cart-total="cartTotal" :shipping-cost="shippingCost" :grand-total="grandTotal"
            :is-delivery="isDelivery" :payment-type="form.payment_type" @update:shipping-cost="setShippingCost" />
    </div>
</template>

