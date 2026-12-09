<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, menuPt, tagPt } from '@/Components/Tables/pt';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    sessions: Object,
    filters: Object,
    sessionCounts: { type: Object, default: () => ({ all: 0, shortage: 0, surplus: 0, balanced: 0 }) },
});

// --- LISTADO: búsqueda, orden, paginación y filtro rápido (todo vive en la URL) ---
const {
    search,
    filterValues,
    sortField,
    sortOrderNumber,
    sortValue,
    onSort,
    onPage,
    setFilter,
    resetAll,
} = useTableQuery({
    routeName: 'cash-register-sessions.index',
    filters: props.filters,
    defaults: { difference: 'all' },
    defaultSortField: 'closed_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const differenceTabs = computed(() => [
    { label: `Todos (${props.sessionCounts.all ?? 0})`, value: 'all' },
    { label: `Faltantes (${props.sessionCounts.shortage ?? 0})`, value: 'shortage' },
    { label: `Sobrantes (${props.sessionCounts.surplus ?? 0})`, value: 'surplus' },
    { label: `Cuadradas (${props.sessionCounts.balanced ?? 0})`, value: 'balanced' },
]);

const sortOptions = [
    { label: 'Más recientes', value: 'closed_at:desc' },
    { label: 'Más antiguos', value: 'closed_at:asc' },
    { label: 'Mayor diferencia', value: 'cash_difference:desc' },
    { label: 'Menor diferencia', value: 'cash_difference:asc' },
    { label: 'Mayor dinero en caja', value: 'calculated_cash_total:desc' },
];

// --- ACCIONES ---
const menu = ref();
const selectedSessionForMenu = ref(null);

const menuItems = computed(() => [
    {
        label: 'Ver detalles',
        icon: 'pi pi-eye',
        command: () => { if (selectedSessionForMenu.value) openSession(selectedSessionForMenu.value); },
    },
    {
        label: 'Imprimir reporte',
        icon: 'pi pi-print',
        command: () => { if (selectedSessionForMenu.value) printSession(selectedSessionForMenu.value); },
    },
]);

const toggleMenu = (event, data) => {
    selectedSessionForMenu.value = data;
    menu.value.toggle(event);
};

const openSession = (session) => router.get(route('cash-register-sessions.show', session.id));
const printSession = (session) => window.open(route('cash-register-sessions.print', session.id), '_blank');

const onRowClick = (event) => {
    const target = event.originalEvent.target;
    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox')) {
        return;
    }

    openSession(event.data);
};

// --- FORMATO ---
const formatCurrency = (value) => {
    const num = Number(value);
    if (isNaN(num)) return '$0.00';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num);
};

const formatDate = (dateString) => {
    if (!dateString) return '--';
    const date = new Date(dateString);
    return date.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
};

// Desglose del "dinero en caja esperado": efectivo ingresado − efectivo retirado de caja
const getCashReceived = (data) => (parseFloat(data.total_cash_sales) || 0) + (parseFloat(data.total_inflows) || 0);
const getCashWithdrawn = (data) => parseFloat(data.total_outflows) || 0;

const differenceMeta = (session) => {
    const difference = Number(session.cash_difference) || 0;

    if (difference < 0) return { label: 'Faltante', severity: 'danger' };
    if (difference > 0) return { label: 'Sobrante', severity: 'success' };

    return { label: 'Cuadrada', severity: 'secondary' };
};

const differenceClass = (difference) => {
    const value = Number(difference) || 0;
    if (value < 0) return 'text-red-500';
    if (value > 0) return 'text-green-500';
    return 'text-gray-500';
};
</script>

<template>
    <AppLayout title="Historial de cortes de caja">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Historial de cortes de caja" />

            <TableToolbar v-model:search="search" placeholder="Buscar por cajero o caja..."
                :tabs="differenceTabs" :active-tab="filterValues.difference" :show-filters="false"
                :sort-options="sortOptions" :sort-value="sortValue"
                @update:active-tab="setFilter('difference', $event)" @update:sort-value="sortValue = $event" />

            <!-- Tabla de cortes (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable :value="sessions.data" lazy paginator :totalRecords="sessions.total"
                    :rows="sessions.per_page" :rowsPerPageOptions="[20, 50, 100]"
                    :sortField="sortField" :sortOrder="sortOrderNumber" dataKey="id" removableSort rowHover
                    class="cursor-pointer" tableStyle="min-width: 60rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} cortes"
                    :pt="dataTablePt" @page="onPage" @sort="onSort" @row-click="onRowClick">
                    <Column field="id" header="Folio" sortable style="min-width: 6rem">
                        <template #body="{ data }">
                            <span class="font-mono font-bold text-gray-900 dark:text-gray-300">#{{ data.id }}</span>
                        </template>
                    </Column>

                    <Column field="cash_register.name" header="Caja" sortable style="min-width: 13rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="w-7 h-7 shrink-0 rounded-full bg-accent-blue-soft text-accent-blue-strong flex items-center justify-center">
                                    <i class="pi pi-desktop !text-2xs"></i>
                                </div>
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.cash_register?.name || 'N/A' }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column field="closed_at" header="Fecha de cierre" sortable style="min-width: 12rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400 flex items-center gap-1.5 whitespace-nowrap">
                                <i class="pi pi-calendar-times !text-2xs"></i> {{ formatDate(data.closed_at) }}
                            </span>
                        </template>
                    </Column>

                    <Column field="opener.name" header="Operador" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                <i class="pi pi-user !text-2xs"></i> {{ data.opener?.name || 'N/A' }}
                            </span>
                        </template>
                    </Column>

                    <Column field="opening_cash_balance" header="Fondo inicial" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-mono text-sm text-gray-600 dark:text-gray-400">{{ formatCurrency(data.opening_cash_balance) }}</span>
                        </template>
                    </Column>


                    <Column field="calculated_cash_total" header="Dinero en caja esperado" sortable style="min-width: 15rem">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-1">
                                <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white leading-tight m-0">
                                    {{ formatCurrency(data.calculated_cash_total) }}
                                </span>
                                <div v-tooltip.bottom="'Fondo inicial + efectivo ingresado - efectivo retirado de caja'"
                                    class="flex items-center gap-1.5 text-3xs font-mono whitespace-nowrap cursor-help">
                                    <span class="text-green-500 font-semibold">Ingresos +{{ formatCurrency(getCashReceived(data)) }}</span>
                                    <span class="text-gray-400">·</span>
                                    <span class="text-red-500 font-semibold">Retiros -{{ formatCurrency(getCashWithdrawn(data)) }}</span>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column field="cash_difference" header="Diferencia" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold text-sm" :class="differenceClass(data.cash_difference)">
                                    {{ Number(data.cash_difference) > 0 ? '+' : '' }}{{ formatCurrency(data.cash_difference) }}
                                </span>
                                <i v-if="Number(data.cash_difference) !== 0" class="pi !text-2xs"
                                    :class="Number(data.cash_difference) < 0 ? 'pi-arrow-down text-red-500' : 'pi-arrow-up text-green-500'"></i>
                            </div>
                        </template>
                    </Column>

                    <Column headerStyle="width: 5rem; text-align: center">
                        <template #body="{ data }">
                            <Button @click.stop="toggleMenu($event, data)" icon="pi pi-ellipsis-v" text rounded
                                class="!w-8 !h-8" aria-haspopup="true" aria-controls="session-overlay-menu"
                                v-tooltip.top="'Más acciones'" />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-calculator"
                            message="No hay cortes de caja que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>


            <!-- Tarjetas de cortes (móvil) -->
            <TableCardList :items="sessions.data" :paginator="sessions" :rowsPerPageOptions="[20, 50, 100]"
                empty-icon="pi pi-calculator"
                empty-message="No hay cortes de caja que coincidan con la búsqueda actual."
                @page="onPage">
                <template #item="{ item }">
                    <div class="cursor-pointer" @click="openSession(item)">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-0.5">Corte</p>
                                <p class="font-mono font-bold text-gray-900 dark:text-white m-0">#{{ item.id }}</p>
                            </div>
                            <Tag :value="differenceMeta(item).label" :severity="differenceMeta(item).severity"
                                :pt="tagPt" class="shrink-0" />
                        </div>

                        <div class="mt-3 flex flex-col gap-1.5">
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-desktop !text-2xs"></i>{{ item.cash_register?.name || 'N/A' }}
                            </span>
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-user !text-2xs"></i>{{ item.opener?.name || 'N/A' }}
                            </span>
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-calendar-times !text-2xs"></i>{{ formatDate(item.closed_at) }}
                            </span>
                        </div>

                        <div class="mt-3 rounded-xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] p-3">
                            <div class="flex items-end justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Dinero esperado</p>
                                    <p class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0 leading-tight">
                                        {{ formatCurrency(item.calculated_cash_total) }}
                                    </p>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Diferencia</p>
                                    <p class="text-sm font-mono font-bold m-0" :class="differenceClass(item.cash_difference)">
                                        {{ Number(item.cash_difference) > 0 ? '+' : '' }}{{ formatCurrency(item.cash_difference) }}
                                    </p>
                                </div>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-3xs font-mono">
                                <span class="text-green-500 font-semibold">+{{ formatCurrency(getCashReceived(item)) }}</span>
                                <span class="text-gray-400">·</span>
                                <span class="text-red-500 font-semibold">-{{ formatCurrency(getCashWithdrawn(item)) }}</span>
                                <span class="text-gray-400">· fondo {{ formatCurrency(item.opening_cash_balance) }}</span>
                            </div>
                        </div>


                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1"
                            @click.stop>
                            <Button icon="pi pi-print" text rounded class="!w-9 !h-9"
                                v-tooltip.top="'Imprimir reporte'" @click="printSession(item)" />
                            <Button icon="pi pi-eye" text rounded class="!w-9 !h-9"
                                v-tooltip.top="'Ver detalles'" @click="openSession(item)" />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-calculator"
                        message="No hay cortes de caja que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="menu" id="session-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>
    </AppLayout>
</template>

