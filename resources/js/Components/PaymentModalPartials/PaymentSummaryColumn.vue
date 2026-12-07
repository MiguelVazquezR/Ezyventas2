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
    <!-- Escritorio: columna lateral alta. Tablet y móvil: tarjeta compacta de una fila -->
    <div
        class="col-span-1 bg-gray-50 dark:bg-gray-800 p-3 lg:p-6 flex flex-col justify-center items-center rounded-l-lg min-h-[300px] lg:min-h-[500px] max-lg:min-h-0 max-lg:flex-row max-lg:flex-wrap max-lg:items-center max-lg:justify-between max-lg:gap-x-3 max-lg:gap-y-1 max-lg:rounded-t-2xl max-lg:rounded-l-none max-lg:px-3 max-lg:py-2">
        <div class="max-lg:flex max-lg:items-baseline max-lg:gap-2">
            <p class="lg:text-lg font-semibold text-gray-600 dark:text-gray-300 max-lg:m-0 max-lg:text-2xs max-lg:uppercase max-lg:tracking-widest">
                {{ title }}</p>
            <p class="text-xl lg:text-3xl font-bold text-gray-800 dark:text-gray-100 mt-4 break-all max-lg:mt-0 max-lg:text-lg">
                {{ formatCurrency(displayAmount) }}
            </p>
        </div>

        <div v-if="client && !swappingClient"
            class="mt-8 w-full border-t border-gray-200 dark:border-gray-700 pt-4 text-sm max-lg:mt-0 max-lg:w-auto max-lg:max-w-[60%] max-lg:border-0 max-lg:pt-0 max-lg:text-xs">
            <div class="mb-2 flex items-center justify-between gap-2 max-lg:mb-0">
                <p class="m-0 truncate font-semibold text-gray-800 dark:text-gray-200">{{ client.name }}</p>
                <Button v-if="canChangeClient" label="Cambiar" icon="pi pi-user-edit" text rounded size="small"
                    severity="secondary" class="shrink-0 !text-xs max-lg:!p-2" v-tooltip.bottom="'Cambiar cliente'"
                    aria-label="Cambiar cliente" @click="emit('change-client')" />
            </div>
            <!-- En tablet y móvil el saldo del cliente se consulta en su perfil: aquí sólo el nombre -->
            <div class="flex justify-between max-lg:hidden">
                <span class="text-gray-500 dark:text-gray-400">Saldo actual:</span>
                <span class="font-mono font-semibold" :class="client.balance >= 0 ? 'text-green-500' : 'text-red-500'">
                    {{ formatCurrency(client.balance) }}
                </span>
            </div>
            <div class="flex justify-between mt-1 max-lg:hidden">
                <span class="text-gray-500 dark:text-gray-400">Crédito disponible:</span>
                <span class="font-mono font-semibold text-blue-500">
                    {{ formatCurrency(client.available_credit) }}
                </span>
            </div>
        </div>

        <!-- Buscador en línea para cambiar de cliente sin salir del cobro -->
        <div v-else-if="swappingClient"
            class="mt-8 w-full border-t border-gray-200 dark:border-gray-700 pt-4 max-lg:mt-1 max-lg:basis-full max-lg:border-0 max-lg:pt-0">
            <p class="mb-2 text-2xs font-bold uppercase tracking-widest text-gray-500 max-lg:mb-1">Selecciona otro cliente</p>
            <slot name="client-picker" />
            <div class="mt-3 flex flex-wrap items-center justify-center gap-1 max-lg:mt-1">
                <Button v-if="client && canRemoveClient" label="Quitar cliente" text size="small" severity="danger"
                    class="!text-xs" @click="emit('remove-client')" />
                <Button label="Cancelar" text size="small" severity="secondary" class="!text-xs"
                    @click="emit('cancel-client-change')" />
            </div>
        </div>
    </div>
</template>