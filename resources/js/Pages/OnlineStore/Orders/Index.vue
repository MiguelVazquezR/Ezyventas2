<script setup>
import { ref, watch, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AppLayout from '@/Layouts/AppLayout.vue';

const confirm = useConfirm();

const props = defineProps({
    orders: Object,
    filters: Object,
    statuses: Array,
    counts: Object,
});

// --- Estado ---
const activeStatus = ref(props.filters.status || '');
const searchTerm = ref(props.filters.search || '');

const totalPending = computed(() => props.counts?.pending || 0);

const formatCurrency = (num) => {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num || 0);
};

const formatDateTime = (dateString) => {
    if (!dateString) return 'N/A';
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
    return map[status] || 'bg-gray-400 shadow-[0_0_8px_rgba(156,163,175,0.6)]';
};

const openOrder = (order) => {
    router.get(route('online-store.orders.show', order.id));
};

const onRowClick = (event) => {
    const target = event.originalEvent.target;
    // Evita navegar cuando se interactúa con los botones de la fila.
    if (target.closest('button') || target.closest('.p-button') || target.closest('a')) {
        return;
    }

    openOrder(event.data);
};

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

// --- Filtros, orden y paginación ---
const fetchData = (options = {}) => {
    const sortOrder = options.sortOrder === 1 ? 'asc' : (options.sortOrder === -1 ? 'desc' : (props.filters.sortOrder || 'desc'));

    router.get(route('online-store.orders.index'), {
        status: activeStatus.value || undefined,
        search: searchTerm.value || undefined,
        sortField: options.sortField || props.filters.sortField || 'created_at',
        sortOrder,
        page: options.page || 1,
        rows: options.rows || props.orders.per_page,
    }, { preserveState: true, replace: true });
};

const onPage = (event) => fetchData({ page: event.page + 1, rows: event.rows });
const onSort = (event) => fetchData({ sortField: event.sortField, sortOrder: event.sortOrder });

const filterByStatus = (status) => {
    activeStatus.value = status;
    fetchData({ page: 1 });
};

watch(searchTerm, () => fetchData({ page: 1 }));

// --- Orden en móvil (la tabla se oculta en pantallas pequeñas) ---
const MOBILE_SORT_OPTIONS = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Más antiguos', value: 'created_at:asc' },
    { label: 'Total mayor', value: 'total:desc' },
    { label: 'Total menor', value: 'total:asc' },
    { label: 'Cliente (A-Z)', value: 'customer_name:asc' },
    { label: 'Pedido # ascendente', value: 'order_number:asc' },
];

const mobileSort = ref(`${props.filters.sortField || 'created_at'}:${props.filters.sortOrder || 'desc'}`);

watch(mobileSort, (value) => {
    if (!value) return;
    const [sortField, sortOrder] = value.split(':');
    fetchData({ page: 1, sortField, sortOrder: sortOrder === 'asc' ? 1 : -1 });
});

// Mantiene el selector sincronizado cuando se ordena desde la tabla de escritorio.
watch(() => [props.filters.sortField, props.filters.sortOrder], ([sortField, sortOrder]) => {
    const next = `${sortField || 'created_at'}:${sortOrder || 'desc'}`;
    if (MOBILE_SORT_OPTIONS.some((option) => option.value === next) && next !== mobileSort.value) {
        mobileSort.value = next;
    }
});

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
        }
    });
};

// --- TESLA UI PASS-THROUGH (PT) CONFIGURATIONS ---
const inputPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-2 !text-sm w-full' }
};

const tagPt = {
    root: { class: '!rounded-full !px-3 !py-1 !text-[10px] !uppercase !tracking-widest !font-bold' }
};

const selectPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !text-sm w-full' },
    label: { class: '!text-sm !text-gray-700 dark:!text-gray-300 !py-2' },
    dropdown: { class: '!text-gray-400 !text-sm' },
    panel: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-2xl !p-2' },
    item: { class: 'dark:!text-gray-300 !rounded-xl !text-sm' }
};

const dataTablePt = {
    root: { class: 'border border-gray-100 dark:border-[#3a3a3a] rounded-2xl overflow-hidden' },
    headerRow: { class: 'bg-gray-50 dark:bg-[#1a1a1a]' },
    headerCell: { class: 'bg-transparent text-[10px] uppercase tracking-widest text-gray-500 font-bold py-4 px-4 border-b border-gray-100 dark:border-[#3a3a3a]' },
    bodyRow: { class: 'dark:bg-[#232323] hover:bg-gray-50 dark:hover:bg-[#1a1a1a] transition-colors text-sm text-gray-700 dark:text-gray-300' },
    bodyCell: { class: 'py-4 px-4 border-b border-gray-50 dark:border-[#2a2a2a]' },
    paginator: { root: { class: 'dark:bg-[#1a1a1a] border-t border-gray-100 dark:border-[#3a3a3a] p-3' } }
};
</script>

<template>
    <Head title="Pedidos" />
    <AppLayout>
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4 md:space-y-6">

            <div class="md:bg-white md:dark:bg-[#232323] md:p-6 lg:p-8 md:rounded-3xl md:border md:border-gray-100 md:dark:border-[#3a3a3a]">

                <!-- Header con Título -->
                <div class="mb-4 md:mb-8">
                    <h1 class="text-2xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">Pedidos</h1>
                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                        <span v-if="totalPending > 0" class="w-1.5 h-1.5 rounded-full bg-orange-500 shadow-[0_0_8px_rgba(249,115,22,0.8)] animate-pulse shrink-0"></span>
                        {{ orders.total }} pedidos · {{ totalPending > 0 ? `${totalPending} pendiente(s) por atender` : 'Gestiona los pedidos de tu tienda' }}
                    </p>
                </div>

                <!-- Estatus -->
                <div class="flex gap-2 mb-4 md:mb-6 overflow-x-auto pb-1 md:flex-wrap md:overflow-visible md:pb-0">
                    <Button label="Todas" :severity="!activeStatus ? 'primary' : 'secondary'" :outlined="!!activeStatus"
                        size="small" class="!rounded-full !text-[10px] !uppercase !tracking-widest !font-bold shrink-0"
                        @click="filterByStatus('')" />
                    <Button v-for="status in statuses" :key="status"
                        :label="`${statusLabelMap[status]} (${counts?.[status] || 0})`"
                        :severity="activeStatus === status ? 'primary' : 'secondary'" :outlined="activeStatus !== status"
                        size="small" class="!rounded-full !text-[10px] !uppercase !tracking-widest !font-bold shrink-0"
                        @click="filterByStatus(status)" />
                </div>

                <!-- Barra de Búsqueda y Orden -->
                <div class="flex flex-col md:flex-row gap-3 md:gap-4 items-center justify-between bg-gray-50 dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] mb-4 md:mb-6">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full md:flex md:items-center md:w-full">
                        <IconField iconPosition="left" class="w-full sm:col-span-2 md:flex-1">
                            <InputIcon class="pi pi-search !text-sm text-gray-400 dark:text-gray-500"></InputIcon>
                            <InputText v-model="searchTerm" placeholder="Buscar por pedido, cliente o teléfono..." :pt="inputPt" class="!pl-10" />
                        </IconField>
                        <Select v-model="mobileSort" :options="MOBILE_SORT_OPTIONS" optionLabel="label"
                            optionValue="value" class="w-full md:hidden" :pt="selectPt"
                            v-tooltip.top="'Ordenar pedidos'" />
                    </div>
                </div>

                <!-- Tarjetas de pedidos (móvil) -->
                <div class="md:hidden space-y-3">
                    <div v-for="order in orders.data" :key="order.id"
                        class="bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a] p-4 transition-colors active:bg-gray-50 dark:active:bg-[#1a1a1a]"
                        @click="openOrder(order)">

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
                                <p class="text-[10px] uppercase tracking-widest text-gray-500 truncate m-0 mt-0.5">
                                    <i class="pi pi-phone !text-[9px] mr-1"></i>{{ order.customer_phone || 'Sin teléfono' }}
                                </p>
                            </div>
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-[10px] uppercase tracking-widest font-bold text-gray-500">Total</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(order.total) }}</span>
                            </div>
                            <Tag :value="statusLabelMap[order.status]" :severity="statusSeverityMap[order.status]" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-gray-500 dark:text-gray-400">
                            <span class="flex items-center gap-1">
                                <i class="pi pi-calendar !text-[10px]"></i>{{ formatDateTime(order.created_at) }}
                            </span>
                            <span class="flex items-center gap-1">
                                <i class="pi pi-box !text-[10px]"></i>{{ order.items?.length || 0 }} artículo(s)
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#2a2a2a] flex items-center justify-end gap-1">
                            <Button icon="pi pi-eye" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Ver detalle'" @click.stop="openOrder(order)" />
                            <Button icon="pi pi-trash" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!text-red-500 hover:!bg-red-50 dark:hover:!bg-red-500/10 !transition-colors"
                                v-tooltip.top="'Eliminar pedido'" @click.stop="confirmDeleteOrder(order)" />
                        </div>
                    </div>

                    <div v-if="!orders.data.length"
                        class="flex flex-col items-center justify-center text-center py-12 bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a]">
                        <i class="pi pi-shopping-bag !text-3xl text-gray-400 mb-3"></i>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                        <p class="text-xs text-gray-400 mt-1">No hay pedidos que coincidan con la búsqueda actual.</p>
                    </div>

                    <Paginator v-if="orders.data.length" :rows="orders.per_page" :totalRecords="orders.total"
                        :rowsPerPageOptions="[20, 50, 100, 200]"
                        :first="(orders.current_page - 1) * orders.per_page" @page="onPage"
                        template="FirstPageLink PrevPageLink CurrentPageReport NextPageLink LastPageLink"
                        currentPageReportTemplate="{first}-{last} de {totalRecords}"
                        class="!bg-transparent !border-0 !p-0" />
                </div>
                <!-- Tabla de pedidos (escritorio) -->
                <div class="hidden md:block">
                    <DataTable :value="orders.data" lazy paginator
                        :totalRecords="orders.total" :rows="orders.per_page" :rowsPerPageOptions="[20, 50, 100, 200]"
                        dataKey="id" @page="onPage" @sort="onSort" tableStyle="min-width: 60rem"
                        paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                        currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} pedidos"
                        rowHover @row-click="onRowClick" class="cursor-pointer" :pt="dataTablePt">

                        <Column field="order_number" header="Pedido #" sortable style="width: 8rem">
                            <template #body="{ data }">
                                <span class="font-mono font-bold text-primary-600 dark:text-primary-400">{{ data.formatted_order_number }}</span>
                            </template>
                        </Column>

                        <Column field="customer_name" header="Cliente" sortable>
                            <template #body="{ data }">
                                <div>
                                    <p class="font-medium text-sm m-0">{{ data.customer_name }}</p>
                                    <p class="text-xs text-gray-400 m-0">{{ data.customer_phone }}</p>
                                </div>
                            </template>
                        </Column>

                        <Column field="total" header="Total" sortable style="width: 9rem">
                            <template #body="{ data }">
                                <span class="font-mono text-sm font-semibold">{{ formatCurrency(data.total) }}</span>
                            </template>
                        </Column>

                        <Column field="delivery_type" header="Tipo" style="width: 8rem">
                            <template #body="{ data }">
                                <Tag :value="deliveryLabel(data.delivery_type)"
                                    :severity="data.delivery_type === 'pickup' ? 'info' : 'warn'" :pt="tagPt" />
                            </template>
                        </Column>

                        <Column field="status" header="Estado" style="width: 9rem">
                            <template #body="{ data }">
                                <Tag :value="statusLabelMap[data.status]" :severity="statusSeverityMap[data.status]" :pt="tagPt" />
                            </template>
                        </Column>

                        <Column field="created_at" header="Fecha" sortable style="width: 11rem">
                            <template #body="{ data }">
                                <span class="text-xs text-gray-500">{{ formatDateTime(data.created_at) }}</span>
                            </template>
                        </Column>

                        <Column header="" style="width: 60px">
                            <template #body="{ data }">
                                <Button icon="pi pi-trash" severity="danger" text rounded size="small"
                                    class="!text-sm hover:!bg-red-50 dark:hover:!bg-red-500/10"
                                    :aria-label="`Eliminar pedido #${data.formatted_order_number}`"
                                    @click.stop="confirmDeleteOrder(data)" />
                            </template>
                        </Column>

                        <template #empty>
                            <div class="text-center py-10">
                                <i class="pi pi-shopping-bag !text-3xl text-gray-400 mb-3 block"></i>
                                <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                                <p class="text-xs text-gray-400 mt-1">No se ha encontrado ningún pedido.</p>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

