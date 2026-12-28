<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';

const props = defineProps({
    modelValue: { type: Object, default: null },
    placeholder: { type: String, default: 'Buscar cliente por nombre o teléfono...' },
    // El alta rápida solo se ofrece en los flujos que ya la tenían.
    showCreate: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'create']);

const suggestions = ref([]);
const isSearching = ref(false);
// Con la caja vacía el endpoint devuelve a los clientes con más ventas: la
// cabecera de la lista explica por qué están arriba.
const isListingTopCustomers = ref(false);

// AutoComplete escribe el texto libre en el modelo mientras el cajero teclea:
// solo se propaga al padre un cliente real seleccionado (o el vaciado del campo).
const selectedCustomer = computed({
    get: () => props.modelValue,
    set: (value) => {
        if (value && typeof value === 'object') {
            emit('update:modelValue', value);

            return;
        }

        if (!value) emit('update:modelValue', null);
    },
});

const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value ?? 0);
};

const salesLabel = (count) => `${count} ${Number(count) === 1 ? 'venta' : 'ventas'}`;

// El saldo es negativo cuando el cliente debe dinero y positivo cuando tiene
// saldo a favor: la etiqueta y el color cambian con el signo.
const customerBalance = (customer) => {
    const balance = Number(customer?.balance ?? 0);

    if (balance < 0) {
        return { label: 'Deuda', amount: Math.abs(balance), tone: 'text-red-500' };
    }

    if (balance > 0) {
        return { label: 'Saldo a favor', amount: balance, tone: 'text-green-500' };
    }

    return { label: 'Saldo', amount: 0, tone: 'text-gray-500 dark:text-gray-400' };
};

const search = async (event) => {
    const query = String(event?.query ?? '').trim();

    isListingTopCustomers.value = query === '';
    isSearching.value = true;

    try {
        const response = await axios.get(route('pos.customers.search'), { params: { query } });
        suggestions.value = response.data;
    } catch (error) {
        console.error('Error buscando clientes:', error);
        suggestions.value = [];
    } finally {
        isSearching.value = false;
    }
};
</script>

<template>
    <div class="flex w-full items-start gap-2">
        <IconField iconPosition="left" class="w-full">
            <InputIcon v-if="!isSearching" class="pi pi-user-plus"></InputIcon>
            <InputIcon v-else class="pi pi-spin pi-spinner font-bold"></InputIcon>

            <AutoComplete v-model="selectedCustomer" :suggestions="suggestions" @complete="search"
                optionLabel="name" forceSelection :placeholder="placeholder" class="w-full" :delay="400"
                :emptyMessage="isSearching ? 'Cargando clientes…' : 'No se encontraron clientes'"
                showEmptyMessage completeOnFocus fluid
                :pt="{ input: { root: { class: 'transition-colors !py-2 !pl-10 !text-sm' } } }">
                <template #header>
                    <p v-if="isListingTopCustomers && suggestions.length > 0"
                        class="m-0 px-3 pt-2 pb-1 text-2xs font-bold uppercase tracking-widest text-gray-500">
                        Clientes con más ventas
                    </p>
                </template>

                <template #option="slotProps">
                    <div class="flex w-full items-center justify-between gap-4">
                        <div class="flex min-w-0 flex-col">
                            <span class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                {{ slotProps.option.name }}
                            </span>
                            <span class="truncate text-xs text-gray-500 dark:text-gray-400">
                                {{ slotProps.option.phone }}
                                <template v-if="Number(slotProps.option.sales_count) > 0">
                                    · {{ salesLabel(slotProps.option.sales_count) }}
                                </template>
                            </span>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-0.5">
                            <span class="whitespace-nowrap text-2xs font-bold uppercase tracking-widest text-gray-500">
                                {{ customerBalance(slotProps.option).label }}
                            </span>
                            <span class="whitespace-nowrap font-mono text-xs font-semibold"
                                :class="customerBalance(slotProps.option).tone">
                                {{ formatCurrency(customerBalance(slotProps.option).amount) }}
                            </span>
                        </div>
                    </div>
                </template>
            </AutoComplete>
        </IconField>
        <Button v-if="showCreate" type="button" rounded icon="pi pi-plus" severity="contrast" size="small"
            v-tooltip.bottom="'Nuevo cliente'" aria-label="Nuevo cliente" @click="emit('create')" />
    </div>
</template>
