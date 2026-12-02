<script setup>
import { ref, watch, computed } from 'vue';
import { router, usePage, Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from "primevue/useconfirm";
import ImportServiceOrdersModal from './Partials/ImportServiceOrdersModal.vue';
import PrintModal from '@/Components/PrintModal.vue';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';
import { usePermissions } from '@/Composables';

// Importamos el nuevo componente
import ServiceOrderDrawerDetail from './Partials/ServiceOrderDrawerDetail.vue';

const props = defineProps({
    serviceOrders: Object,
    filters: Object,
    availableTemplates: Array,
});

const page = usePage();
const confirm = useConfirm();
const { hasPermission } = usePermissions();

// --- Estado y Lógica ---
const selectedOrders = ref([]);
const searchTerm = ref(props.filters.search || '');
const showImportModal = ref(false);

// --- ESCÁNER DE FOLIOS POR CÁMARA (sólo en la vista móvil) ---
// En el teléfono no hay lector físico: la cámara lee el folio impreso de la orden
// y lo escribe en el buscador, que es el que filtra la lista.
const isScannerVisible = ref(false);

/**
 * El folio leído entra al buscador y dispara el mismo filtro que la búsqueda
 * escrita a mano (watch sobre `searchTerm`).
 *
 * @param {string} code
 */
const handleScannedCode = (code) => {
    isScannerVisible.value = false;

    const cleanCode = String(code ?? '').trim();

    if (!cleanCode) return;

    searchTerm.value = cleanCode;
};

const headerMenu = ref();
const toggleHeaderMenu = (event) => {
    headerMenu.value.toggle(event);
};

const splitButtonItems = ref([
    { label: 'Exportar Órdenes', icon: 'pi pi-download', command: () => window.location.href = route('import-export.service-orders.export') },
]);

const menu = ref();
const selectedOrderForMenu = ref(null);

// --- Lógica del Modal de Impresión ---
const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

const openPrintModal = (serviceOrder) => {
    printDataSource.value = {
        type: 'service_order',
        id: serviceOrder.id
    };
    isPrintModalVisible.value = true;
};

// --- Estado para el Drawer (Panel lateral) ---
const isDrawerVisible = ref(false);
const drawerOrder = ref(null);

// --- Lógica de Acciones ---
const deleteSingleOrder = () => {
    if (!selectedOrderForMenu.value) return;
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar esta orden de servicio?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('service-orders.destroy', selectedOrderForMenu.value.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedOrders.value = selectedOrders.value.filter(o => o.id !== selectedOrderForMenu.value.id);
                    if (drawerOrder.value?.id === selectedOrderForMenu.value.id) {
                        isDrawerVisible.value = false;
                    }
                }
            });
        }
    });
};

const deleteSelectedOrders = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar las ${selectedOrders.value.length} órdenes seleccionadas?`,
        header: 'Eliminación Masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedOrders.value.map(o => o.id);
            router.post(route('service-orders.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => {
                    selectedOrders.value = [];
                    isDrawerVisible.value = false;
                },
                preserveScroll: true,
            });
        }
    });
};

// --- FACTURACIÓN (CFDI) ---
// La venta generada por la orden es facturable si está completada, pagada en
// su totalidad y aún no tiene factura.
const canInvoiceOrder = (serviceOrder) => {
    const t = serviceOrder?.transaction;
    if (!t) return false;
    if (!['completado', 'entregado_por_pagar'].includes(t.status)) return false;
    if (t.invoiced) return false;
    return (parseFloat(t.remaining_due ?? t.total ?? 0) <= 0.01);
};

// Navega a la creación de factura con la venta pre-seleccionada para que
// el formulario se llene automáticamente con los datos de la orden.
const goToInvoice = (serviceOrder) => {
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
        visible: hasPermission('invoices.create') && canInvoiceOrder(selectedOrderForMenu.value)
    },
    {
        label: invoiceLinkInfo(selectedOrderForMenu.value?.transaction?.invoice)?.label ?? 'Ver factura',
        icon: invoiceLinkInfo(selectedOrderForMenu.value?.transaction?.invoice)?.icon ?? 'pi pi-file-pdf',
        command: () => goToInvoiceShow(selectedOrderForMenu.value?.transaction?.invoice),
        visible: !!selectedOrderForMenu.value?.transaction?.invoice
    },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteSingleOrder, visible: hasPermission('services.orders.delete') },
]);

const toggleMenu = (event, data) => {
    selectedOrderForMenu.value = data;
    menu.value.toggle(event);
};

// --- Lógica de la Tabla ---
const fetchData = (options = {}) => {
    const queryParams = {
        page: options.page || 1,
        rows: options.rows || props.serviceOrders.per_page,
        sortField: options.sortField || props.filters.sortField,
        sortOrder: options.sortOrder === 1 ? 'asc' : (options.sortOrder === -1 ? 'desc' : (props.filters.sortOrder || 'desc')),
        search: searchTerm.value,
    };
    router.get(route('service-orders.index'), queryParams, { preserveState: true, replace: true });
};

const onPage = (event) => fetchData({ page: event.page + 1, rows: event.rows });
const onSort = (event) => fetchData({ sortField: event.sortField, sortOrder: event.sortOrder });
watch(searchTerm, () => fetchData());

// --- ORDEN EN MÓVIL (la tabla no se muestra en pantallas pequeñas) ---
const MOBILE_SORT_OPTIONS = [
    { label: 'Recepción más reciente', value: 'received_at:desc' },
    { label: 'Recepción más antigua', value: 'received_at:asc' },
    { label: 'Promesa más próxima', value: 'promised_at:asc' },
    { label: 'Total mayor', value: 'final_total:desc' },
    { label: 'Folio (A-Z)', value: 'folio:asc' },
];

const mobileSort = ref(`${props.filters.sortField || 'received_at'}:${props.filters.sortOrder || 'desc'}`);

watch(mobileSort, (value) => {
    if (!value) return;
    const [sortField, sortOrder] = value.split(':');
    fetchData({ sortField, sortOrder: sortOrder === 'asc' ? 1 : -1 });
});

// Mantiene el selector sincronizado cuando se ordena desde la tabla de escritorio.
watch(() => [props.filters.sortField, props.filters.sortOrder], ([sortField, sortOrder]) => {
    const next = `${sortField || 'received_at'}:${sortOrder || 'desc'}`;
    if (MOBILE_SORT_OPTIONS.some((option) => option.value === next) && next !== mobileSort.value) {
        mobileSort.value = next;
    }
});

// --- Funciones de formato y visualización ---
const formatDate = (dateString) => {
    if (!dateString) return '--';
    const date = new Date(dateString);
    return date.toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

const formatCurrency = (value) => {
     if (value === null || value === undefined) return '';
     const numberValue = Number(value);
     if (isNaN(numberValue)) return '';
     return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(numberValue);
};

const getStatusSeverity = (status) => {
    if (!status) return 'secondary';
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
    return map[status] || 'bg-gray-400 shadow-[0_0_8px_rgba(156,163,175,0.6)]';
};

// --- NAVEGACIÓN Y APERTURA DEL DRAWER ---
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

const goToDetails = (id) => {
    router.visit(route('service-orders.show', id));
};

const goToEdit = (id) => {
    router.visit(route('service-orders.edit', id));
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

const drawerPt = {
    root: { class: 'dark:!bg-[#232323] !border-l-gray-100 dark:!border-l-[#3a3a3a]' },
    header: { class: 'dark:bg-[#232323] border-b border-gray-100 dark:border-[#3a3a3a] px-6 py-5' },
    title: { class: 'text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0' },
    content: { class: 'dark:bg-[#232323] p-0 custom-scrollbar' }, 
    closeButton: { class: 'hover:bg-gray-100 dark:hover:bg-[#1a1a1a] transition-colors rounded-full w-8 h-8 flex items-center justify-center' },
    closeButtonIcon: { class: 'dark:text-gray-400 !text-sm' },
    mask: { class: 'backdrop-blur-sm bg-gray-900/40 dark:bg-black/60' }
};
</script>

<template>
    <Head title="Órdenes de servicio" />
    <AppLayout>
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4 md:space-y-6">
            
            <div class="md:bg-white md:dark:bg-[#232323] md:p-6 lg:p-8 md:rounded-3xl md:border md:border-gray-100 md:dark:border-[#3a3a3a]">
                
                <!-- Header con Título -->
                <div class="mb-4 md:mb-8">
                    <h1 class="text-2xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">Órdenes de servicio</h1>
                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.8)] animate-pulse shrink-0"></span>
                        {{ serviceOrders.total }} órdenes · Gestión de reparaciones y mantenimientos
                    </p>
                </div>

                <!-- Barra de Herramientas de Filtros (Estilo Panel de Control) -->
                <div class="flex flex-col md:flex-row gap-3 md:gap-4 items-center justify-between bg-gray-50 dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] mb-4 md:mb-6">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full md:flex md:items-center md:w-1/2 lg:w-2/3">
                        <div class="flex items-center gap-2 w-full min-w-0 sm:col-span-2 md:flex-1">
                            <IconField iconPosition="left" class="w-full flex-1 min-w-0">
                                <InputIcon class="pi pi-search !text-sm text-gray-400 dark:text-gray-500"></InputIcon>
                                <InputText v-model="searchTerm" placeholder="Buscar por folio, cliente o equipo..." :pt="inputPt" class="!pl-10" />
                            </IconField>

                            <!-- Escáner por cámara: sólo vista móvil, ahí no hay lector físico -->
                            <Button @click="isScannerVisible = true" icon="pi pi-camera" severity="primary" rounded
                                aria-label="Escanear folio con la cámara" v-tooltip.top="'Escanear folio con la cámara'"
                                class="md:!hidden !rounded-xl !size-10 !p-0 shrink-0" />
                        </div>
                        <Select v-model="mobileSort" :options="MOBILE_SORT_OPTIONS" optionLabel="label"
                            optionValue="value" class="w-full md:hidden" :pt="selectPt"
                            v-tooltip.top="'Ordenar órdenes'" />
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                        <Button v-if="hasPermission('services.orders.create')" label="Nueva orden"
                            icon="pi pi-plus" @click="router.get(route('service-orders.create'))"
                            severity="warning"
                            class="!rounded-xl !text-xs !uppercase !tracking-wider flex-grow md:flex-none" />
                        
                        <Button v-if="hasPermission('services.orders.import_export')" icon="pi pi-chevron-down"
                            @click="toggleHeaderMenu" severity="warning" class="!rounded-xl !size-9 !p-0 shrink-0" />
                        
                        <Menu ref="headerMenu" :model="splitButtonItems" :popup="true" :pt="menuPt" />
                    </div>
                </div>

                <!-- Barra de Acciones Masivas Contextual -->
                <div v-if="selectedOrders.length > 0" class="bg-blue-50 dark:bg-blue-900/10 border border-blue-100 dark:border-blue-900/30 rounded-2xl p-3 mb-4 md:mb-6 flex flex-col md:flex-row justify-between items-center gap-4 transition-all duration-300">
                    <span class="font-bold text-xs uppercase tracking-widest text-blue-700 dark:text-blue-300 m-0">
                        <i class="pi pi-check-square mr-1"></i> {{ selectedOrders.length }} seleccionados
                    </span>
                    <div class="flex items-center gap-2 w-full md:w-auto overflow-x-auto custom-scrollbar pb-1 md:pb-0">
                        <Button @click="deleteSelectedOrders" label="Eliminar"
                            icon="pi pi-trash" size="small" severity="danger" outlined 
                            class="!rounded-xl !text-xs !uppercase !tracking-wider shrink-0" />
                    </div>
                </div>

                <!-- Tarjetas de órdenes (móvil) -->
                <div class="md:hidden space-y-3">
                    <div v-for="serviceOrder in serviceOrders.data" :key="serviceOrder.id"
                        class="bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a] p-4 transition-colors active:bg-gray-50 dark:active:bg-[#1a1a1a]"
                        @click="openOrder(serviceOrder)">

                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 w-full">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(serviceOrder.status)"></span>
                                    <span class="font-mono text-xs font-bold text-gray-500 dark:text-gray-400 truncate">{{ serviceOrder.folio }}</span>
                                </div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0 mt-1">
                                    {{ serviceOrder.customer_name || 'Público general' }}
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate m-0 mt-0.5" :title="serviceOrder.item_description">
                                    {{ serviceOrder.item_description || 'Sin equipo' }}
                                </p>
                            </div>
                            <Checkbox v-model="selectedOrders" :value="serviceOrder" @click.stop class="shrink-0 mt-0.5" />
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-[10px] uppercase tracking-widest font-bold text-gray-500">Total</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(serviceOrder.final_total) }}</span>
                            </div>
                            <Tag :value="(serviceOrder.status || '').replace('_', ' ')" :severity="getStatusSeverity(serviceOrder.status)" class="capitalize" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-gray-500 dark:text-gray-400">
                            <span class="flex items-center gap-1" v-tooltip.top="'Fecha de recepción'">
                                <i class="pi pi-inbox !text-[10px]"></i>{{ formatDate(serviceOrder.received_at) }}
                            </span>
                            <span class="flex items-center gap-1" v-tooltip.top="'Fecha promesa'">
                                <i class="pi pi-calendar-clock !text-[10px]"></i>{{ formatDate(serviceOrder.promised_at) }}
                            </span>
                            <span v-if="serviceOrder.transaction?.invoice" class="flex items-center gap-1 min-w-0">
                                <i class="pi pi-file-check !text-[10px]"></i>
                                <span class="truncate">{{ invoiceStatusLabel(serviceOrder.transaction.invoice) }}</span>
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#2a2a2a] flex items-center justify-end gap-1">
                            <Button v-if="hasPermission('services.orders.see_details')" @click.stop="openOrder(serviceOrder)"
                                icon="pi pi-eye" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Ver detalle'" />
                            <Button v-if="hasPermission('services.orders.edit')" @click.stop="goToEdit(serviceOrder.id)"
                                icon="pi pi-pencil" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Editar orden'" />
                            <Button @click.stop="openPrintModal(serviceOrder)" icon="pi pi-print" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Imprimir'" />
                            <Button @click.stop="toggleMenu($event, serviceOrder)" icon="pi pi-ellipsis-v" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Más acciones'" aria-haspopup="true" aria-controls="overlay_menu" />
                        </div>
                    </div>

                    <div v-if="!serviceOrders.data.length"
                        class="flex flex-col items-center justify-center text-center py-12 bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a]">
                        <i class="pi pi-clipboard !text-3xl text-gray-400 mb-3"></i>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                        <p class="text-xs text-gray-400 mt-1">No hay órdenes de servicio que coincidan con la búsqueda actual.</p>
                    </div>

                    <Paginator v-if="serviceOrders.data.length" :rows="serviceOrders.per_page" :totalRecords="serviceOrders.total"
                        :rowsPerPageOptions="[20, 50, 100, 200]"
                        :first="(serviceOrders.current_page - 1) * serviceOrders.per_page" @page="onPage"
                        template="FirstPageLink PrevPageLink CurrentPageReport NextPageLink LastPageLink"
                        currentPageReportTemplate="{first}-{last} de {totalRecords}"
                        class="!bg-transparent !border-0 !p-0" />
                </div>

                <!-- Tabla de Órdenes (escritorio) -->
                <div class="hidden md:block">
                <DataTable :value="serviceOrders.data" v-model:selection="selectedOrders" lazy paginator
                    :totalRecords="serviceOrders.total" :rows="serviceOrders.per_page" :rowsPerPageOptions="[20, 50, 100, 200]"
                    dataKey="id" @page="onPage" @sort="onSort" removableSort tableStyle="min-width: 60rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} órdenes"
                    class="cursor-pointer" rowHover @row-click="onRowClick" :pt="dataTablePt">

                    <Column selectionMode="multiple" headerStyle="width: 3rem"></Column>
                    
                    <Column field="folio" header="Folio" sortable>
                        <template #body="{ data }">
                            <span class="font-mono font-bold dark:text-gray-300">{{ data.folio }}</span>
                        </template>
                    </Column>
                    
                    <Column field="customer_name" header="Cliente" sortable>
                        <template #body="{ data }">
                            <span class="font-medium text-gray-900 dark:text-gray-100">{{ data.customer_name || 'Público general' }}</span>
                        </template>
                    </Column>
                    
                    <Column field="item_description" header="Equipo" sortable>
                        <template #body="{ data }">
                            <span class="text-gray-600 dark:text-gray-400 truncate max-w-[200px] block" :title="data.item_description">
                                {{ data.item_description }}
                            </span>
                        </template>
                    </Column>
                    
                    <Column field="status" header="Estatus" sortable>
                        <template #body="{ data }">
                            <Tag :value="(data.status || '').replace('_', ' ')" :severity="getStatusSeverity(data.status)" class="capitalize" :pt="tagPt" />
                        </template>
                    </Column>
                    
                    <Column field="received_at" header="Fecha recepción" sortable>
                        <template #body="{ data }"> 
                            <span class="text-gray-600 dark:text-gray-400">{{ formatDate(data.received_at) }}</span> 
                        </template>
                    </Column>
                    
                    <Column field="promised_at" header="Fecha promesa" sortable>
                        <template #body="{ data }"> 
                            <span class="text-gray-600 dark:text-gray-400">{{ formatDate(data.promised_at) }}</span> 
                        </template>
                    </Column>
                    
                    <Column field="final_total" header="Total" sortable>
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg dark:text-white">{{ formatCurrency(data.final_total) }}</span>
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
                            <i class="pi pi-clipboard !text-3xl text-gray-400 mb-3"></i>
                            <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                            <p class="text-xs text-gray-400 mt-1">No hay órdenes de servicio que coincidan con la búsqueda actual.</p>
                        </div>
                    </template>
                </DataTable>
                </div>

                <Menu ref="menu" id="overlay_menu" :model="menuItems" :popup="true" :pt="menuPt" />
            </div>
        </div>

        <!-- Drawer de Detalles de la Orden Aislado -->
        <Drawer v-model:visible="isDrawerVisible" position="right" class="w-full md:!w-[30rem]" :pt="drawerPt">
            <template #header>
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center flex-shrink-0 border border-blue-100 dark:border-blue-900/30">
                        <i class="pi pi-clipboard text-blue-500 !text-sm"></i>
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
        
        <!-- Modal de Importación -->
        <ImportServiceOrdersModal :visible="showImportModal" @update:visible="showImportModal = false" />
        
        <!-- Modal de Impresión -->
        <PrintModal v-if="printDataSource" v-model:visible="isPrintModalVisible" :data-source="printDataSource"
            :available-templates="availableTemplates" />

        <!-- Escáner de folios por cámara (móvil) -->
        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedCode" />
    </AppLayout>
</template>