<script setup>
/**
 * Latest customers registered in the branch. This card was moved here from the
 * dashboard so every customer insight lives in the same report.
 * The controller only sends data when the user can access the customers module,
 * so the "Ver todos" link is safe whenever the list has entries.
 */
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { getInitials } from '@/Support/initials';

defineProps({
    customers: { type: Array, default: () => [] },
});
</script>

<template>
    <FormSectionCard
        title="Clientes nuevos"
        description="Últimos registros de tu negocio"
        class="h-full"
    >
        <template #action>
            <Link
                v-if="customers.length"
                :href="route('customers.index')"
                class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange"
            >
                Ver todos
                <i class="pi pi-arrow-right !text-2xs"></i>
            </Link>
        </template>

        <ul v-if="customers.length" class="m-0 p-0 list-none flex flex-col gap-2">
            <li
                v-for="customer in customers"
                :key="customer.id"
                class="flex items-center gap-3 rounded-2xl border border-gray-200 px-3 py-2 dark:border-[#3a3a3a]"
            >
                <div class="w-9 h-9 rounded-full bg-accent-orange-soft text-accent-orange-strong flex items-center justify-center text-2xs font-bold shrink-0">
                    {{ getInitials(customer.name) }}
                </div>

                <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate min-w-0 flex-1">
                    {{ customer.name }}
                </p>
            </li>
        </ul>

        <EmptyState
            v-else
            icon="pi pi-user-plus"
            title="Aún no hay clientes registrados"
            description="Cada cliente que registres al cobrar aparecerá aquí."
        />
    </FormSectionCard>
</template>
