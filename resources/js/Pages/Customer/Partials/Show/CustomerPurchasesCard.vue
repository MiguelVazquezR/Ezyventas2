<script setup>
import { router, Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    transactions: { type: Array, default: () => [] },
});

const quantityFormatter = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 3 });

const statusLabels = {
    completado: 'Completada',
    pendiente: 'Pendiente',
    cancelado: 'Cancelada',
    reembolsado: 'Reembolsada',
    apartado: 'Apartado',
    por_entregar: 'Por entregar',
    en_transito: 'En tránsito',
    entregado: 'Entregada',
};

const statusLabel = (status) => statusLabels[status] || String(status || '').replaceAll('_', ' ');

const statusSeverity = (status) => {
    const map = {
        completado: 'success',
        entregado: 'success',
        pendiente: 'warn',
        apartado: 'info',
        por_entregar: 'info',
        en_transito: 'info',
        cancelado: 'danger',
        reembolsado: 'secondary',
    };

    return map[status] || 'secondary';
};

const channelLabel = (channel) => {
    const map = {
        pos: 'POS',
        orden_de_servicio: 'Orden de servicio',
        online: 'Tienda en línea',
        ecommerce: 'Tienda en línea',
    };

    return map[channel] || null;
};

const formatDate = (date) => {
    if (!date) {
        return '—';
    }

    return new Date(date).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
};

const itemsLabel = (items) => {
    const total = (items || []).reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    const formatted = quantityFormatter.format(total);

    return total === 1 ? '1 artículo' : `${formatted} artículos`;
};

const openTransaction = (event) => {
    const target = event?.originalEvent?.target;

    if (target?.closest('a, button')) {
        return;
    }

    if (event?.data?.id) {
        router.get(route('transactions.show', event.data.id));
    }
};

const tablePt = {
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-2xs uppercase tracking-widest font-bold py-3 px-3' },
    bodyRow: { class: 'transition-colors text-sm cursor-pointer' },
    bodyCell: { class: 'py-3 px-3' },
};
</script>

<template>
    <FormSectionCard title="Compras del cliente" description="Ventas y órdenes en orden cronológico">
        <DataTable
            :value="transactions"
            data-key="id"
            :row-hover="true"
            responsive-layout="scroll"
            :paginator="transactions.length > 8"
            :rows="8"
            :pt="tablePt"
            @row-click="openTransaction"
        >
            <Column field="created_at" header="Fecha" style="width: 11rem">
                <template #body="{ data }">
                    <span class="text-xs text-gray-600 dark:text-gray-400">{{ formatDate(data.created_at) }}</span>
                </template>
            </Column>

            <Column field="folio" header="Folio">
                <template #body="{ data }">
                    <div class="flex flex-col gap-1 items-start">
                        <Link
                            :href="route('transactions.show', data.id)"
                            class="text-sm font-semibold text-accent-orange-strong dark:text-accent-orange hover:underline"
                        >
                            #{{ data.folio }}
                        </Link>
                        <span
                            v-if="channelLabel(data.channel)"
                            class="text-3xs uppercase tracking-widest font-bold bg-gray-100 dark:bg-[#3a3a3a] text-gray-500 dark:text-gray-400 px-1.5 py-0.5 rounded"
                        >
                            {{ channelLabel(data.channel) }}
                        </span>
                    </div>
                </template>
            </Column>

            <Column header="Artículos" style="width: 9rem">
                <template #body="{ data }">
                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ itemsLabel(data.items) }}</span>
                </template>
            </Column>

            <Column field="total" header="Total" style="width: 10rem">
                <template #header>
                    <span class="block w-full text-right">Total</span>
                </template>
                <template #body="{ data }">
                    <div class="flex flex-col items-end gap-0.5">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white tabular-nums">
                            {{ formatCurrency(data.total) }}
                        </span>
                        <span v-if="Number(data.remaining_due) > 0.01" class="text-2xs font-semibold text-amber-600 dark:text-amber-400">
                            Resta {{ formatCurrency(data.remaining_due) }}
                        </span>
                    </div>
                </template>
            </Column>

            <Column field="status" header="Estatus" style="width: 9rem">
                <template #body="{ data }">
                    <Tag :value="statusLabel(data.status)" :severity="statusSeverity(data.status)" />
                </template>
            </Column>

            <Column style="width: 3rem">
                <template #body="{ data }">
                    <Link
                        :href="route('transactions.show', data.id)"
                        class="inline-flex items-center justify-center w-8 h-8 rounded-full text-gray-400 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2a2a2a] transition-colors"
                        aria-label="Ver venta"
                    >
                        <i class="pi pi-arrow-right !text-2xs"></i>
                    </Link>
                </template>
            </Column>

            <template #empty>
                <EmptyState
                    icon="pi pi-shopping-bag"
                    title="Sin compras registradas"
                    description="Cuando el cliente compre en el punto de venta, su historial aparecerá aquí."
                />
            </template>
        </DataTable>
    </FormSectionCard>
</template>

