<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import CreateCustomerModal from '@/Components/CreateCustomerModal.vue';

const props = defineProps({
    client: { type: Object, default: null },
    contactName: { type: String, default: '' },
    contactPhone: { type: String, default: '' },
});

const emit = defineEmits(['update:contactName', 'update:contactPhone', 'select-customer', 'customer-created']);

const selectedCustomer = ref(props.client);
const customerSuggestions = ref([]);
const isSearching = ref(false);
const isCreateCustomerModalVisible = ref(false);

watch(() => props.client, (client) => {
    selectedCustomer.value = client;
});

const searchCustomers = async (event) => {
    isSearching.value = true;
    try {
        const response = await axios.get(route('pos.customers.search'), { params: { query: event.query } });
        customerSuggestions.value = response.data;
    } catch (error) {
        console.error('Error searching customers:', error);
        customerSuggestions.value = [];
    } finally {
        isSearching.value = false;
    }
};

const selectCustomer = (event) => emit('select-customer', event.value);

const clearCustomer = () => {
    selectedCustomer.value = null;
    emit('select-customer', null);
};

const handleCustomerCreated = (customer) => emit('customer-created', customer);
</script>

<template>
    <div class="flex flex-col gap-5">
        <div class="flex flex-col gap-2">
            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Cliente</label>
            <div class="flex items-center gap-2">
                <IconField class="flex-1">
                    <InputIcon>
                        <i v-if="isSearching" class="pi pi-spin pi-spinner"></i>
                        <i v-else class="pi pi-search"></i>
                    </InputIcon>
                    <AutoComplete v-model="selectedCustomer" :suggestions="customerSuggestions" optionLabel="name"
                        forceSelection fluid :delay="400" emptyMessage="No se encontraron clientes"
                        placeholder="Buscar por nombre o teléfono" class="w-full"
                        @complete="searchCustomers" @option-select="selectCustomer"
                        :pt="{
                            input: { root: { class: '!rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3' } },
                            panel: { class: 'dark:!bg-[#232323] !border-gray-100 dark:!border-[#3a3a3a] !rounded-2xl' }
                        }">
                        <template #option="slotProps">
                            <div class="flex flex-col py-1">
                                <span class="font-medium text-sm text-gray-900 dark:text-gray-100 m-0">
                                    {{ slotProps.option.name }}
                                </span>
                                <span class="text-2xs text-gray-500 font-mono mt-0.5">{{ slotProps.option.phone }}</span>
                            </div>
                        </template>
                    </AutoComplete>
                </IconField>

                <Button icon="pi pi-plus" rounded severity="secondary" aria-label="Nuevo cliente"
                    v-tooltip.bottom="'Nuevo cliente'" @click="isCreateCustomerModalVisible = true"
                    class="!bg-gray-900 dark:!bg-white !text-white dark:!text-gray-900 !border-none flex-shrink-0" />
            </div>
        </div>

        <div v-if="client"
            class="flex items-center justify-between gap-3 p-4 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]">
            <div class="flex items-center gap-3 overflow-hidden">
                <Avatar :label="client.name.substring(0, 1)" shape="circle"
                    class="!bg-gray-900 dark:!bg-white !text-white dark:!text-gray-900 !font-bold flex-shrink-0" />
                <div class="overflow-hidden">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ client.name }}</p>
                    <p class="text-2xs uppercase tracking-widest text-gray-500 m-0">
                        {{ client.phone || 'Sin teléfono' }}
                    </p>
                </div>
            </div>
            <Button icon="pi pi-times" text rounded severity="secondary" aria-label="Quitar cliente"
                v-tooltip.bottom="'Quitar cliente'" @click="clearCustomer" />
        </div>

        <div v-else class="p-4 rounded-2xl border border-dashed border-gray-200 dark:border-[#3a3a3a] text-center">
            <p class="text-xs text-gray-500 m-0">
                Pedido a público en general. Enlaza un cliente para sumar el pedido a su historial.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="flex flex-col gap-2">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre de quien recibe *
                </label>
                <InputText :modelValue="contactName" @update:modelValue="emit('update:contactName', $event)"
                    placeholder="Ej. Juan Pérez"
                    class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
            </div>
            <div class="flex flex-col gap-2">
                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Teléfono / WhatsApp
                </label>
                <InputText :modelValue="contactPhone" @update:modelValue="emit('update:contactPhone', $event)"
                    placeholder="Ej. 55 1234 5678"
                    class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3" />
            </div>
        </div>

        <CreateCustomerModal v-model:visible="isCreateCustomerModalVisible" @created="handleCustomerCreated" />
    </div>
</template>
