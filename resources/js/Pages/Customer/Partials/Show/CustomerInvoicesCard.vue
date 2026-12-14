<script setup>
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    invoices: { type: Array, default: () => [] },
});

const statusLabels = {
    borrador: 'Pre-factura',
    pendiente: 'Pendiente',
    certificada: 'Timbrada',
    en_verificacion: 'En verificación',
    cancelacion_pendiente: 'Cancelación pendiente',
    cancelada: 'Cancelada',
};

const statusLabel = (status) => statusLabels[status] || status;

const statusSeverity = (status) => {
    const map = {
        borrador: 'info',
        pendiente: 'secondary',
        certificada: 'success',
        en_verificacion: 'warn',
        cancelacion_pendiente: 'warn',
        cancelada: 'danger',
    };

    return map[status] || 'secondary';
};

const formatDate = (date) => {
    if (!date) {
        return '—';
    }

    return new Date(date).toLocaleDateString('es-MX', { dateStyle: 'medium' });
};

const invoiceNumber = (invoice) => `${invoice.series ? `${invoice.series} ` : ''}${invoice.folio}`;

const tablePt = {
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-2xs uppercase tracking-widest font-bold py-3 px-3' },
    bodyRow: { class: 'transition-colors text-sm' },
    bodyCell: { class: 'py-3 px-3' },
};
</script>

<template>
    <FormSectionCard title="Facturas" description="Comprobantes fiscales emitidos al cliente">
        <DataTable
            :value="invoices"
            data-key="id"
            :row-hover="true"
            responsive-layout="scroll"
            :paginator="invoices.length > 8"
            :rows="8"
            :pt="tablePt"
        >
            <Column field="folio" header="Folio">
                <template #body="{ data }">
                    <Link
                        :href="route('billing.invoices.show', data.id)"
                        class="text-sm font-semibold text-accent-orange-strong dark:text-accent-orange hover:underline"
                    >
                        {{ invoiceNumber(data) }}
                    </Link>
                </template>
            </Column>

            <Column field="issued_at" header="Fecha">
                <template #body="{ data }">
                    <span class="text-xs text-gray-600 dark:text-gray-400">{{ formatDate(data.issued_at || data.created_at) }}</span>
                </template>
            </Column>

            <Column field="total" header="Total" style="width: 9rem">
                <template #header>
                    <span class="block w-full text-right">Total</span>
                </template>
                <template #body="{ data }">
                    <span class="block text-right text-sm font-semibold text-gray-900 dark:text-white tabular-nums">
                        {{ formatCurrency(data.total) }}
                    </span>
                </template>
            </Column>

            <Column field="status" header="Estado" style="width: 10rem">
                <template #body="{ data }">
                    <Tag :value="statusLabel(data.status)" :severity="statusSeverity(data.status)" />
                </template>
            </Column>

            <Column style="width: 3rem">
                <template #body="{ data }">
                    <Link
                        :href="route('billing.invoices.show', data.id)"
                        class="inline-flex items-center justify-center w-8 h-8 rounded-full text-gray-400 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2a2a2a] transition-colors"
                        aria-label="Ver factura"
                    >
                        <i class="pi pi-arrow-right !text-2xs"></i>
                    </Link>
                </template>
            </Column>

            <template #empty>
                <EmptyState
                    icon="pi pi-receipt"
                    title="Sin facturas"
                    description="Este cliente todavía no tiene comprobantes fiscales."
                />
            </template>
        </DataTable>
    </FormSectionCard>
</template>
