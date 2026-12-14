<script setup>
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    expensesByCategory: { type: Array, default: () => [] },
});

defineEmits(['view-detail']);

const categoryIcon = (name) => {
    if (!name) {
        return 'pi pi-tag';
    }

    const normalized = String(name).toLowerCase();

    if (normalized.includes('servicio')) return 'pi pi-file';
    if (normalized.includes('proveedor')) return 'pi pi-calculator';
    if (normalized.includes('renta')) return 'pi pi-shopping-bag';
    if (normalized.includes('sueldo')) return 'pi pi-users';
    if (normalized.includes('publicidad')) return 'pi pi-megaphone';
    if (normalized.includes('administrativo')) return 'pi pi-cog';
    if (normalized.includes('mantenimiento')) return 'pi pi-wrench';
    if (normalized.includes('otro')) return 'pi pi-box';

    return 'pi pi-tag';
};
</script>

<template>
    <FormSectionCard
        title="Gastos por categoría"
        description="Egresos pagados con dinero del negocio"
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

        <ul v-if="expensesByCategory.length" class="m-0 p-0 list-none divide-y divide-gray-100 dark:divide-[#3a3a3a]">
            <li v-for="category in expensesByCategory" :key="category.category_name" class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                <div class="w-9 h-9 rounded-2xl bg-gray-100 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-center shrink-0">
                    <i :class="categoryIcon(category.category_name)" class="!text-xs text-gray-500"></i>
                </div>

                <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate flex-1">
                    {{ category.category_name }}
                </p>

                <p class="text-sm font-semibold text-gray-900 dark:text-white m-0 tabular-nums">
                    {{ formatCurrency(category.total) }}
                </p>
            </li>
        </ul>

        <EmptyState
            v-else
            icon="pi pi-receipt"
            title="Sin gastos registrados"
            description="Registra un gasto para ver cómo se reparte tu dinero."
        />
    </FormSectionCard>
</template>
