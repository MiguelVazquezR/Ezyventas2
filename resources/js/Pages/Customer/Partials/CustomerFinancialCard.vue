<script setup>
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    customer: {
        type: Object,
        required: true
    }
});

const getBalanceClass = (balance) => {
    if (balance > 0) return 'text-accent-green-strong dark:text-accent-green';
    if (balance < 0) return 'text-red-600 dark:text-red-400';
    return 'text-gray-900 dark:text-white';
};
</script>

<template>
    <FormSectionCard title="Estado financiero" description="Saldo, crédito y límite del cliente" class="h-full">
        <div class="flex flex-col gap-4">
            <div class="flex justify-between items-end gap-3 border-b border-gray-100 dark:border-[#3a3a3a] pb-4">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Saldo actual</span>
                <span :class="getBalanceClass(customer.balance)" class="font-light tracking-tight text-3xl leading-none m-0 tabular-nums">
                    {{ formatCurrency(customer.balance) }}
                </span>
            </div>

            <div class="flex justify-between items-end gap-3">
                <span class="text-2xs uppercase tracking-widest text-gray-500 m-0">Crédito disponible</span>
                <span class="font-mono font-medium text-lg text-accent-blue-strong dark:text-accent-blue m-0 tabular-nums">
                    {{ formatCurrency(customer.available_credit) }}
                </span>
            </div>

            <div class="flex justify-between items-end gap-3">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Límite otorgado</span>
                <span class="font-mono text-sm text-gray-700 dark:text-gray-300 m-0 tabular-nums">
                    {{ formatCurrency(customer.credit_limit) }}
                </span>
            </div>
        </div>
    </FormSectionCard>
</template>