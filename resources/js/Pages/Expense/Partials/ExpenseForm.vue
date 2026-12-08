<script setup>
import { ref } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';

/**
 * Shared body for the expense create and edit forms: first what was spent,
 * then where the money came from. The page keeps the submit logic.
 */
const props = defineProps({
    form: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    bankAccounts: { type: Array, default: () => [] },
    canManageCategories: { type: Boolean, default: false },
    selectedOrigin: { type: String, default: 'register' },
});

const emit = defineEmits(['update:selectedOrigin', 'open-categories']);

const statusOptions = [
    { label: 'Pagado', value: 'pagado' },
    { label: 'Pendiente', value: 'pendiente' },
];

const paymentMethodOptions = [
    { label: 'Efectivo', value: 'efectivo', icon: 'pi pi-money-bill' },
    { label: 'Tarjeta', value: 'tarjeta', icon: 'pi pi-credit-card' },
    { label: 'Transferencia', value: 'transferencia', icon: 'pi pi-arrows-h' },
];

const cashOriginOptions = [
    { label: 'De la caja activa del día', value: 'register', icon: 'pi pi-inbox' },
    { label: 'De mi propio dinero / Efectivo externo', value: 'external', icon: 'pi pi-wallet' },
];

const bankOriginOptions = [
    { label: 'Cuenta o tarjeta del negocio', value: 'business', icon: 'pi pi-building' },
    { label: 'Mi propia cuenta o tarjeta externa', value: 'external', icon: 'pi pi-credit-card' },
];

const openPills = ref([]);

const pills = [{ key: 'description', label: 'Descripción' }];

const originOptions = () => (props.form.payment_method === 'efectivo' ? cashOriginOptions : bankOriginOptions);
</script>

<template>
    <FormSectionCard title="Datos del gasto" description="¿Qué pagaste y cuánto?">
        <template #action>
            <Button v-if="canManageCategories" type="button" label="Categorías" icon="pi pi-cog" text size="small"
                severity="secondary" @click="emit('open-categories')" />
        </template>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="expense-amount" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Monto *
                </label>
                <InputNumber id="expense-amount" v-model="form.amount" mode="currency" currency="MXN" locale="es-MX"
                    fluid placeholder="$0.00" class="[&_input]:!text-2xl [&_input]:!font-light" />
                <Message v-if="form.errors.amount" severity="error" variant="simple" size="small">
                    {{ form.errors.amount }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="expense-folio" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Concepto
                </label>
                <InputText id="expense-folio" v-model="form.folio" fluid autofocus
                    placeholder="Ej: Pago de renta, insumos de limpieza" />
                <Message v-if="form.errors.folio" severity="error" variant="simple" size="small">
                    {{ form.errors.folio }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="expense-date" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Fecha del gasto *
                </label>
                <DatePicker id="expense-date" v-model="form.expense_date" dateFormat="dd/mm/yy" fluid />
                <Message v-if="form.errors.expense_date" severity="error" variant="simple" size="small">
                    {{ form.errors.expense_date }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="expense-category" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Categoría *
                </label>
                <Select id="expense-category" v-model="form.expense_category_id" :options="categories"
                    optionLabel="name" optionValue="id" placeholder="Selecciona una categoría" filter fluid />
                <Message v-if="form.errors.expense_category_id" severity="error" variant="simple" size="small">
                    {{ form.errors.expense_category_id }}
                </Message>
            </div>
        </div>

        <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
            <div v-if="isOpen('description')" class="mt-4 flex flex-col gap-1.5">
                <label for="expense-description"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Descripción
                </label>
                <Textarea id="expense-description" v-model="form.description" rows="3" fluid
                    placeholder="Describe el motivo de este gasto" />
                <Message v-if="form.errors.description" severity="error" variant="simple" size="small">
                    {{ form.errors.description }}
                </Message>
            </div>
        </DisclosurePills>
    </FormSectionCard>

    <FormSectionCard title="Origen del dinero"
        description="Separa el dinero del negocio del dinero personal.">
        <div class="flex flex-col gap-4">
            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="expense-payment-method"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Método de pago *
                </label>
                <SelectButton id="expense-payment-method" v-model="form.payment_method" :options="paymentMethodOptions"
                    optionLabel="label" optionValue="value" :allowEmpty="false" class="w-full">
                    <template #option="slotProps">
                        <i :class="slotProps.option.icon" class="!text-sm mr-2" aria-hidden="true"></i>
                        <span>{{ slotProps.option.label }}</span>
                    </template>
                </SelectButton>
                <Message v-if="form.errors.payment_method" severity="error" variant="simple" size="small">
                    {{ form.errors.payment_method }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Origen del dinero *</label>
                <SelectButton :modelValue="selectedOrigin" :options="originOptions()" optionLabel="label"
                    optionValue="value" :allowEmpty="false" class="w-full"
                    @update:modelValue="emit('update:selectedOrigin', $event)">
                    <template #option="slotProps">
                        <i :class="slotProps.option.icon" class="!text-sm mr-2" aria-hidden="true"></i>
                        <span>{{ slotProps.option.label }}</span>
                    </template>
                </SelectButton>

                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Lo que sale de la caja o de una cuenta del negocio mueve las métricas del negocio; lo externo queda
                    como gasto personal.
                </p>

                <Message v-if="form.errors.take_from_cash_register" severity="error" variant="simple" size="small">
                    {{ form.errors.take_from_cash_register }}
                </Message>
                <Message v-if="form.errors.cash_register_session_id" severity="error" variant="simple" size="small">
                    {{ form.errors.cash_register_session_id }}
                </Message>
            </div>

            <div v-if="form.payment_method !== 'efectivo' && selectedOrigin === 'business'"
                class="flex min-w-0 flex-col gap-1.5">
                <label for="expense-bank-account"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Cuenta de origen *
                </label>
                <Select id="expense-bank-account" v-model="form.bank_account_id" :options="bankAccounts"
                    optionLabel="account_name" optionValue="id" placeholder="Selecciona una cuenta" filter fluid>
                    <template #option="slotProps">
                        <div class="flex flex-col">
                            <span>{{ slotProps.option.account_name }} ({{ slotProps.option.bank_name }})</span>
                            <span class="text-xs text-gray-500">{{ slotProps.option.account_number }}</span>
                        </div>
                    </template>
                </Select>
                <Message v-if="form.errors.bank_account_id" severity="error" variant="simple" size="small">
                    {{ form.errors.bank_account_id }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="expense-status" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Estatus
                </label>
                <Select id="expense-status" v-model="form.status" :options="statusOptions" optionLabel="label"
                    optionValue="value" disabled fluid />
                <Message v-if="form.errors.status" severity="error" variant="simple" size="small">
                    {{ form.errors.status }}
                </Message>
            </div>
        </div>
    </FormSectionCard>
</template>
