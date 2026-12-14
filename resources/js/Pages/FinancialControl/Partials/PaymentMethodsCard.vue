<script setup>
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    paymentMethods: { type: Array, default: () => [] },
});

defineEmits(['view-detail']);

const methodDetails = {
    efectivo: { name: 'Efectivo', icon: 'pi pi-money-bill', color: 'bg-green-500' },
    tarjeta: { name: 'Tarjeta', icon: 'pi pi-credit-card', color: 'bg-blue-500' },
    transferencia: { name: 'Transferencia', icon: 'pi pi-arrows-h', color: 'bg-orange-400' },
    saldo: { name: 'Saldo a favor', icon: 'pi pi-wallet', color: 'bg-purple-500' },
    intercambio: { name: 'Intercambio', icon: 'pi pi-refresh', color: 'bg-gray-500' },
};

const detailsFor = (method) => methodDetails[method] || {
    name: method || 'Otro',
    icon: 'pi pi-question-circle',
    color: 'bg-gray-500',
};
</script>

<template>
    <FormSectionCard
        title="Métodos de pago"
        description="Cómo se repartieron los cobros del periodo"
        class="h-full"
    >
        <template #action>
            <button
                type="button"
                class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange bg-transparent border-0 p-0 cursor-pointer"
                @click="$emit('view-detail')"
            >
                Ver detalle
                <i class="pi pi-arrow-right !text-2xs"></i>
            </button>
        </template>

        <ul v-if="paymentMethods.length" class="m-0 p-0 list-none flex flex-col gap-4">
            <li v-for="method in paymentMethods" :key="method.method">
                <div class="flex items-center justify-between gap-2 mb-1.5">
                    <span class="inline-flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <i :class="detailsFor(method.method).icon" class="!text-xs text-gray-500"></i>
                        {{ detailsFor(method.method).name }}
                    </span>

                    <span class="text-sm font-semibold text-gray-900 dark:text-white tabular-nums">
                        {{ method.percentage }} %
                    </span>
                </div>

                <div class="w-full bg-gray-100 dark:bg-[#1a1a1a] rounded-full h-1.5 overflow-hidden">
                    <div
                        :class="detailsFor(method.method).color"
                        class="h-full rounded-full transition-all"
                        :style="{ width: `${method.percentage}%` }"
                    ></div>
                </div>

                <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-1 tabular-nums">
                    {{ formatCurrency(method.total) }}
                </p>
            </li>
        </ul>

        <EmptyState
            v-else
            icon="pi pi-wallet"
            title="Sin cobros registrados"
            description="Los pagos que registres en el punto de venta aparecerán aquí."
        />
    </FormSectionCard>
</template>
