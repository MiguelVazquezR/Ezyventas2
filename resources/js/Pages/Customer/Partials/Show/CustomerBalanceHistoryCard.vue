<script setup>
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    movements: { type: Array, default: () => [] },
});

const formatDate = (date) => {
    if (!date) {
        return '—';
    }

    return new Date(date).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
};

const typeLabel = (type) => {
    const label = String(type || '').replaceAll('_', ' ');

    return label.charAt(0).toUpperCase() + label.slice(1);
};

const isCredit = (amount) => Number(amount) >= 0;

const amountLabel = (amount) => `${Number(amount) > 0 ? '+' : ''}${formatCurrency(amount)}`;

const balanceClass = (balance) => {
    if (Number(balance) > 0) {
        return 'text-accent-green-strong dark:text-accent-green';
    }

    if (Number(balance) < 0) {
        return 'text-red-600 dark:text-red-400';
    }

    return 'text-gray-900 dark:text-white';
};

const tablePt = {
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-2xs uppercase tracking-widest font-bold py-3 px-3' },
    bodyRow: { class: 'transition-colors text-sm' },
    bodyCell: { class: 'py-3 px-3' },
};
</script>

<template>
    <FormSectionCard
        title="Historial de saldo"
        description="Cómo ha cambiado el saldo del cliente con cada movimiento"
    >
        <DataTable
            :value="movements"
            :row-hover="true"
            responsive-layout="scroll"
            :paginator="movements.length > 8"
            :rows="8"
            :pt="tablePt"
        >
            <Column field="date" header="Fecha" style="width: 11rem">
                <template #body="{ data }">
                    <span class="text-xs text-gray-600 dark:text-gray-400">{{ formatDate(data.date) }}</span>
                </template>
            </Column>

            <Column field="type" header="Tipo" style="width: 10rem">
                <template #body="{ data }">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400">
                        {{ typeLabel(data.type) }}
                    </span>
                </template>
            </Column>

            <Column field="description" header="Descripción">
                <template #body="{ data }">
                    <Link
                        v-if="data.transaction_id"
                        :href="route('transactions.show', data.transaction_id)"
                        class="text-sm text-gray-900 dark:text-white hover:text-accent-orange-strong dark:hover:text-accent-orange transition-colors"
                    >
                        {{ data.description }}
                    </Link>
                    <span v-else class="text-sm text-gray-900 dark:text-white">{{ data.description }}</span>
                </template>
            </Column>

            <Column field="amount" header="Movimiento" style="width: 10rem">
                <template #header>
                    <span class="block w-full text-right">Movimiento</span>
                </template>
                <template #body="{ data }">
                    <span
                        class="block text-right text-sm font-semibold tabular-nums"
                        :class="isCredit(data.amount) ? 'text-accent-green-strong dark:text-accent-green' : 'text-red-600 dark:text-red-400'"
                    >
                        {{ amountLabel(data.amount) }}
                    </span>
                </template>
            </Column>

            <Column field="resulting_balance" header="Saldo resultante" style="width: 11rem">
                <template #header>
                    <span class="block w-full text-right">Saldo resultante</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm font-semibold tabular-nums" :class="balanceClass(data.resulting_balance)">
                        {{ formatCurrency(data.resulting_balance) }}
                    </span>
                </template>
            </Column>

            <template #empty>
                <EmptyState
                    icon="pi pi-sort-alt"
                    title="Sin movimientos de saldo"
                    description="Los abonos, compras a crédito y ajustes aparecerán aquí."
                />
            </template>
        </DataTable>
    </FormSectionCard>
</template>
