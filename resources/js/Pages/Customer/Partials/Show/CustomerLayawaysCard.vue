<script setup>
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    layaways: { type: Array, default: () => [] },
});

const formatDate = (date) => {
    if (!date) {
        return '—';
    }

    return new Date(`${date}`.slice(0, 10).replace(/-/g, '/')).toLocaleDateString('es-MX', {
        dateStyle: 'medium',
    });
};

const isExpired = (date) => {
    if (!date) {
        return false;
    }

    const expiration = new Date(`${date}T00:00:00`);
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return expiration < today;
};

const tablePt = {
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-2xs uppercase tracking-widest font-bold py-3 px-3' },
    bodyRow: { class: 'transition-colors text-sm' },
    bodyCell: { class: 'py-3 px-3' },
};
</script>

<template>
    <FormSectionCard title="Apartados activos" description="Mercancía reservada por liquidar">
        <DataTable :value="layaways" data-key="id" responsive-layout="scroll" :pt="tablePt">
            <Column field="folio" header="Folio">
                <template #body="{ data }">
                    <Link
                        :href="route('transactions.show', data.id)"
                        class="text-sm font-semibold text-accent-orange-strong dark:text-accent-orange hover:underline"
                    >
                        #{{ data.folio }}
                    </Link>
                </template>
            </Column>

            <Column field="created_at" header="Registro">
                <template #body="{ data }">
                    <span class="text-xs text-gray-600 dark:text-gray-400">{{ formatDate(data.created_at) }}</span>
                </template>
            </Column>

            <Column field="layaway_expiration_date" header="Vencimiento">
                <template #body="{ data }">
                    <span
                        class="text-xs font-semibold"
                        :class="isExpired(data.layaway_expiration_date) ? 'text-red-600 dark:text-red-400' : 'text-gray-700 dark:text-gray-300'"
                    >
                        {{ formatDate(data.layaway_expiration_date) }}
                    </span>
                </template>
            </Column>

            <Column field="total_amount" header="Total" style="width: 9rem">
                <template #header>
                    <span class="block w-full text-right">Total</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm text-gray-900 dark:text-white tabular-nums">
                        {{ formatCurrency(data.total_amount) }}
                    </span>
                </template>
            </Column>

            <Column field="pending_amount" header="Deuda" style="width: 9rem">
                <template #header>
                    <span class="block w-full text-right">Deuda</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm font-semibold text-red-600 dark:text-red-400 tabular-nums">
                        {{ formatCurrency(data.pending_amount) }}
                    </span>
                </template>
            </Column>
        </DataTable>
    </FormSectionCard>
</template>
