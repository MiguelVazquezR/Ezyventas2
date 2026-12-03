<script setup>
import { computed, ref, watch } from 'vue';
import { useVirtualNumpad } from '@/Composables/useVirtualNumpad';
import { ADDRESS_MAX_LENGTH, formatAddress } from '@/Composables/orderAddress';
import { MEXICAN_STATES } from '@/constants/mexicanStates';

// The wizard owns the reactive state; this step only edits the fields it renders.
const props = defineProps({
    form: { type: Object, required: true },
    cartTotal: { type: Number, default: 0 },
    clientHasAddress: Boolean,
    canSaveCustomerAddress: Boolean,
});

const { isEnabled: numpadEnabled, open: openNumpad, close: closeNumpad } = useVirtualNumpad();

const numpadInputProps = computed(() => {
    if (!numpadEnabled.value) return {};

    return { readonly: true, inputmode: 'none' };
});

const isDelivery = computed(() => props.form.fulfillment === 'delivery');

// The cashier decides here whether the money is collected now or on delivery.
// "Pago inmediato" opens the payment modal as soon as the order is confirmed.
const paymentTypeOptions = [
    { label: 'Contra entrega', value: 'on_delivery' },
    { label: 'Pago inmediato', value: 'immediate' },
];

const isImmediatePayment = computed(() => props.form.payment_type === 'immediate');

const addressPreview = computed(() => formatAddress(props.form.address));

const shippingCost = computed(() => (isDelivery.value ? Math.max(Number(props.form.shipping_cost) || 0, 0) : 0));

const grandTotal = computed(() => (Number(props.cartTotal) || 0) + shippingCost.value);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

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

const openShippingCostNumpad = (event) => openNumpad({
    get: () => props.form.shipping_cost,
    set: (value) => { props.form.shipping_cost = value; },
    mode: 'currency',
    label: 'Cargo por envío',
    element: event.target,
});
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                {{ isDelivery ? 'Fecha y hora de entrega *' : 'Fecha y hora de recolección *' }}
            </label>
            <DatePicker v-model="form.delivery_date" showTime hourFormat="12" dateFormat="dd/mm/yy"
                placeholder="Selecciona fecha y hora" class="w-full"
                :pt="{
                    input: { root: { class: 'w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3' } },
                    panel: { class: 'dark:!bg-[#232323] !border-gray-100 dark:!border-[#3a3a3a] !rounded-2xl shadow-xl' }
                }" />
        </div>

        <div v-if="isDelivery" class="flex flex-col gap-4">
            <div
                class="rounded-3xl border border-gray-100 dark:border-[#3a3a3a] overflow-hidden [--p-accordion-panel-border-width:0px] [--p-accordion-header-border-width:0px] [--p-accordion-header-first-border-width:0px] [--p-accordion-header-background:transparent] [--p-accordion-header-hover-background:transparent] [--p-accordion-header-active-background:transparent] [--p-accordion-header-active-hover-background:transparent] [--p-accordion-header-padding:1rem] [--p-accordion-content-border-width:0px] [--p-accordion-content-background:transparent] [--p-accordion-content-padding:0_1rem_1rem_1rem]">
                <Accordion v-model:value="expandedPanels" :pt="{ root: { class: '!border-none !bg-transparent' } }">
                    <AccordionPanel value="address" :pt="{ root: { class: '!border-none !bg-transparent' } }">
                        <AccordionHeader :pt="{ toggleicon: { class: '!text-gray-400 !size-4' } }">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] flex items-center justify-center text-gray-500">
                                    <i class="pi pi-map-marker !text-sm"></i>
                                </div>
                                <div class="flex flex-col text-left">
                                    <span class="text-sm font-medium text-gray-900 dark:text-white m-0">Dirección</span>
                                    <span class="text-2xs uppercase tracking-widest text-gray-500 m-0">
                                        {{ addressPreview ? 'Dirección de entrega' : 'Sin dirección registrada' }}
                                    </span>
                                </div>
                            </div>
                        </AccordionHeader>

                        <AccordionContent :pt="{ root: { class: '!bg-transparent' } }">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="flex flex-col gap-2 md:col-span-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Calle *</label>
                                    <InputText v-model="form.address.street" placeholder="Ej. Av. Hidalgo"
                                        class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
                                </div>
                                <div class="flex flex-col gap-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">No. exterior</label>
                                    <InputText v-model="form.address.exterior_number" placeholder="Ej. 120"
                                        class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
                                </div>
                                <div class="flex flex-col gap-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">No. interior</label>
                                    <InputText v-model="form.address.interior_number" placeholder="Ej. 3"
                                        class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
                                </div>
                                <div class="flex flex-col gap-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Colonia *</label>
                                    <InputText v-model="form.address.neighborhood" placeholder="Ej. Centro"
                                        class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
                                </div>
                                <div class="flex flex-col gap-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ciudad *</label>
                                    <InputText v-model="form.address.city" placeholder="Ej. León"
                                        class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
                                </div>
                                <div class="flex flex-col gap-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Estado</label>
                                    <Select v-model="form.address.state" :options="stateOptions" filter
                                        placeholder="Selecciona un estado" filterPlaceholder="Buscar estado" class="w-full"
                                        :pt="{
                                            root: { class: 'w-full min-w-0 !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors' },
                                            label: { class: '!py-3 !text-sm !text-gray-900 dark:!text-white' },
                                            dropdown: { class: '!bg-transparent !text-gray-500 dark:!text-gray-400' },
                                            overlay: { class: 'dark:!bg-[#232323] !rounded-2xl !border-gray-100 dark:!border-[#3a3a3a]' },
                                            pcFilter: { root: { class: '!rounded-xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a]' } }
                                        }" />
                                </div>
                                <div class="flex flex-col gap-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">C.P.</label>
                                    <InputText v-model="form.address.zip_code" placeholder="Ej. 37000" maxlength="10"
                                        class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
                                </div>
                                <div class="flex flex-col gap-2 md:col-span-2">
                                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Referencias</label>
                                    <InputText v-model="form.address.notes" placeholder="Ej. Portón negro, timbre 2"
                                        class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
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
                                    :pt="{ root: { class: '!w-10 !h-5' }, input: { class: '!rounded-full' } }" />
                            </div>
                        </AccordionContent>
                    </AccordionPanel>
                </Accordion>
            </div>

            <div class="flex flex-col gap-2 max-w-xs">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Cargo por envío</label>
                <InputNumber v-model="form.shipping_cost" mode="currency" currency="MXN" locale="es-MX"
                    :min="0" placeholder="$0.00" class="w-full"
                    :pt="{ input: { root: { class: 'w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3', ...numpadInputProps } } }"
                    @focus="openShippingCostNumpad" @blur="closeNumpad" />
            </div>
        </div>

        <div v-else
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

        <div class="flex flex-col gap-2">
            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Notas internas</label>
            <Textarea v-model="form.notes" rows="2" autoResize placeholder="Ej. Empacar en caja de regalo..."
                class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors resize-none" />
        </div>

        <div class="flex flex-col gap-3">
            <div class="flex flex-col gap-1">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Forma de pago *</label>
                <span class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">
                    {{ isImmediatePayment
                        ? 'El cobro se registra al confirmar el pedido y queda pendiente de entrega.'
                        : 'El cobro se registra cuando el cliente recibe o recoge el pedido.' }}
                </span>
            </div>

            <SelectButton v-model="form.payment_type" :options="paymentTypeOptions" optionLabel="label"
                optionValue="value" :allowEmpty="false" class="w-full"
                :pt="{
                    root: { class: '!w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border !border-gray-100 dark:!border-[#3a3a3a] !p-1' },
                    pcToggleButton: {
                        root: { class: '!rounded-xl !border-none !bg-transparent !py-3 !text-sm !font-medium' }
                    }
                }" />

            <div v-if="isImmediatePayment"
                class="flex items-start gap-3 p-4 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]">
                <div class="w-8 h-8 rounded-full bg-white dark:bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] flex items-center justify-center text-gray-500 flex-shrink-0">
                    <i class="pi pi-wallet !text-sm"></i>
                </div>
                <div class="flex flex-col gap-1">
                    <span class="text-sm font-medium text-gray-900 dark:text-white m-0">
                        Se cobrarán {{ formatCurrency(grandTotal) }}
                    </span>
                    <span class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">
                        Al confirmar se abre el cobro; el pedido se guarda pagado y sigue en la lista de pendientes de entrega.
                    </span>
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-3 p-5 rounded-3xl border border-gray-100 dark:border-[#3a3a3a]">
            <div class="flex items-center justify-between gap-4">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Productos</span>
                <span class="text-sm text-gray-700 dark:text-gray-300">{{ formatCurrency(cartTotal) }}</span>
            </div>
            <div v-if="isDelivery" class="flex items-center justify-between gap-4">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Envío</span>
                <span class="text-sm text-gray-700 dark:text-gray-300">{{ formatCurrency(shippingCost) }}</span>
            </div>
            <div class="flex items-end justify-between gap-4 pt-3 border-t border-gray-100 dark:border-[#3a3a3a]">
                <div class="flex flex-col">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Total del pedido</span>
                    <span class="text-2xs text-gray-400">Se actualiza al cambiar el envío</span>
                </div>
                <span class="text-3xl font-light tracking-tight text-gray-900 dark:text-white leading-none">
                    {{ formatCurrency(grandTotal) }}
                </span>
            </div>
        </div>
    </div>
</template>

