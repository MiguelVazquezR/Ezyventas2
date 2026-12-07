<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import ImportServiceOrdersModal from './Partials/ImportServiceOrdersModal.vue';
import ServiceOrderDrawerDetail from './Partials/ServiceOrderDrawerDetail.vue';
import PrintModal from '@/Components/PrintModal.vue';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, drawerPt, menuPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    serviceOrders: Object,
    filters: Object,
    availableTemplates: Array,
    statusCounts: { type: Object, default: () => ({}) },
});

const page = usePage();
const confirm = useConfirm();
const { hasPermission } = usePermissions();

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
    routeName: 'service-orders.index',
    filters: props.filters,
    defaults: { status: 'all' },
    defaultSortField: 'received_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

// Etiquetas cortas en plural para las pastillas de estatus.
const STATUS_LABELS = {
    pendiente: 'Recibidos',
    en_progreso: 'En reparación',
    esperando_refaccion: 'Esperando refacciones',
    terminado: 'Listos para entregar',
    entregado: 'Entregados',
    cancelado: 'Cancelados',
};

const statusTabs = computed(() => [
    { label: `Todas (${props.statusCounts.all ?? 0})`, value: 'all' },
    ...Object.entries(STATUS_LABELS).map(([value, label]) => ({
        label: `${label} (${props.statusCounts[value] ?? 0})`,
        value,
    })),
]);

const sortOptions = [
    { label: 'Recepción más reciente', value: 'received_at:desc' },
    { label: 'Recepción más antigua', value: 'received_at:asc' },
    { label: 'Promesa más próxima', value: 'promised_at:asc' },
    { label: 'Total mayor', value: 'final_total:desc' },
    { label: 'Folio (A-Z)', value: 'folio:asc' },
];

// --- ESTADO DE SELECCIÓN, MENÚS Y MODALES ---
const selectedOrders = ref([]);
const showImportModal = ref(false);

const isDrawerVisible = ref(false);
const drawerOrder = ref(null);

const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

const headerMenu = ref();
const toggleHeaderMenu = (event) => headerMenu.value.toggle(event);

const toolbarMenuItems = computed(() => [
    {
        label: 'Importar órdenes',
        icon: 'pi pi-upload',
        command: () => { showImportModal.value = true; },
    },
    {
        label: 'Exportar órdenes',
        icon: 'pi pi-download',
        command: () => { window.location.href = route('import-export.service-orders.export'); },
    },
]);

const menu = ref();
const selectedOrderForMenu = ref(null);

const openPrintModal = (serviceOrder) => {
    if (!serviceOrder) return;

    printDataSource.value = { type: 'service_order', id: serviceOrder.id };
    isPrintModalVisible.value = true;
};

// --- ESCÁNER DE FOLIOS POR CÁMARA (sólo en la vista móvil) ---
// En el teléfono no hay lector físico: la cámara lee el folio impreso de la orden
// y lo escribe en el buscador, que es el que filtra la lista.
const isScannerVisible = ref(false);

const handleScannedCode = (code) => {
    isScannerVisible.value = false;

    const cleanCode = String(code ?? '').trim();

    if (!cleanCode) return;

    search.value = cleanCode;
};
// --- ACCIONES ---
const deleteSingleOrder = () => {
    if (!selectedOrderForMenu.value) return;

    const orderToDelete = selectedOrderForMenu.value;

    confirm.require({
        message: '¿Estás seguro de que quieres eliminar esta orden de servicio?',
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('service-orders.destroy', orderToDelete.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedOrders.value = selectedOrders.value.filter((order) => order.id !== orderToDelete.id);
                    if (drawerOrder.value?.id === orderToDelete.id) {
                        isDrawerVisible.value = false;
                    }
                },
            });
        },
    });
};

const deleteSelectedOrders = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar las ${selectedOrders.value.length} órdenes seleccionadas?`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedOrders.value.map((order) => order.id);

            router.post(route('service-orders.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => {
                    selectedOrders.value = [];
                    isDrawerVisible.value = false;
                },
                preserveScroll: true,
            });
        },
    });
};

// --- FACTURACIÓN (CFDI) ---
// La venta generada por la orden es facturable si está completada, pagada en
// su totalidad y aún no tiene factura.
const canInvoiceOrder = (serviceOrder) => {
    const transaction = serviceOrder?.transaction;
    if (!transaction) return false;
    if (!['completado', 'entregado_por_pagar'].includes(transaction.status)) return false;
    if (transaction.invoiced) return false;
    return (parseFloat(transaction.remaining_due ?? transaction.total ?? 0) <= 0.01);
};

// Navega a la creación de factura con la venta pre-seleccionada para que el
// formulario se llene automáticamente con los datos de la orden.
const goToInvoice = (serviceOrder) => {
    if (!serviceOrder?.transaction?.id) return;
    router.get(route('billing.invoices.create', { transaction: serviceOrder.transaction.id }));
};

// Una orden ya facturada muestra un enlace a su factura: "Ver factura" si ya
// fue timbrada (certificada) o "Ver prefactura" si aún es borrador/pendiente.
const PREFACTURA_STATUSES = ['borrador', 'pendiente'];

const invoiceLinkInfo = (invoice) => {
    if (!invoice) return null;

    const isPrefactura = PREFACTURA_STATUSES.includes(invoice?.status);

    return {
        label: isPrefactura ? 'Ver prefactura' : 'Ver factura',
        icon: isPrefactura ? 'pi pi-file-edit' : 'pi pi-file-pdf',
    };
};

const goToInvoiceShow = (invoice) => {
    if (!invoice?.id) return;
    router.get(route('billing.invoices.show', invoice.id));
};

// Etiqueta corta del estado fiscal para las tarjetas móviles.
const invoiceStatusLabel = (invoice) => (PREFACTURA_STATUSES.includes(invoice?.status) ? 'Prefactura' : 'Facturada');

// Computed (no ref): la visibilidad de cada ítem (p. ej. "Facturar") depende
// de selectedOrderForMenu, que cambia al abrir el menú; un ref la congelaría.
const menuItems = computed(() => [
    { label: 'Ver detalles', icon: 'pi pi-eye', command: () => router.get(route('service-orders.show', selectedOrderForMenu.value.id)), visible: hasPermission('services.orders.see_details') },
    { label: 'Editar orden', icon: 'pi pi-pencil', command: () => router.get(route('service-orders.edit', selectedOrderForMenu.value.id)), visible: hasPermission('services.orders.edit') },
    {
        label: 'Imprimir',
        icon: 'pi pi-print',
        command: () => openPrintModal(selectedOrderForMenu.value),
    },
    {
        label: 'Facturar',
        icon: 'pi pi-file-edit',
        command: () => goToInvoice(selectedOrderForMenu.value),
        visible: hasPermission('invoices.create') && canInvoiceOrder(selectedOrderForMenu.value),
    },
    {
        label: invoiceLinkInfo(selectedOrderForMenu.value?.transaction?.invoice)?.label ?? 'Ver factura',
        icon: invoiceLinkInfo(selectedOrderForMenu.value?.transaction?.invoice)?.icon ?? 'pi pi-file-pdf',
        command: () => goToInvoiceShow(selectedOrderForMenu.value?.transaction?.invoice),
        visible: !!selectedOrderForMenu.value?.transaction?.invoice,
    },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteSingleOrder, visible: hasPermission('services.orders.delete') },
]);

const toggleMenu = (event, data) => {
    selectedOrderForMenu.value = data;
    menu.value.toggle(event);
};
// --- NAVEGACIÓN ---
const onRowClick = (event) => {
    const target = event.originalEvent.target;

    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox') || target.closest('a')) {
        return;
    }

    openOrder(event.data);
};

// Abre la orden respetando la preferencia de navegación del usuario.
const openOrder = (serviceOrder) => {
    const clickAction = page.props.auth.preferences?.service_order_table_row_click_action || 'Vista lateral con algunos detalles';

    if (clickAction === 'Redirección a vista de detalles') {
        router.get(route('service-orders.show', serviceOrder.id));
    } else {
        drawerOrder.value = serviceOrder;
        isDrawerVisible.value = true;
    }
};

const goToDetails = (id) => router.visit(route('service-orders.show', id));
const goToEdit = (id) => router.visit(route('service-orders.edit', id));

// --- HELPERS DE FORMATO ---
const formatDate = (dateString) => {
    if (!dateString) return '--';
    return new Date(dateString).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

const formatCurrency = (value) => {
    if (value === null || value === undefined) return '';
    const numberValue = Number(value);
    if (Number.isNaN(numberValue)) return '';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(numberValue);
};

const getStatusSeverity = (status) => {
    const map = {
        cancelado: 'danger',
        pendiente: 'warn',
        en_progreso: 'info',
        esperando_refaccion: 'secondary',
        terminado: 'success',
        entregado: 'success',
    };
    return map[status] || 'secondary';
};

// Punto de telemetría del estatus para las tarjetas móviles.
const statusDotClass = (status) => {
    const map = {
        terminado: 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.8)]',
        entregado: 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.8)]',
        en_progreso: 'bg-sky-500 shadow-[0_0_8px_rgba(14,165,233,0.8)]',
        pendiente: 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.8)]',
        esperando_refaccion: 'bg-violet-500 shadow-[0_0_8px_rgba(139,92,246,0.8)]',
        cancelado: 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.8)]',
    };
    return map[status] || 'bg-gray-400';
};

const statusLabel = (status) => (status || '').replace(/_/g, ' ');
</script>

<template>
    <AppLayout title="Órdenes de servicio">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Órdenes de servicio">
                <template #actions>
                    <Button
                        v-if="hasPermission('services.orders.create')"
                        label="Nueva orden"
                        icon="pi pi-plus"
                        severity="warning"
                        class="flex-grow md:flex-none"
                        @click="router.get(route('service-orders.create'))"
                    />
                    <Button
                        v-if="hasPermission('services.orders.import_export')"
                        icon="pi pi-chevron-down"
                        severity="warning"
                        v-tooltip.top="'Más opciones'"
                        aria-haspopup="true"
                        aria-controls="service-order-toolbar-menu"
                        @click="toggleHeaderMenu"
                    />
                </template>
            </PageHeader>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por folio, cliente o equipo..."
                :tabs="statusTabs"
                :active-tab="filterValues.status"
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                :selected-count="selectedOrders.length"
                :show-filters="false"
                @update:active-tab="setFilter('status', $event)"
                @update:sort-value="sortValue = $event"
                @clear-selection="selectedOrders = []"
            >
                <template #bulk>
                    <Button
                        v-if="hasPermission('services.orders.delete')"
                        label="Eliminar"
                        icon="pi pi-trash"
                        size="small"
                        severity="danger"
                        outlined
                        @click="deleteSelectedOrders"
                    />
                </template>

                <template #search-trailing>
                    <Button
                        icon="pi pi-camera"
                        severity="secondary"
                        outlined
                        class="md:!hidden shrink-0"
                        aria-label="Escanear folio con la cámara"
                        v-tooltip.top="'Escanear folio con la cámara'"
                        @click="isScannerVisible = true"
                    />
                </template>
            </TableToolbar>
            <!-- Tabla de órdenes (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="serviceOrders.data"
                    v-model:selection="selectedOrders"
                    lazy
                    paginator
                    :totalRecords="serviceOrders.total"
                    :rows="serviceOrders.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 62rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} órdenes"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                    @row-click="onRowClick"
                >
                    <Column selectionMode="multiple" headerStyle="width: 3rem" />

                    <Column field="folio" header="Folio" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(data.status)"></span>
                                <span class="font-mono text-xs font-bold text-gray-700 dark:text-gray-300 truncate">{{ data.folio }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column field="customer_name" header="Cliente" sortable style="min-width: 14rem">
                        <template #body="{ data }">
                            <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.customer_name || 'Público general' }}</span>
                        </template>
                    </Column>

                    <Column field="item_description" header="Equipo" sortable style="min-width: 15rem">
                        <template #body="{ data }">
                            <span class="block truncate max-w-[18rem] text-sm text-gray-600 dark:text-gray-400" :title="data.item_description">
                                {{ data.item_description || 'Sin equipo' }}
                            </span>
                        </template>
                    </Column>

                    <Column field="status" header="Estatus" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <Tag :value="statusLabel(data.status)" :severity="getStatusSeverity(data.status)" :pt="tagPt" class="capitalize" />
                        </template>
                    </Column>

                    <Column field="received_at" header="Recepción" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ formatDate(data.received_at) }}</span>
                        </template>
                    </Column>

                    <Column field="promised_at" header="Promesa" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ formatDate(data.promised_at) }}</span>
                        </template>
                    </Column>

                    <Column field="final_total" header="Total" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white">{{ formatCurrency(data.final_total) }}</span>
                        </template>
                    </Column>

                    <Column headerStyle="width: 5rem; text-align: center">
                        <template #body="{ data }">
                            <Button
                                icon="pi pi-ellipsis-v"
                                text
                                rounded
                                class="!w-8 !h-8"
                                aria-haspopup="true"
                                aria-controls="service-order-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-clipboard" message="No hay órdenes de servicio que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>
            <!-- Tarjetas de órdenes (móvil) -->
            <TableCardList
                :items="serviceOrders.data"
                :paginator="serviceOrders"
                empty-icon="pi pi-clipboard"
                empty-message="No hay órdenes de servicio que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: serviceOrder }">
                    <div @click="openOrder(serviceOrder)">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 w-full">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(serviceOrder.status)"></span>
                                    <span class="font-mono text-xs font-bold text-gray-500 dark:text-gray-400 truncate">{{ serviceOrder.folio }}</span>
                                </div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0 mt-1">
                                    {{ serviceOrder.customer_name || 'Público general' }}
                                </p>
                                <p class="text-sm text-gray-600 dark:text-gray-400 truncate m-0 mt-0.5" :title="serviceOrder.item_description">
                                    {{ serviceOrder.item_description || 'Sin equipo' }}
                                </p>
                            </div>
                            <Checkbox v-model="selectedOrders" :value="serviceOrder" @click.stop class="shrink-0 mt-0.5" />
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Total</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(serviceOrder.final_total) }}</span>
                            </div>
                            <Tag :value="statusLabel(serviceOrder.status)" :severity="getStatusSeverity(serviceOrder.status)"
                                class="capitalize" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span class="flex items-center gap-1" v-tooltip.top="'Fecha de recepción'">
                                <i class="pi pi-inbox !text-2xs"></i>{{ formatDate(serviceOrder.received_at) }}
                            </span>
                            <span class="flex items-center gap-1" v-tooltip.top="'Fecha promesa'">
                                <i class="pi pi-calendar-clock !text-2xs"></i>{{ formatDate(serviceOrder.promised_at) }}
                            </span>
                            <span v-if="serviceOrder.transaction?.invoice" class="flex items-center gap-1 min-w-0">
                                <i class="pi pi-file-check !text-2xs"></i>
                                <span class="truncate">{{ invoiceStatusLabel(serviceOrder.transaction.invoice) }}</span>
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1" @click.stop>
                            <Button v-if="hasPermission('services.orders.see_details')" icon="pi pi-eye" text rounded
                                class="!w-9 !h-9" v-tooltip.top="'Ver detalle'" @click="openOrder(serviceOrder)" />
                            <Button v-if="hasPermission('services.orders.edit')" icon="pi pi-pencil" text rounded
                                class="!w-9 !h-9" v-tooltip.top="'Editar orden'" @click="goToEdit(serviceOrder.id)" />
                            <Button icon="pi pi-print" text rounded class="!w-9 !h-9" v-tooltip.top="'Imprimir'"
                                @click="openPrintModal(serviceOrder)" />
                            <Button icon="pi pi-ellipsis-v" text rounded class="!w-9 !h-9"
                                aria-haspopup="true" aria-controls="service-order-overlay-menu"
                                v-tooltip.top="'Más acciones'" @click="toggleMenu($event, serviceOrder)" />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-clipboard" message="No hay órdenes de servicio que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="headerMenu" id="service-order-toolbar-menu" :model="toolbarMenuItems" :popup="true" :pt="menuPt" />
            <Menu ref="menu" id="service-order-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>

        <!-- Detalles rápidos de la orden -->
        <Drawer v-model:visible="isDrawerVisible" position="right" class="w-full md:!w-[30rem]" :pt="drawerPt">
            <template #header>
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 shrink-0 flex items-center justify-center bg-accent-blue-soft rounded-full">
                        <i class="pi pi-clipboard !text-sm text-accent-blue-strong"></i>
                    </div>
                    <span class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">Detalles rápidos</span>
                </div>
            </template>

            <ServiceOrderDrawerDetail
                v-if="drawerOrder"
                :order="drawerOrder"
                :can-see-details="hasPermission('services.orders.see_details')"
                :can-edit="hasPermission('services.orders.edit')"
                @go-to-details="goToDetails(drawerOrder.id)"
                @go-to-edit="goToEdit(drawerOrder.id)"
            />
        </Drawer>

        <!-- Importación masiva de órdenes -->
        <ImportServiceOrdersModal :visible="showImportModal" @update:visible="showImportModal = false" />

        <!-- Impresión de la orden -->
        <PrintModal
            v-if="printDataSource"
            v-model:visible="isPrintModalVisible"
            :data-source="printDataSource"
            :available-templates="availableTemplates"
        />

        <!-- Escáner de folios por cámara (móvil) -->
        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedCode" />
    </AppLayout>
</template>
