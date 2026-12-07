<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { useConfirm } from 'primevue/useconfirm';
import CartItem from './CartItem.vue';
import CreateCustomerModal from '@/Components/CreateCustomerModal.vue';

/**
 * Cart of the mobile terminal: it owns the space the catalogue used to fill on
 * small screens. The totals live in the summary drawer (ShoppingCart), so this
 * panel only shows the options, the lines and the fixed finalize bar.
 */
const props = defineProps({
    items: { type: Array, default: () => [] },
    client: { type: Object, default: null },
    posMode: { type: String, default: 'retail' },
    guestName: { type: String, default: '' },
});

const emit = defineEmits([
    'updateQuantity', 'updatePrice', 'removeItem', 'clearCart', 'saveCart',
    'selectCustomer', 'customerCreated', 'openSummary', 'update:posMode', 'update:guestName',
]);

const confirm = useConfirm();

const hasItems = computed(() => props.items.length > 0);

const itemCount = computed(() => props.items.reduce((acc, item) => acc + (Number(item.quantity) || 0), 0));

const itemsTotal = computed(() => props.items.reduce(
    (acc, item) => acc + ((Number(item.price) || 0) * (Number(item.quantity) || 0)),
    0,
));

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' })
    .format(Number(value) || 0);

// Line level promotion tags are rendered by the summary drawer, which owns the
// promotion rules; the inline list only needs an empty set.
const emptyPromoSet = new Set();

// --- Modo de venta ---
const modeOptions = [
    { label: 'Tienda', value: 'retail' },
    { label: 'Comandas', value: 'food' },
];

const mode = computed({
    get: () => props.posMode,
    set: (value) => { if (value) emit('update:posMode', value); },
});

const guestName = computed({
    get: () => props.guestName,
    set: (value) => emit('update:guestName', value),
});

// --- Pausar y limpiar ---
const clearCartButton = ref(null);

const holdSale = () => {
    if (!hasItems.value) return;
    emit('saveCart', { total: itemsTotal.value });
};

const requestClearCart = () => {
    if (!hasItems.value) return;

    confirm.require({
        target: clearCartButton.value?.$el ?? undefined,
        group: 'mobile-cart-actions',
        message: '¿Estás seguro de que quieres limpiar el carrito?',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, limpiar',
        rejectLabel: 'Cancelar',
        accept: () => emit('clearCart'),
    });
};

// --- Selector de cliente ---
const isCreateCustomerModalVisible = ref(false);
const selectedCustomerModel = ref(props.client);
const filteredCustomers = ref([]);
const isSearchingCustomer = ref(false);

// The page owns the selected client (pending carts, the summary drawer and the
// customer modal all write to it), so the input mirrors every external change.
watch(() => props.client, (value) => {
    selectedCustomerModel.value = value;
});

const searchCustomer = async (event) => {
    isSearchingCustomer.value = true;

    try {
        const { data } = await axios.get(route('pos.customers.search'), { params: { query: event.query } });
        filteredCustomers.value = data;
    } catch (error) {
        console.error('Error buscando clientes:', error);
        filteredCustomers.value = [];
    } finally {
        isSearchingCustomer.value = false;
    }
};

const handleCustomerSelect = (event) => {
    emit('selectCustomer', event.value);
};

const clearCustomer = () => {
    selectedCustomerModel.value = null;
    emit('selectCustomer', null);
};

const handleCustomerCreated = (newCustomer) => {
    selectedCustomerModel.value = newCustomer;
    emit('customerCreated', newCustomer);
};
</script>

<template>
    <div class="flex h-full min-h-0 flex-col">
        <ConfirmPopup group="mobile-cart-actions" />

        <!-- OPCIONES DEL CARRITO -->
        <div class="mb-2 flex items-center gap-2">
            <SelectButton v-model="mode" :options="modeOptions" optionLabel="label" optionValue="value"
                :allow-empty="false" size="small" class="min-w-0 flex-grow"
                :pt="{ root: { class: '!w-full !rounded-full' } }" />

            <Button @click="holdSale" :disabled="!hasItems" icon="pi pi-clock" rounded severity="secondary"
                aria-label="Poner venta en espera" v-tooltip.bottom="'Poner venta en espera'"
                class="!h-9 !w-9 !shrink-0" />

            <Button @click="requestClearCart" ref="clearCartButton" :disabled="!hasItems" icon="pi pi-trash" rounded
                severity="danger" aria-label="Limpiar carrito" v-tooltip.bottom="'Limpiar carrito'"
                class="!h-9 !w-9 !shrink-0" />
        </div>

        <!-- CLIENTE O COMANDA -->
        <div class="mb-2">
            <template v-if="posMode === 'retail'">
                <div v-if="!client" class="flex items-center gap-2">
                    <IconField iconPosition="left" class="w-full">
                        <InputIcon v-if="!isSearchingCustomer" class="pi pi-user-plus" />
                        <InputIcon v-else class="pi pi-spin pi-spinner font-bold" />

                        <AutoComplete v-model="selectedCustomerModel" :suggestions="filteredCustomers"
                            @complete="searchCustomer" @option-select="handleCustomerSelect" optionLabel="name"
                            forceSelection placeholder="Buscar cliente por nombre o teléfono" class="w-full" :delay="400"
                            emptyMessage="No se encontraron clientes" fluid
                            :pt="{ input: { root: { class: 'transition-colors !py-1.5 !pl-10 !text-sm' } } }">
                            <template #option="slotProps">
                                <div class="flex flex-col py-1">
                                    <span class="font-medium text-sm text-gray-900 dark:text-gray-100 m-0">{{ slotProps.option.name }}</span>
                                    <span class="text-2xs text-gray-500 mt-0.5">{{ slotProps.option.phone }}</span>
                                </div>
                            </template>
                        </AutoComplete>
                    </IconField>

                    <Button @click="isCreateCustomerModalVisible = true" rounded icon="pi pi-plus"
                        severity="secondary" size="small" aria-label="Nuevo cliente" v-tooltip.bottom="'Nuevo cliente'" />
                </div>

                <div v-if="client"
                    class="flex items-center justify-between gap-2 rounded-2xl border border-purple-100 bg-purple-50 p-2 dark:border-purple-900/30 dark:bg-purple-900/10">
                    <div class="flex min-w-0 items-center gap-2">
                        <Avatar :label="client.name.substring(0, 1)" shape="circle"
                            class="!h-7 !w-7 flex-shrink-0 !bg-accent-purple !text-xs !font-bold !text-white" />
                        <span class="m-0 truncate text-sm font-medium text-gray-900 dark:text-gray-100">{{ client.name }}</span>
                    </div>

                    <button type="button" @click="clearCustomer" aria-label="Quitar cliente"
                        class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-full bg-white text-gray-400 transition-colors hover:text-red-500 dark:bg-[#232323]">
                        <i class="pi pi-times !text-2xs"></i>
                    </button>
                </div>
            </template>

            <template v-else>
                <IconField iconPosition="left" class="w-full">
                    <InputIcon class="pi pi-tag"></InputIcon>
                    <InputText v-model="guestName" placeholder="Identificador (Ej. Mesa 3)..."
                        class="w-full transition-colors !py-1.5 !pl-10 !text-sm" />
                </IconField>
            </template>
        </div>

        <!-- ARTÍCULOS -->
        <div class="mb-2 flex items-center justify-between">
            <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Artículos en orden</span>
            <Badge v-if="items.length > 0" :value="items.length" class="!text-2xs"></Badge>
        </div>

        <div class="custom-scrollbar min-h-0 flex-grow space-y-2 overflow-y-auto pb-1">
            <div v-if="items.length === 0" class="flex h-full flex-col items-center justify-center py-8 text-center">
                <i class="pi pi-shopping-cart mb-3 !text-3xl text-gray-400"></i>
                <p class="m-0 text-sm text-gray-500 dark:text-gray-400">Tu orden está vacía.</p>
                <p class="m-0 mt-1 text-2xs uppercase tracking-widest text-gray-500">Toca el buscador para abrir el catálogo</p>
            </div>

            <CartItem v-for="item in items" :key="item.cartItemId" :item="item"
                :applied-cart-promo-names="emptyPromoSet" @update-quantity="emit('updateQuantity', $event)"
                @update-price="emit('updatePrice', $event)" @remove-item="emit('removeItem', $event)" />
        </div>

        <!-- BARRA FIJA: RESUMEN DE PRODUCTOS Y FINALIZAR -->
        <div class="mt-2 flex items-center gap-3 border-t border-gray-100 pt-2 dark:border-[#3a3a3a]">
            <div class="min-w-0 flex-grow">
                <span class="block text-3xs font-bold uppercase tracking-widest text-gray-500">
                    {{ itemCount > 0 ? `${itemCount} ${itemCount === 1 ? 'artículo' : 'artículos'}` : 'Sin artículos' }}
                </span>
                <span class="block text-xl font-light leading-none tracking-tight text-gray-900 tabular-nums dark:text-white">
                    {{ formatCurrency(itemsTotal) }}
                </span>
            </div>

            <Button label="Finalizar" icon="pi pi-arrow-right" iconPos="right" :disabled="!hasItems"
                @click="emit('openSummary')" class="!shrink-0 !rounded-full !px-5 !py-2.5" />
        </div>

        <CreateCustomerModal v-model:visible="isCreateCustomerModalVisible" @created="handleCustomerCreated" />
    </div>
</template>
