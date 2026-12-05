<script setup>
import { computed } from 'vue';

const props = defineProps({
    paymentMode: String,
    totalAmount: Number,
    amountToPay: Number,
    client: Object,
    // Solo los flujos que aceptan cambiar de cliente desde el cobro lo activan.
    canChangeClient: { type: Boolean, default: false },
    canRemoveClient: { type: Boolean, default: false },
    // Mientras es true la columna muestra el buscador en lugar de los datos.
    swappingClient: { type: Boolean, default: false },
});

const emit = defineEmits(['change-client', 'cancel-client-change', 'remove-client']);

const formatCurrency = (value) => {
    // A client without balance data must print $0.00, never "$NaN".
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);
};

const displayAmount = computed(() => {
    if (props.paymentMode === 'balance') {
        // CORRECCIÓN: Si el cliente tiene un saldo negativo, muéstralo.
        // Si no, muestra el monto que se está ingresando para abonar.
        if (props.client && props.client.balance < 0) {
            return props.client.balance;
        }
        return props.amountToPay || 0;
    }
    return props.totalAmount;
});

const title = computed(() => {
    if (props.paymentMode === 'balance') {
        // CORRECCIÓN: Cambia el título si se muestra un saldo deudor.
        if (props.client && props.client.balance < 0) {
            return 'SALDO DEUDOR';
        }
        return 'ABONAR A SALDO';
    }
    return 'SALDO PENDIENTE';
});
</script>

<template>
    <div class="col-span-1 bg-gray-50 dark:bg-gray-800 p-3 lg:p-6 flex flex-col justify-center items-center rounded-l-lg min-h-[300px] lg:min-h-[500px]">
        <p class="lg:text-lg font-semibold text-gray-600 dark:text-gray-300">{{ title }}</p>
        <p class="text-xl lg:text-3xl font-bold text-gray-800 dark:text-gray-100 mt-4 break-all">
            {{ formatCurrency(displayAmount) }}
        </p>

        <div v-if="client && !swappingClient"
            class="mt-8 w-full border-t border-gray-200 dark:border-gray-700 pt-4 text-sm">
            <div class="mb-2 flex items-center justify-between gap-2">
                <p class="m-0 truncate font-semibold text-gray-800 dark:text-gray-200">{{ client.name }}</p>
                <Button v-if="canChangeClient" label="Cambiar" icon="pi pi-user-edit" text rounded size="small"
                    severity="secondary" class="shrink-0 !text-xs" v-tooltip.bottom="'Cambiar cliente'"
                    aria-label="Cambiar cliente" @click="emit('change-client')" />
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500 dark:text-gray-400">Saldo actual:</span>
                <span class="font-mono font-semibold" :class="client.balance >= 0 ? 'text-green-500' : 'text-red-500'">
                    {{ formatCurrency(client.balance) }}
                </span>
            </div>
            <div class="flex justify-between mt-1">
                <span class="text-gray-500 dark:text-gray-400">Crédito disponible:</span>
                <span class="font-mono font-semibold text-blue-500">
                    {{ formatCurrency(client.available_credit) }}
                </span>
            </div>
        </div>

        <!-- Buscador en línea para cambiar de cliente sin salir del cobro -->
        <div v-else-if="swappingClient"
            class="mt-8 w-full border-t border-gray-200 dark:border-gray-700 pt-4">
            <p class="mb-2 text-2xs font-bold uppercase tracking-widest text-gray-500">Selecciona otro cliente</p>
            <slot name="client-picker" />
            <div class="mt-3 flex flex-wrap items-center justify-center gap-1">
                <Button v-if="client && canRemoveClient" label="Quitar cliente" text size="small" severity="danger"
                    class="!text-xs" @click="emit('remove-client')" />
                <Button label="Cancelar" text size="small" severity="secondary" class="!text-xs"
                    @click="emit('cancel-client-change')" />
            </div>
        </div>
    </div>
</template>