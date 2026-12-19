<script setup>
import { computed, ref, watch } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

/**
 * Customer and equipment block of the service order form. It keeps the
 * "is this a new customer?" detection local so both create and edit share it.
 */
const props = defineProps({
    form: { type: Object, required: true },
    customers: { type: Array, required: true },
});

const filteredCustomers = ref();

const searchCustomer = (event) => {
    setTimeout(() => {
        if (!event.query.trim().length) {
            filteredCustomers.value = [...props.customers];
        } else {
            filteredCustomers.value = props.customers.filter((customer) =>
                customer.name.toLowerCase().startsWith(event.query.toLowerCase())
            );
        }
    }, 250);
};

const onCustomerSelect = (event) => {
    const customer = event.value;

    props.form.customer_id = customer.id;
    props.form.customer_name = customer.name;
    props.form.customer_phone = customer.phone;
    props.form.customer_email = customer.email;

    if (customer.address) {
        props.form.customer_address = customer.address;
    }
};

const isNewCustomer = computed(() => props.form.customer_name && !props.form.customer_id);

watch(() => props.form.customer_name, (newValue) => {
    if (!props.form.customer_id) return;

    const selectedCustomer = props.customers.find(customer => customer.id === props.form.customer_id);

    if (!selectedCustomer || selectedCustomer.name !== newValue) {
        props.form.customer_id = '';
        props.form.create_customer = true;
        props.form.credit_limit = null;
    }
});

watch(() => props.form.create_customer, (newValue) => {
    if (!newValue) {
        props.form.credit_limit = null;
    }
});
</script>

<template>
    <FormSectionCard title="Cliente y equipo"
        description="Quién deja el equipo y con qué datos lo vamos a contactar.">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="customer_name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre del cliente *
                </label>
                <AutoComplete v-model="form.customer_name" :suggestions="filteredCustomers" @complete="searchCustomer"
                    field="name" @option-select="onCustomerSelect" inputId="customer_name" fluid>
                    <template #option="slotProps">
                        <div class="flex min-w-0 items-center justify-between gap-3">
                            <span class="truncate text-sm text-gray-900 dark:text-white">{{ slotProps.option.name }}</span>
                            <span class="shrink-0 text-2xs text-gray-500">{{ slotProps.option.phone }}</span>
                        </div>
                    </template>
                </AutoComplete>
                <Message v-if="form.errors.customer_name" severity="error" variant="simple" size="small">
                    {{ form.errors.customer_name }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="customer_phone" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Teléfono
                </label>
                <InputText id="customer_phone" v-model="form.customer_phone" fluid placeholder="Ej: 477 123 4567" />
                <Message v-if="form.errors.customer_phone" severity="error" variant="simple" size="small">
                    {{ form.errors.customer_phone }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="customer_email" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Correo electrónico
                </label>
                <InputText id="customer_email" v-model="form.customer_email" fluid placeholder="cliente@correo.com" />
                <Message v-if="form.errors.customer_email" severity="error" variant="simple" size="small">
                    {{ form.errors.customer_email }}
                </Message>
            </div>
            <div v-if="isNewCustomer"
                class="flex flex-col gap-3 rounded-2xl bg-accent-blue-soft p-3 sm:col-span-2 dark:bg-[#1a1a1a]">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="m-0 text-sm font-semibold text-accent-blue-strong dark:text-white">
                            Este cliente no está en tus registros
                        </p>
                        <p class="m-0 mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                            Actívalo para guardarlo junto con la orden y no capturarlo otra vez.
                        </p>
                    </div>
                    <ToggleSwitch v-model="form.create_customer" inputId="create_customer" class="shrink-0" />
                </div>

                <div v-if="form.create_customer" class="flex min-w-0 flex-col gap-1.5 sm:max-w-xs">
                    <label for="credit_limit" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Límite de crédito
                    </label>
                    <InputNumber id="credit_limit" v-model="form.credit_limit" mode="currency" currency="MXN"
                        locale="es-MX" placeholder="$0.00" fluid />
                    <Message v-if="form.errors.credit_limit" severity="error" variant="simple" size="small">
                        {{ form.errors.credit_limit }}
                    </Message>
                </div>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="promised_at" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Fecha promesa de entrega
                </label>
                <DatePicker id="promised_at" v-model="form.promised_at" dateFormat="dd/mm/yy" showIcon fluid />
                <Message v-if="form.errors.promised_at" severity="error" variant="simple" size="small">
                    {{ form.errors.promised_at }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="item_description" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Descripción del equipo *
                </label>
                <InputText id="item_description" v-model="form.item_description" fluid
                    placeholder="Ej: iPhone 13 Pro, 256 GB, azul sierra" />
                <Message v-if="form.errors.item_description" severity="error" variant="simple" size="small">
                    {{ form.errors.item_description }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="reported_problems" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Falla reportada por el cliente *
                </label>
                <Textarea id="reported_problems" v-model="form.reported_problems" rows="3" autoResize fluid
                    placeholder="Ej: No enciende después de una caída" />
                <Message v-if="form.errors.reported_problems" severity="error" variant="simple" size="small">
                    {{ form.errors.reported_problems }}
                </Message>
            </div>
        </div>
    </FormSectionCard>
</template>
