<script setup>
import { computed, ref } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';

/**
 * Shared body for the customer create and edit forms. The payload is built by
 * the page; this component only decides how the fields are grouped so the
 * merchant captures name plus contact first and everything else on demand.
 */
const props = defineProps({
    form: { type: Object, required: true },
    hasBilling: { type: Boolean, default: false },
    showInitialBalance: { type: Boolean, default: false },
    balanceDirection: { type: String, default: 'credit' },
});

const emit = defineEmits(['update:balanceDirection']);

const taxRegimeOptions = [
    { label: '601 — General de Ley Personas Morales', value: '601' },
    { label: '603 — Personas Morales con Fines no Lucrativos', value: '603' },
    { label: '605 — Sueldos y Salarios', value: '605' },
    { label: '606 — Arrendamiento', value: '606' },
    { label: '608 — Demás ingresos', value: '608' },
    { label: '612 — Personas Físicas con Actividades Empresariales', value: '612' },
    { label: '616 — Sin obligaciones fiscales', value: '616' },
    { label: '620 — Sociedades Cooperativas', value: '620' },
    { label: '621 — Incorporación Fiscal', value: '621' },
    { label: '622 — Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras', value: '622' },
    { label: '626 — Régimen Simplificado de Confianza', value: '626' },
];

const balanceDirectionOptions = [
    { label: 'Saldo a favor (positivo)', value: 'credit', icon: 'pi pi-arrow-up' },
    { label: 'Saldo deudor (negativo)', value: 'debit', icon: 'pi pi-arrow-down' },
];

const openPills = ref([]);

const contactPills = computed(() => (props.hasBilling ? [] : [{ key: 'tax', label: 'RFC' }]));

const addressPills = [{ key: 'references', label: 'Entre calles y referencias' }];

const billingPills = [{ key: 'fiscal-address', label: 'Domicilio fiscal' }];

// El domicilio fiscal se edita aparte solo cuando el comerciante lo despliega.
const sameAddress = defineModel('sameAddress', { type: Boolean, default: true });
</script>

<template>
    <FormSectionCard title="Datos del cliente" description="Con el nombre basta para cobrarle.">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="customer-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre del cliente *
                </label>
                <InputText id="customer-name" v-model="form.name" fluid autofocus placeholder="Ej: Juan Pérez" />
                <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                    {{ form.errors.name }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="customer-phone" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Teléfono
                </label>
                <InputText id="customer-phone" v-model="form.phone" fluid placeholder="Ej: 55 1234 5678" />
                <Message v-if="form.errors.phone" severity="error" variant="simple" size="small">
                    {{ form.errors.phone }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="customer-email" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Correo electrónico
                </label>
                <InputText id="customer-email" v-model="form.email" type="email" fluid
                    placeholder="cliente@correo.com" />
                <Message v-if="form.errors.email" severity="error" variant="simple" size="small">
                    {{ form.errors.email }}
                </Message>
            </div>
        </div>

        <DisclosurePills v-if="contactPills.length" v-model="openPills" :pills="contactPills" v-slot="{ isOpen }">
            <div v-if="isOpen('tax')" class="mt-4 flex flex-col gap-1.5">
                <label for="customer-tax-id" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    RFC
                </label>
                <InputText id="customer-tax-id" v-model="form.tax_id" fluid placeholder="XAXX010101000" />
                <Message v-if="form.errors.tax_id" severity="error" variant="simple" size="small">
                    {{ form.errors.tax_id }}
                </Message>
            </div>
        </DisclosurePills>
    </FormSectionCard>

    <FormSectionCard title="Domicilio" description="Solo lo necesario para entregar o visitar al cliente.">
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-6">
            <div class="col-span-2 flex min-w-0 flex-col gap-1.5 sm:col-span-4">
                <label for="customer-street" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Calle
                </label>
                <InputText id="customer-street" v-model="form.address.street" fluid />
            </div>

            <div class="col-span-1 flex min-w-0 flex-col gap-1.5">
                <label for="customer-exterior" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    No. exterior
                </label>
                <InputText id="customer-exterior" v-model="form.address.exterior_number" fluid />
            </div>

            <div class="col-span-1 flex min-w-0 flex-col gap-1.5">
                <label for="customer-interior" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    No. interior
                </label>
                <InputText id="customer-interior" v-model="form.address.interior_number" fluid />
            </div>

            <div class="col-span-1 flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="customer-neighborhood"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Colonia
                </label>
                <InputText id="customer-neighborhood" v-model="form.address.neighborhood" fluid />
            </div>

            <div class="col-span-1 flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="customer-city" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Ciudad o municipio
                </label>
                <InputText id="customer-city" v-model="form.address.city" fluid />
            </div>

            <div class="col-span-1 flex min-w-0 flex-col gap-1.5">
                <label for="customer-state" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Estado
                </label>
                <InputText id="customer-state" v-model="form.address.state" fluid />
            </div>

            <div class="col-span-1 flex min-w-0 flex-col gap-1.5">
                <label for="customer-zip" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    C.P.
                </label>
                <InputText id="customer-zip" v-model="form.address.zip_code" fluid />
            </div>
        </div>

        <DisclosurePills v-model="openPills" :pills="addressPills" v-slot="{ isOpen }">
            <div v-if="isOpen('references')" class="mt-4 flex flex-col gap-1.5">
                <label for="customer-cross-streets"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Entre calles y referencias
                </label>
                <Textarea id="customer-cross-streets" v-model="form.address.cross_streets" rows="2" fluid
                    placeholder="Entre calle A y calle B, fachada color..." />
                <Message v-if="form.errors['address.cross_streets']" severity="error" variant="simple" size="small">
                    {{ form.errors['address.cross_streets'] }}
                </Message>
            </div>
        </DisclosurePills>
    </FormSectionCard>

    <FormSectionCard v-if="hasBilling" title="Datos de facturación"
        description="Necesarios para emitir facturas a nombre del cliente.">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="customer-company" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Razón social
                </label>
                <InputText id="customer-company" :modelValue="form.company_name"
                    @update:modelValue="(value) => form.company_name = String(value ?? '').toUpperCase()" fluid
                    class="uppercase" placeholder="Ej: Abarrotes del Centro S.A. de C.V." />
                <Message v-if="form.errors.company_name" severity="error" variant="simple" size="small">
                    {{ form.errors.company_name }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="customer-billing-tax-id"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    RFC
                </label>
                <InputText id="customer-billing-tax-id" v-model="form.tax_id" fluid placeholder="XAXX010101000" />
                <Message v-if="form.errors.tax_id" severity="error" variant="simple" size="small">
                    {{ form.errors.tax_id }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="customer-tax-regime" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Régimen fiscal
                </label>
                <Select id="customer-tax-regime" v-model="form.tax_regime" :options="taxRegimeOptions"
                    optionLabel="label" optionValue="value" placeholder="Selecciona el régimen fiscal" filter showClear
                    fluid />
                <Message v-if="form.errors.tax_regime" severity="error" variant="simple" size="small">
                    {{ form.errors.tax_regime }}
                </Message>
            </div>
        </div>

        <div class="mt-4 flex items-center gap-3 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] p-3">
            <Checkbox v-model="sameAddress" :binary="true" inputId="customer-same-address" />
            <label for="customer-same-address"
                class="text-sm text-gray-700 dark:text-gray-300 cursor-pointer select-none m-0">
                El domicilio fiscal es el mismo que el domicilio principal
            </label>
        </div>

        <DisclosurePills v-model="openPills" :pills="billingPills" v-slot="{ isOpen }">
            <div v-if="isOpen('fiscal-address')" class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-6">
                <div class="col-span-2 flex min-w-0 flex-col gap-1.5 sm:col-span-4">
                    <label for="customer-fiscal-street"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Calle fiscal
                    </label>
                    <InputText id="customer-fiscal-street" v-model="form.fiscal_address.street" fluid />
                </div>

                <div class="col-span-1 flex min-w-0 flex-col gap-1.5">
                    <label for="customer-fiscal-exterior"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        No. exterior
                    </label>
                    <InputText id="customer-fiscal-exterior" v-model="form.fiscal_address.exterior_number" fluid />
                </div>

                <div class="col-span-1 flex min-w-0 flex-col gap-1.5">
                    <label for="customer-fiscal-neighborhood"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Colonia
                    </label>
                    <InputText id="customer-fiscal-neighborhood" v-model="form.fiscal_address.neighborhood" fluid />
                </div>

                <div class="col-span-1 flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                    <label for="customer-fiscal-city"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Ciudad o municipio
                    </label>
                    <InputText id="customer-fiscal-city" v-model="form.fiscal_address.city" fluid />
                </div>

                <div class="col-span-1 flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                    <label for="customer-fiscal-zip"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Estado y C.P.
                    </label>
                    <div class="flex gap-2">
                        <InputText id="customer-fiscal-state" v-model="form.fiscal_address.state" fluid />
                        <InputText id="customer-fiscal-zip" v-model="form.fiscal_address.zip_code" fluid
                            class="!w-28" />
                    </div>
                </div>

                <Message v-if="form.errors.fiscal_address" severity="error" variant="simple" size="small"
                    class="col-span-2 sm:col-span-6">
                    {{ form.errors.fiscal_address }}
                </Message>
            </div>
        </DisclosurePills>
    </FormSectionCard>

    <FormSectionCard title="Crédito y saldo" description="Define cuánto puede deber el cliente.">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="customer-credit-limit"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Límite de crédito
                </label>
                <InputNumber id="customer-credit-limit" v-model="form.credit_limit" mode="currency" currency="MXN"
                    locale="es-MX" fluid placeholder="$0.00" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">Monto máximo que el cliente puede deber.</p>
                <Message v-if="form.errors.credit_limit" severity="error" variant="simple" size="small">
                    {{ form.errors.credit_limit }}
                </Message>
            </div>

            <div v-if="showInitialBalance" class="flex min-w-0 flex-col gap-2">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Saldo inicial</label>

                <SelectButton :modelValue="balanceDirection" :options="balanceDirectionOptions" optionLabel="label"
                    optionValue="value" :allowEmpty="false" class="w-full"
                    @update:modelValue="emit('update:balanceDirection', $event)">
                    <template #option="slotProps">
                        <div class="flex items-center gap-2 text-xs sm:text-sm"
                            :class="slotProps.option.value === 'credit' ? 'text-accent-green-strong' : 'text-accent-orange-strong'">
                            <i :class="slotProps.option.icon" aria-hidden="true"></i>
                            <span>{{ slotProps.option.label }}</span>
                        </div>
                    </template>
                </SelectButton>

                <InputNumber id="customer-initial-balance" v-model="form.initial_balance" mode="currency"
                    currency="MXN" locale="es-MX" :min="0" fluid placeholder="$0.00" />
                <Message v-if="form.errors.initial_balance" severity="error" variant="simple" size="small">
                    {{ form.errors.initial_balance }}
                </Message>
            </div>
        </div>
    </FormSectionCard>
</template>
