<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, tagPt } from '@/Components/Tables/pt';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    orders: Object,
    filters: Object,
    statuses: Array,
    counts: Object,
});

const confirm = useConfirm();

// --- LISTADO: búsqueda, orden, paginación y filtros (todo vive en la URL) ---
const {
    search,
    filterValues,
    sortField,
    sortOrderNumber,
    sortValue,
    activeFilterCount,
    onSort,
    onPage,
    setFilter,
    resetAll,
} = useTableQuery({
    routeName: 'online-store.orders.index',
    filters: props.filters,
    defaults: { status: '' },
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const sortOptions = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Más antiguos', value: 'created_at:asc' },
    { label: 'Total mayor', value: 'total:desc' },
    { label: 'Total menor', value: 'total:asc' },
    { label: 'Cliente (A-Z)', value: 'customer_name:asc' },
    { label: 'Pedido # ascendente', value: 'order_number:asc' },
];

const statusLabelMap = {
    pending: 'Pendiente',
    reviewed: 'En revisión',
    in_preparation: 'En preparación',
    ready: 'Listo',
    delivered: 'Entregado',
    cancelled: 'Cancelado',
};

const statusSeverityMap = {
    pending: 'warn',
    reviewed: 'info',
    in_preparation: 'info',
    ready: 'success',
    delivered: 'success',
    cancelled: 'danger',
};

// El contador de "Todas" es la suma de los pedidos de cada estatus.
const allCount = computed(() =>
    Object.values(props.counts ?? {}).reduce((total, value) => total + Number(value || 0), 0),
);

const statusTabs = computed(() => [
    { label: `Todas (${allCount.value})`, value: '' },
    ...(props.statuses ?? []).map((status) => ({
        label: `${statusLabelMap[status] ?? status} (${props.counts?.[status] ?? 0})`,
        value: status,
    })),
]);

// --- HELPERS DE FORMATO ---
const formatCurrency = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value || 0);

const formatDateTime = (dateString) => {
    if (!dateString) return '--';
    return new Date(dateString).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
};

const deliveryLabel = (type) => (type === 'pickup' ? 'Recoger' : 'Envío');

// Punto de telemetría del estatus para las tarjetas móviles.
const statusDotClass = (status) => {
    const map = {
        pending: 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.8)]',
        reviewed: 'bg-sky-500 shadow-[0_0_8px_rgba(14,165,233,0.8)]',
        in_preparation: 'bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.8)]',
        ready: 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.8)]',
        delivered: 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.8)]',
        cancelled: 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.8)]',
    };
    return map[status] || 'bg-gray-400';
};

// --- NAVEGACIÓN ---
const openOrder = (order) => router.get(route('online-store.orders.show', order.id));

const onRowClick = (event) => {
    const target = event.originalEvent.target;

    // Evita navegar cuando se interactúa con los botones de la fila.
    if (target.closest('button') || target.closest('.p-button') || target.closest('a')) {
        return;
    }

    openOrder(event.data);
};

// --- ACCIONES ---
const confirmDeleteOrder = (order) => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar el pedido #${order.formatted_order_number}? Esta acción no se puede deshacer y repondrá el stock de sus productos.`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('online-store.orders.destroy', order.id), { preserveScroll: true });
        },
    });
};
</script>
<template>
    <AppLayout title="Pedidos">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Pedidos" />

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por pedido, cliente o teléfono..."
                :tabs="statusTabs"
                :active-tab="filterValues.status"
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                @update:sort-value="sortValue = $event"
                :show-filters="false"
                @update:active-tab="setFilter('status', $event)"
            />

            <!-- Tabla de pedidos (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="orders.data"
                    lazy
                    paginator
                    :totalRecords="orders.total"
                    :rows="orders.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 60rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} pedidos"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                    @row-click="onRowClick"
                >
                    <Column field="order_number" header="Pedido" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(data.status)"></span>
                                <span class="font-mono text-xs font-bold text-gray-700 dark:text-gray-300 truncate">
                                    #{{ data.formatted_order_number }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="customer_name" header="Cliente" sortable style="min-width: 15rem">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.customer_name }}</span>
                                <span class="text-2xs uppercase tracking-widest text-gray-500 truncate">
                                    {{ data.customer_phone || 'Sin teléfono' }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="total" header="Total" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white">{{ formatCurrency(data.total) }}</span>
                        </template>
                    </Column>

                    <Column field="delivery_type" header="Tipo" style="min-width: 8rem">
                        <template #body="{ data }">
                            <Tag :value="deliveryLabel(data.delivery_type)"
                                :severity="data.delivery_type === 'pickup' ? 'info' : 'warn'" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column field="status" header="Estado" style="min-width: 9rem">
                        <template #body="{ data }">
                            <Tag :value="statusLabelMap[data.status]" :severity="statusSeverityMap[data.status]" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column field="created_at" header="Fecha" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ formatDateTime(data.created_at) }}</span>
                        </template>
                    </Column>

                    <Column headerStyle="width: 9rem; text-align: center">
                        <template #body="{ data }">
                            <div class="flex items-center justify-center gap-1" @click.stop>
                                <Button icon="pi pi-eye" text rounded class="!w-8 !h-8"
                                    v-tooltip.top="'Ver detalle'" @click="openOrder(data)" />
                                <Button icon="pi pi-trash" text rounded severity="danger" class="!w-8 !h-8"
                                    v-tooltip.top="'Eliminar pedido'" @click="confirmDeleteOrder(data)" />
                            </div>
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-shopping-bag" message="No hay pedidos que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>
            <!-- Tarjetas de pedidos (móvil) -->
            <TableCardList
                :items="orders.data"
                :paginator="orders"
                empty-icon="pi pi-shopping-bag"
                empty-message="No hay pedidos que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: order }">
                    <div @click="openOrder(order)">
                        <div class="flex items-start justify-between gap-2 min-w-0">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(order.status)"></span>
                                    <span class="font-mono text-xs font-bold text-gray-500 dark:text-gray-400 truncate">#{{ order.formatted_order_number }}</span>
                                    <Tag :value="deliveryLabel(order.delivery_type)"
                                        :severity="order.delivery_type === 'pickup' ? 'info' : 'warn'"
                                        class="shrink-0" :pt="tagPt" />
                                </div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0 mt-1">
                                    {{ order.customer_name }}
                                </p>
                                <p class="text-2xs uppercase tracking-widest text-gray-500 truncate m-0 mt-0.5">
                                    <i class="pi pi-phone !text-3xs mr-1"></i>{{ order.customer_phone || 'Sin teléfono' }}
                                </p>
                            </div>
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Total</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(order.total) }}</span>
                            </div>
                            <Tag :value="statusLabelMap[order.status]" :severity="statusSeverityMap[order.status]" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span class="flex items-center gap-1">
                                <i class="pi pi-calendar !text-2xs"></i>{{ formatDateTime(order.created_at) }}
                            </span>
                            <span class="flex items-center gap-1">
                                <i class="pi pi-box !text-2xs"></i>{{ order.items?.length || 0 }} artículo(s)
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1" @click.stop>
                            <Button icon="pi pi-eye" text rounded class="!w-9 !h-9"
                                v-tooltip.top="'Ver detalle'" @click="openOrder(order)" />
                            <Button icon="pi pi-trash" text rounded severity="danger" class="!w-9 !h-9"
                                v-tooltip.top="'Eliminar pedido'" @click="confirmDeleteOrder(order)" />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-shopping-bag" message="No hay pedidos que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>
        </div>
    </AppLayout>
</template>
