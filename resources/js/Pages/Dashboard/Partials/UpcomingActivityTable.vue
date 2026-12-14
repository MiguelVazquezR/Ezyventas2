<script setup>
import { Link } from '@inertiajs/vue3';
import { formatCurrency } from '@/Support/currency';

/**
 * Table of the upcoming activity dialog. It owns the columns and the empty
 * state so the dialog only deals with loading, filtering and choosing the
 * endpoint.
 */
const props = defineProps({
    items: { type: Array, default: () => [] },
    isLayaways: { type: Boolean, default: true },
});

const expirationSeverity = (days) => (Number(days) <= 2 ? 'danger' : 'warn');

const remainingLabel = (item) => {
    const days = Number(item.days_remaining);

    if (days < 0) {
        return `Venció hace ${Math.abs(days)} d`;
    }

    return days === 0 ? 'Vence hoy' : `En ${days} d`;
};

const deliveryLabel = (item) => {
    const days = Number(item.days_remaining);

    if (days < 0) {
        return `Retraso de ${Math.abs(days)} d`;
    }

    return `Programado en ${days} d`;
};
</script>

<template>
    <DataTable v-if="items.length > 0" :value="items" dataKey="id" paginator :rows="5" responsiveLayout="scroll"
        :pt="{
            root: { class: 'overflow-hidden' },
            headerCell: { class: 'text-2xs uppercase tracking-widest font-bold text-gray-500 !py-3' },
            bodyCell: { class: '!py-3' },
        }">
        <Column field="folio" header="Folio" sortable>
            <template #body="{ data }">
                <div class="flex flex-col items-start gap-1">
                    <Link :href="route('transactions.show', data.id)"
                        class="font-mono text-sm font-bold text-primary-600 transition-colors hover:text-primary-500 dark:text-primary-400">
                        {{ data.folio }}
                    </Link>
                    <Tag :value="data.type === 'apartado' ? 'Apartado' : 'Crédito'"
                        :severity="data.type === 'apartado' ? 'info' : 'warn'" class="!text-2xs" />
                </div>
            </template>
        </Column>

        <Column field="customer_name" header="Contacto" sortable>
            <template #body="{ data }">
                <Link v-if="data.customer_id" :href="route('customers.show', data.customer_id)"
                    class="text-sm font-medium text-gray-900 transition-colors hover:text-primary-500 dark:text-white">
                    {{ data.customer_name }}
                </Link>
                <span v-else class="text-sm font-medium text-gray-900 dark:text-white">{{ data.customer_name }}</span>
                <p v-if="data.customer_phone" class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ data.customer_phone }}
                </p>
            </template>
        </Column>

        <Column v-if="isLayaways" field="expiration_date" header="Vencimiento" sortable>
            <template #body="{ data }">
                <Tag :value="data.expiration_date" :severity="expirationSeverity(data.days_remaining)"
                    class="!font-mono !text-xs" />
                <p class="m-0 mt-1 text-xs text-gray-500 dark:text-gray-400">{{ remainingLabel(data) }}</p>
            </template>
        </Column>

        <Column v-else field="delivery_date" header="Entrega" sortable>
            <template #body="{ data }">
                <span class="block font-mono text-sm text-gray-900 dark:text-white">{{ data.delivery_date }}</span>
                <p class="m-0 mt-1 text-xs"
                    :class="data.is_today ? 'text-accent-green-strong' : 'text-gray-500 dark:text-gray-400'">
                    <template v-if="data.is_today">Hoy</template>
                    <template v-else>{{ deliveryLabel(data) }}</template>
                </p>
            </template>
        </Column>

        <Column v-if="isLayaways" field="pending_amount" header="Saldo" sortable>
            <template #body="{ data }">
                <span class="text-sm font-light tracking-tight text-gray-900 dark:text-white">
                    {{ formatCurrency(data.pending_amount) }}
                </span>
            </template>
        </Column>

        <Column v-else header="Destino">
            <template #body="{ data }">
                <div class="max-w-[12rem] text-xs leading-tight text-gray-600 dark:text-gray-400">
                    <span v-if="data.shipping_address" class="line-clamp-2" :title="data.shipping_address">
                        {{ data.shipping_address }}
                    </span>
                    <span v-else-if="data.notes" class="line-clamp-2" :title="data.notes">{{ data.notes }}</span>
                    <span v-else class="italic text-gray-500 dark:text-gray-400">Sin ruta asignada</span>
                </div>
            </template>
        </Column>
    </DataTable>

    <div v-else class="flex flex-col items-center gap-2 py-10 text-center">
        <span
            class="flex h-10 w-10 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-[#1a1a1a] dark:text-gray-400">
            <i class="pi pi-filter !text-base" aria-hidden="true"></i>
        </span>
        <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">Sin resultados</p>
        <p class="m-0 text-xs text-gray-500 dark:text-gray-400">
            <template v-if="isLayaways">No hay vencimientos que coincidan con los filtros seleccionados.</template>
            <template v-else>No hay entregas que coincidan con los filtros seleccionados.</template>
        </p>
    </div>
</template>
