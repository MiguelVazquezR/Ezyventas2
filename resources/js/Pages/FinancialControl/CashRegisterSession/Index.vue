<script setup>
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    sessions: Object,
    filters: Object,
});

const searchTerm = ref(props.filters.search || '');

const mobileSort = ref(`${props.filters.sortField || 'closed_at'}:${props.filters.sortOrder || 'desc'}`);

const MOBILE_SORT_OPTIONS = [
    { label: 'Más recientes', value: 'closed_at:desc' },
    { label: 'Más antiguos', value: 'closed_at:asc' },
    { label: 'Mayor diferencia', value: 'cash_difference:desc' },
    { label: 'Menor diferencia', value: 'cash_difference:asc' },
    { label: 'Mayor dinero en caja', value: 'calculated_cash_total:desc' },
];

const menu = ref();
const selectedSessionForMenu = ref(null);
const menuItems = ref([
    { label: 'Ver detalles', icon: 'pi pi-eye', command: () => router.get(route('cash-register-sessions.show', selectedSessionForMenu.value.id)) },
    { label: 'Imprimir reporte', icon: 'pi pi-print', command: () => window.open(route('cash-register-sessions.print', selectedSessionForMenu.value.id), '_blank') },
]);

const toggleMenu = (event, data) => {
    selectedSessionForMenu.value = data;
    menu.value.toggle(event);
};

const fetchData = (options = {}) => {
    const queryParams = {
        page: options.page || 1,
        rows: options.rows || props.sessions.per_page,
        sortField: options.sortField || props.filters.sortField,
        sortOrder: options.sortOrder === 1 ? 'asc'
            : (options.sortOrder === -1 ? 'desc' : (options.sortOrder || props.filters.sortOrder)),
        search: searchTerm.value,
    };
    router.get(route('cash-register-sessions.index'), queryParams, { preserveState: true, replace: true });
};

const onPage = (event) => fetchData({ page: event.page + 1, rows: event.rows });
const onSort = (event) => fetchData({ page: 1, sortField: event.sortField, sortOrder: event.sortOrder });
watch(searchTerm, () => fetchData({ page: 1 }));
watch(mobileSort, (value) => {
    const [sortField, sortOrder] = value.split(':');
    fetchData({ page: 1, sortField, sortOrder });
});

const openSession = (session) => router.get(route('cash-register-sessions.show', session.id));
const printSession = (session) => window.open(route('cash-register-sessions.print', session.id), '_blank');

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

const onRowClick = (event) => {
    const target = event.originalEvent.target;
    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox')) {
        return;
    }
    router.get(route('cash-register-sessions.show', event.data.id));
};

const differenceMeta = (session) => {
    const difference = Number(session.cash_difference) || 0;

    if (difference < 0) return { label: 'Faltante', severity: 'danger' };
    if (difference > 0) return { label: 'Sobrante', severity: 'success' };

    return { label: 'Cuadrada', severity: 'secondary' };
};

// --- TESLA UI PASS-THROUGH (PT) CONFIGURATIONS ---
const menuPt = {
    root: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-2xl !p-2 !shadow-2xl' },
    content: { class: 'dark:hover:!bg-[#1a1a1a] !rounded-xl !transition-colors' },
    label: { class: 'text-sm font-medium text-gray-900 dark:!text-gray-200' },
    icon: { class: 'dark:!text-gray-400 !text-sm mr-3' }
};

const dataTablePt = {
    root: { class: 'border border-gray-100 dark:border-[#3a3a3a] rounded-2xl overflow-hidden' },
    headerRow: { class: 'bg-gray-50 dark:bg-[#1a1a1a]' },
    headerCell: { class: 'bg-transparent text-[10px] uppercase tracking-widest text-gray-500 font-bold py-4 px-4 border-b border-gray-100 dark:border-[#3a3a3a]' },
    bodyRow: { class: 'dark:bg-[#232323] hover:bg-gray-50 dark:hover:bg-[#1a1a1a] transition-colors text-sm text-gray-700 dark:text-gray-300 group' },
    bodyCell: { class: 'py-4 px-4 border-b border-gray-50 dark:border-[#2a2a2a]' },
    paginator: { root: { class: 'dark:bg-[#1a1a1a] border-t border-gray-100 dark:border-[#3a3a3a] p-3' } }
};

const inputPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-2 !text-sm w-full' }
};

const selectPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !text-sm w-full' },
    label: { class: '!text-sm !text-gray-700 dark:!text-gray-300 !py-2' },
    dropdown: { class: '!text-gray-400 !text-sm' },
    panel: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-2xl !p-2' },
    option: { class: '!rounded-xl !text-sm' }
};

const tagPt = {
    root: { class: '!rounded-full !px-3 !py-1 !text-[10px] !uppercase !tracking-widest !font-bold' }
};
</script>

<template>
    <Head title="Historial de cortes de caja" />
    <AppLayout>
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4 md:space-y-6">
            <div class="md:bg-white md:dark:bg-[#232323] md:p-6 lg:p-8 md:rounded-3xl md:border md:border-gray-100 md:dark:border-[#3a3a3a]">

                <!-- Encabezado -->
                <div>
                    <h1 class="text-2xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">Historial de cortes de caja</h1>
                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.8)] animate-pulse shrink-0"></span>
                        {{ sessions.total }} cortes · Arqueos y cierres operativos
                    </p>
                </div>

                <!-- Búsqueda y orden -->
                <div class="mt-4 md:mt-6 flex flex-col md:flex-row gap-3 items-center justify-between bg-gray-50 dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a]">
                    <div class="w-full md:w-1/2 lg:w-1/3">
                        <IconField iconPosition="left" class="w-full">
                            <InputIcon class="pi pi-search !text-sm text-gray-400 dark:text-gray-500"></InputIcon>
                            <InputText v-model="searchTerm" placeholder="Buscar por cajero o caja..." :pt="inputPt" class="!pl-10" />
                        </IconField>
                    </div>
                    <Select v-model="mobileSort" :options="MOBILE_SORT_OPTIONS" optionLabel="label" optionValue="value"
                        class="w-full md:hidden" :pt="selectPt" v-tooltip.top="'Ordenar cortes'" />
                </div>

                <!-- Tarjetas (móvil) -->
                <div class="md:hidden mt-4 space-y-3">
                    <article v-for="session in sessions.data" :key="session.id"
                        class="rounded-2xl border border-gray-100 dark:border-[#2a2a2a] bg-white dark:bg-[#1a1a1a] p-4 cursor-pointer transition active:scale-[0.995]"
                        @click="openSession(session)">

                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[10px] uppercase tracking-widest font-bold text-gray-400 m-0 mb-0.5">Corte</p>
                                <p class="font-mono font-bold text-gray-900 dark:text-white m-0">#{{ session.id }}</p>
                            </div>
                            <Tag :value="differenceMeta(session).label" :severity="differenceMeta(session).severity" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-col gap-1.5">
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-desktop !text-[10px]"></i>{{ session.cash_register?.name || 'N/A' }}
                            </span>
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-user !text-[10px]"></i>{{ session.opener?.name || 'N/A' }}
                            </span>
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-calendar-times !text-[10px]"></i>{{ formatDate(session.closed_at) }}
                            </span>
                        </div>

                        <div class="mt-3 rounded-xl bg-gray-50 dark:bg-[#232323] border border-gray-100 dark:border-[#2a2a2a] p-3">
                            <div class="flex items-end justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-400 m-0">Dinero esperado</p>
                                    <p class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0 leading-tight">{{ formatCurrency(session.calculated_cash_total) }}</p>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-400 m-0">Diferencia</p>
                                    <p class="text-sm font-mono font-bold m-0"
                                        :class="session.cash_difference < 0 ? 'text-red-500' : (session.cash_difference > 0 ? 'text-green-500' : 'text-gray-400')">
                                        {{ session.cash_difference > 0 ? '+' : '' }}{{ formatCurrency(session.cash_difference) }}
                                    </p>
                                </div>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[9px] font-mono">
                                <span class="text-green-500 font-semibold">+{{ formatCurrency(getCashReceived(session)) }}</span>
                                <span class="text-gray-300 dark:text-gray-600">·</span>
                                <span class="text-red-500 font-semibold">-{{ formatCurrency(getCashWithdrawn(session)) }}</span>
                                <span class="text-gray-400">· fondo {{ formatCurrency(session.opening_cash_balance) }}</span>
                            </div>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#2a2a2a] flex items-center justify-end gap-1">
                            <Button icon="pi pi-print" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!text-primary-500"
                                v-tooltip.top="'Imprimir reporte'" @click.stop="printSession(session)" />
                            <Button icon="pi pi-eye" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!text-blue-500"
                                v-tooltip.top="'Ver detalles'" @click.stop="openSession(session)" />
                        </div>
                    </article>

                    <div v-if="!sessions.data.length"
                        class="rounded-2xl border border-dashed border-gray-200 dark:border-[#2a2a2a] bg-white dark:bg-[#1a1a1a] py-12 text-center">
                        <i class="pi pi-calculator !text-2xl text-gray-300 dark:text-gray-600"></i>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-3">Sin resultados</p>
                        <p class="text-xs text-gray-400 mt-1 px-6">No hay cortes de caja que coincidan con la búsqueda actual.</p>
                    </div>

                    <Paginator v-if="sessions.data.length" :rows="sessions.per_page" :totalRecords="sessions.total"
                        :first="(sessions.current_page - 1) * sessions.per_page" class="mt-2"
                        :pt="{ root: { class: '!bg-transparent !border-0 !p-0' } }" @page="onPage" />
                </div>

                <!-- Tabla (escritorio) -->
                <div class="hidden md:block mt-4 md:mt-6">
                    <DataTable :value="sessions.data" lazy paginator
                        :totalRecords="sessions.total" :rows="sessions.per_page"
                        :rowsPerPageOptions="[20, 50, 100, 200]" dataKey="id" @page="onPage" @sort="onSort"
                        removableSort paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                        currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} cortes"
                        class="cursor-pointer" rowHover @row-click="onRowClick" :pt="dataTablePt">

                        <Column field="id" header="Folio" sortable>
                            <template #body="{ data }">
                                <span class="font-mono font-bold dark:text-gray-300">#{{ data.id }}</span>
                            </template>
                        </Column>

                        <Column field="cash_register.name" header="Caja" sortable>
                            <template #body="{ data }">
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center shrink-0 border border-blue-100 dark:border-blue-900/30">
                                        <i class="pi pi-desktop text-blue-500 !text-[10px]"></i>
                                    </div>
                                    <span class="font-medium text-gray-900 dark:text-gray-100 m-0">{{ data.cash_register?.name || 'N/A' }}</span>
                                </div>
                            </template>
                        </Column>

                        <Column field="closed_at" header="Fecha de cierre" sortable>
                            <template #body="{ data }">
                                <span class="text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                    <i class="pi pi-calendar-times !text-[10px]"></i> {{ formatDate(data.closed_at) }}
                                </span>
                            </template>
                        </Column>

                        <Column field="opener.name" header="Operador" sortable>
                            <template #body="{ data }">
                                <span class="text-gray-600 dark:text-gray-400">
                                    <i class="pi pi-user !text-[10px] mr-1"></i> {{ data.opener?.name || 'N/A' }}
                                </span>
                            </template>
                        </Column>

                        <Column field="opening_cash_balance" header="Fondo inicial" sortable>
                            <template #body="{ data }">
                                <span class="font-mono text-sm text-gray-600 dark:text-gray-400">{{ formatCurrency(data.opening_cash_balance) }}</span>
                            </template>
                        </Column>

                        <Column field="calculated_cash_total" header="Dinero en caja esperado" sortable>
                            <template #body="{ data }">
                                <div class="flex flex-col gap-1">
                                    <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white leading-tight m-0">{{ formatCurrency(data.calculated_cash_total) }}</span>
                                    <div v-tooltip.bottom="'Fondo inicial + efectivo ingresado - efectivo retirado de caja'"
                                        class="flex items-center gap-1.5 text-[9px] font-mono whitespace-nowrap cursor-help">
                                        <span class="text-green-500 font-semibold">Ingresos +{{ formatCurrency(getCashReceived(data)) }}</span>
                                        <span class="text-gray-300 dark:text-gray-600">·</span>
                                        <span class="text-red-500 font-semibold">Retiros -{{ formatCurrency(getCashWithdrawn(data)) }}</span>
                                    </div>
                                </div>
                            </template>
                        </Column>

                        <Column field="cash_difference" header="Diferencia" sortable>
                            <template #body="{ data }">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-bold text-sm" :class="data.cash_difference < 0 ? 'text-red-500' : (data.cash_difference > 0 ? 'text-green-500' : 'text-gray-400')">
                                        {{ data.cash_difference > 0 ? '+' : '' }}{{ formatCurrency(data.cash_difference) }}
                                    </span>
                                    <i v-if="data.cash_difference !== 0" class="pi !text-[10px]"
                                        :class="data.cash_difference < 0 ? 'pi-arrow-down text-red-500' : 'pi-arrow-up text-green-500'"></i>
                                </div>
                            </template>
                        </Column>

                        <Column headerStyle="width: 5rem; text-align: center">
                            <template #body="{ data }">
                                <Button @click.stop="toggleMenu($event, data)" icon="pi pi-ellipsis-v" text rounded
                                    class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors" aria-haspopup="true" aria-controls="overlay_menu" />
                            </template>
                        </Column>

                        <template #empty>
                            <div class="flex flex-col items-center justify-center text-center py-10">
                                <i class="pi pi-calculator !text-3xl text-gray-400 mb-3"></i>
                                <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                                <p class="text-xs text-gray-400 mt-1">No hay cortes de caja que coincidan con la búsqueda actual.</p>
                            </div>
                        </template>
                    </DataTable>
                </div>

                <Menu ref="menu" id="overlay_menu" :model="menuItems" :popup="true" :pt="menuPt" />
            </div>
        </div>
    </AppLayout>
</template>