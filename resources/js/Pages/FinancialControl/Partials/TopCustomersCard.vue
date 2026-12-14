<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';
import { getInitials } from '@/Support/initials';

const props = defineProps({
    customers: { type: Array, default: () => [] },
    salesWithoutCustomer: { type: Number, default: 0 },
    canViewDetails: { type: Boolean, default: false },
});

const purchasesLabel = (purchases) => (purchases === 1 ? '1 compra' : `${purchases} compras`);

const missingCustomersLabel = computed(() => {
    if (props.salesWithoutCustomer <= 0) {
        return '';
    }

    return props.salesWithoutCustomer === 1
        ? '1 venta sin cliente asignado.'
        : `${props.salesWithoutCustomer} ventas sin cliente asignado.`;
});
</script>

<template>
    <FormSectionCard
        title="Tus mejores clientes"
        description="Toca un cliente para ver su historial completo"
        class="h-full"
    >
        <div v-if="customers.length" class="flex flex-col">
            <ul class="m-0 p-0 list-none divide-y divide-gray-100 dark:divide-[#3a3a3a]">
                <li v-for="customer in customers" :key="customer.id">
                    <component
                        :is="canViewDetails ? Link : 'div'"
                        :href="canViewDetails ? route('customers.show', customer.id) : undefined"
                        class="flex items-center gap-3 py-3 first:pt-0 px-2 -mx-2 rounded-2xl transition-colors"
                        :class="canViewDetails ? 'group hover:bg-gray-50 dark:hover:bg-[#2a2a2a] cursor-pointer' : ''"
                    >
                        <div class="w-9 h-9 rounded-full bg-accent-orange-soft text-accent-orange-strong flex items-center justify-center text-2xs font-bold shrink-0">
                            {{ getInitials(customer.name) }}
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ customer.name }}</p>
                            <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">{{ purchasesLabel(customer.purchases) }}</p>
                        </div>

                        <p class="text-sm font-semibold text-gray-900 dark:text-white m-0 tabular-nums">
                            {{ formatCurrency(customer.total) }}
                        </p>

                        <i
                            v-if="canViewDetails"
                            class="pi pi-arrow-right !text-2xs text-gray-400 opacity-0 group-hover:opacity-100 transition-opacity shrink-0"
                        ></i>
                    </component>
                </li>
            </ul>

            <p v-if="missingCustomersLabel" class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-auto pt-3 border-t border-gray-100 dark:border-[#3a3a3a]">
                {{ missingCustomersLabel }}
            </p>
        </div>

        <EmptyState
            v-else
            icon="pi pi-users"
            title="Ninguna venta tiene cliente"
            description="Asígnalo al cobrar para saber quién te compra."
        />
    </FormSectionCard>
</template>
