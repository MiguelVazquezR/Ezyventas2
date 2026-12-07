<script setup>
import { computed, ref } from 'vue';
import { router, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import { usePermissions } from '@/Composables';
import PrintModal from '@/Components/PrintModal.vue';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';
import TransactionDrawer from './Partials/TransactionDrawer.vue';
import TransactionCancellationModal from './Partials/TransactionCancellationModal.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import FilterPanel from '@/Components/Tables/FilterPanel.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, menuPt, selectPt, tagPt } from '@/Components/Tables/pt';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    transactions: Object,
    filters: Object,
    availableTemplates: Array,
    userBankAccounts: Array,
});

const confirm = useConfirm();
const { hasPermission } = usePermissions();
const page = usePage();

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
    clearFilters,
    resetAll,
} = useTableQuery({
    routeName: 'transactions.index',
    filters: props.filters,
    defaults: { status: null, date_start: null, date_end: null },
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const isFiltersOpen = ref(false);

const sortOptions = [
    { label: 'Más recientes primero', value: 'created_at:desc' },
    { label: 'Más antiguas primero', value: 'created_at:asc' },
    { label: 'Mayor total', value: 'total:desc' },
    { label: 'Menor total', value: 'total:asc' },
];

const statuses = [
    { label: 'Todos', value: null },
    { label: 'Completado', value: 'completado' },
    { label: 'Pendiente', value: 'pendiente' },
    { label: 'Cancelado', value: 'cancelado' },
    { label: 'Reembolsado', value: 'reembolsado' },
    { label: 'Apartado', value: 'apartado' },
    { label: 'Cambiado', value: 'cambiado' },
    { label: 'Por entregar', value: 'por_entregar' },
    { label: 'En ruta', value: 'en_ruta' },
    { label: 'Entregado por pagar', value: 'entregado_por_pagar' },
];

// Las fechas viajan como `YYYY-MM-DD` en la URL; el DatePicker trabaja con Date.
const toDateParam = (value) => {
    if (!value) return null;

    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return null;

    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
};

const parseDateParam = (value) => {
    if (!value) return null;

    const date = new Date(`${value}T00:00:00`);

    return Number.isNaN(date.getTime()) ? null : date;
};

// --- ESTADO DE SELECCIÓN, MENÚS Y MODALES ---
const selectedTransactions = ref([]);
const menu = ref();
const selectedTransactionForMenu = ref(null);

const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

const isDrawerVisible = ref(false);
const drawerTransaction = ref(null);
const isCancellationModalVisible = ref(false);

const openPrintModal = (transaction) => {
    printDataSource.value = { type: 'transaction', id: transaction.id };
    isPrintModalVisible.value = true;
};

const activeSession = computed(() => page.props.activeSession);

// --- ESCÁNER DE FOLIOS POR CÁMARA (sólo en la vista móvil) ---
// En el teléfono no hay lector físico: la cámara lee el folio impreso del ticket
// y lo escribe en el buscador, que es el que filtra la lista.
const isScannerVisible = ref(false);

const handleScannedCode = (code) => {
    isScannerVisible.value = false;

    const cleanCode = String(code ?? '').trim();

    if (!cleanCode) return;

    search.value = cleanCode;
};
// --- FACTURACIÓN ---
// Una venta es facturable si está completada, entregada por pagar o a crédito
// (pendiente), no es un abono a saldo y aún no tiene factura. Las ventas a
// crédito se facturan como PPD aunque no estén liquidadas.
const canInvoiceTransaction = (transaction) => {
    if (!transaction) return false;
    if (!['completado', 'entregado_por_pagar', 'pendiente'].includes(transaction.status)) return false;
    if (transaction.channel === 'abono_a_saldo') return false;
    if (transaction.invoiced) return false;
    if (transaction.status === 'pendiente') return true;
    return (parseFloat(transaction.remaining_due ?? transaction.total ?? 0) <= 0.01);
};

const goToInvoice = (transaction) => {
    router.get(route('billing.invoices.create', { transaction: transaction.id }));
};

// Una venta ya facturada muestra un enlace a su factura: "Ver factura" si ya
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

// --- MENÚ DE ACCIONES ---
const menuItems = computed(() => {
    const transaction = selectedTransactionForMenu.value;

    if (!transaction) return [];

    const canCancelOrRefund = ['cancelado', 'reembolsado', 'cambiado'].includes(transaction.status) === false;

    return [
        {
            label: 'Ver detalle',
            icon: 'pi pi-eye',
            command: () => router.get(route('transactions.show', transaction.id)),
            visible: hasPermission('transactions.see_details'),
        },
        {
            label: 'Imprimir',
            icon: 'pi pi-print',
            command: () => openPrintModal(transaction),
            visible: hasPermission('pos.access'),
        },
        {
            label: 'Facturar',
            icon: 'pi pi-file-edit',
            command: () => goToInvoice(transaction),
            visible: hasPermission('invoices.create') && canInvoiceTransaction(transaction),
        },
        {
            label: invoiceLinkInfo(transaction.invoice)?.label ?? 'Ver factura',
            icon: invoiceLinkInfo(transaction.invoice)?.icon ?? 'pi pi-file-pdf',
            command: () => goToInvoiceShow(transaction.invoice),
            visible: !!transaction.invoice,
        },
        { separator: true },
        {
            label: 'Cancelar / Devolver',
            icon: 'pi pi-times-circle',
            class: 'text-red-500 font-bold',
            disabled: !canCancelOrRefund,
            command: () => initiateCancellation(transaction),
            visible: hasPermission('transactions.cancel') || hasPermission('transactions.refund'),
        },
        {
            label: 'Eliminar permanentemente',
            icon: 'pi pi-trash',
            class: 'text-red-500',
            command: confirmDeleteTransaction,
            visible: hasPermission('transactions.delete'),
        },
    ];
});

const toggleMenu = (event, data) => {
    selectedTransactionForMenu.value = data;
    menu.value.toggle(event);
};

// Abre una venta respetando la preferencia del usuario (vista lateral o vista de detalle).
const openTransaction = (transaction) => {
    const clickAction = page.props.auth.preferences?.sale_table_row_click_action || 'Vista lateral con algunos detalles';

    if (clickAction === 'Redirección a vista de detalles') {
        router.get(route('transactions.show', transaction.id));
        return;
    }

    drawerTransaction.value = transaction;
    isDrawerVisible.value = true;
};

const onRowClick = (event) => {
    const target = event.originalEvent.target;

    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox') || target.closest('a')) {
        return;
    }

    openTransaction(event.data);
};
const confirmDeleteTransaction = () => {
    const transaction = selectedTransactionForMenu.value;

    confirm.require({
        message: `ADVERTENCIA: Estás a punto de eliminar la venta #${transaction.folio} de forma permanente. Esta acción NO se puede deshacer. Se intentará revertir el inventario pero no se ajustarán los saldos del cliente y el registro desaparecerá para siempre.`,
        header: '¿Eliminar permanentemente?',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar para siempre',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('transactions.destroy', transaction.id), { preserveScroll: true });
        },
    });
};

const initiateCancellation = (transaction) => {
    selectedTransactionForMenu.value = transaction;

    const totalPaid = (Array.isArray(transaction.payments) ? transaction.payments : [])
        .reduce((sum, payment) => sum + parseFloat(payment.amount || 0), 0);

    if (totalPaid <= 0.01) {
        let message = `¿Seguro que quieres cancelar la venta #${transaction.folio}? Se liberará el inventario reservado.`;

        if (transaction.status === 'apartado') {
            message = `¿Seguro que quieres cancelar este apartado (#${transaction.folio})? No hay pagos registrados.`;
        } else if (transaction.status === 'por_entregar') {
            message = `¿Seguro que quieres cancelar este pedido (#${transaction.folio})? Se liberará el inventario reservado.`;
        }

        confirm.require({
            message,
            header: 'Confirmar cancelación',
            icon: 'pi pi-exclamation-triangle',
            acceptClass: 'p-button-danger',
            acceptLabel: 'Sí, cancelar',
            rejectLabel: 'No',
            accept: () => {
                router.post(route('transactions.cancel', transaction.id), {}, { preserveScroll: true });
            },
        });
        return;
    }

    isCancellationModalVisible.value = true;
};
// --- HELPERS DE FORMATO ---
const getChannelConfig = (channel) => {
    const map = {
        punto_de_venta: { icon: 'pi pi-shop', severity: 'info', label: 'Punto de venta' },
        tienda_en_linea: { icon: 'pi pi-shopping-cart', severity: 'success', label: 'Tienda en línea' },
        orden_de_servicio: { icon: 'pi pi-wrench', severity: 'warn', label: 'Orden de servicio' },
        cotizacion: { icon: 'pi pi-file-check', severity: 'secondary', label: 'Cotización' },
        manual: { icon: 'pi pi-pen-to-square', severity: 'secondary', label: 'Manual' },
        abono_a_saldo: { icon: 'pi pi-wallet', severity: 'success', label: 'Abono a saldo' },
        whatsapp: { icon: 'pi pi-whatsapp', severity: 'success', label: 'WhatsApp' },
    };

    if (!channel) return { icon: 'pi pi-tag', severity: 'secondary', label: 'Desconocido' };

    return map[channel] || { icon: 'pi pi-tag', severity: 'secondary', label: channel.replace(/_/g, ' ') };
};

const getStatusSeverity = (status) => {
    const map = {
        completado: 'success', pendiente: 'warn', cancelado: 'danger',
        reembolsado: 'info', apartado: 'warn', por_entregar: 'info',
        en_ruta: 'info', entregado_por_pagar: 'warn', cambiado: 'secondary',
    };
    return map[status] || 'secondary';
};

const formatStatusLabel = (status) => {
    if (!status) return '';

    const text = status.replace(/_/g, ' ');

    return text.charAt(0).toUpperCase() + text.slice(1).toLowerCase();
};

const getOrderTagLabel = (data) => {
    const type = data.contact_info?.type;

    if (type === 'comanda') return 'Comanda';
    if (type === 'pedido') return 'Pedido';

    // Fallback para registros anteriores al guardado del tipo.
    const pedidoStatuses = ['por_entregar', 'en_ruta', 'entregado_por_pagar'];

    if (pedidoStatuses.includes(data.status) || data.delivery_date) return 'Pedido';

    return 'Comanda';
};

const isOrderLike = (data) => data.delivery_date
    || ['por_entregar', 'en_ruta', 'entregado_por_pagar'].includes(data.status)
    || !!data.contact_info?.type;

const formatDate = (dateString) => {
    if (!dateString) return '';

    try {
        return new Date(dateString).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
    } catch (error) {
        return dateString;
    }
};

const formatCurrency = (value) => {
    if (value === null || value === undefined) return '';
    const numberValue = Number(value);
    if (Number.isNaN(numberValue)) return '';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(numberValue);
};

// Fecha compacta para las tarjetas móviles: "12 nov · 10:32".
const formatCompactDate = (dateString) => {
    if (!dateString) return '';

    try {
        const date = new Date(dateString);
        const day = date.toLocaleDateString('es-MX', { day: '2-digit', month: 'short' });
        const time = date.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });

        return `${day} · ${time}`;
    } catch (error) {
        return dateString;
    }
};

// Punto de estatus animado por estado (Tesla UI: indicador vivo con glow).
const STATUS_DOT_CLASS = {
    completado: 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]',
    pendiente: 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]',
    apartado: 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]',
    entregado_por_pagar: 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]',
    por_entregar: 'bg-sky-500 shadow-[0_0_8px_rgba(14,165,233,0.7)]',
    en_ruta: 'bg-sky-500 shadow-[0_0_8px_rgba(14,165,233,0.7)]',
    cancelado: 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.7)]',
    reembolsado: 'bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.7)]',
    cambiado: 'bg-gray-400',
};

const statusDotClass = (status) => STATUS_DOT_CLASS[status] || 'bg-gray-400';

// Las ventas anuladas se atenúan para no competir visualmente con las activas.
const VOIDED_STATUSES = ['cancelado', 'reembolsado', 'cambiado'];

const isVoidedTransaction = (transaction) => VOIDED_STATUSES.includes(transaction.status);
</script>
<template>
    <AppLayout title="Historial de ventas">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Historial de ventas" />

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por folio o cliente..."
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                @update:sort-value="sortValue = $event"
                :show-filters="true"
                @open-filters="isFiltersOpen = true"
            >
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

            <FilterPanel
                v-model:visible="isFiltersOpen"
                title="Filtros de ventas"
                :active-count="activeFilterCount"
                @clear="clearFilters"
                @apply="isFiltersOpen = false"
            >
                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Estatus</label>
                    <Select
                        :modelValue="filterValues.status"
                        :options="statuses"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todos los estatus"
                        showClear
                        :pt="selectPt"
                        @update:modelValue="setFilter('status', $event)"
                    />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Desde</label>
                    <DatePicker
                        :modelValue="parseDateParam(filterValues.date_start)"
                        :manualInput="false"
                        placeholder="Fecha inicial"
                        showButtonBar
                        :pt="{ input: { root: { class: 'transition-colors w-full' } } }"
                        @update:modelValue="setFilter('date_start', toDateParam($event))"
                    />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Hasta</label>
                    <DatePicker
                        :modelValue="parseDateParam(filterValues.date_end)"
                        :manualInput="false"
                        placeholder="Fecha final"
                        showButtonBar
                        :pt="{ input: { root: { class: 'transition-colors w-full' } } }"
                        @update:modelValue="setFilter('date_end', toDateParam($event))"
                    />
                </div>
            </FilterPanel>
            <!-- Tabla de ventas (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="transactions.data"
                    v-model:selection="selectedTransactions"
                    lazy
                    paginator
                    :totalRecords="transactions.total"
                    :rows="transactions.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 62rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} ventas"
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

                    <Column field="created_at" header="Fecha y hora" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ formatDate(data.created_at) }}</span>
                        </template>
                    </Column>

                    <Column field="customer.name" header="Cliente" sortable style="min-width: 15rem">
                        <template #body="{ data }">
                            <div v-if="data.customer" class="flex items-center gap-2 min-w-0">
                                <Link :href="route('customers.show', data.customer.id)"
                                    class="font-medium text-gray-900 dark:text-white hover:text-accent-orange-strong transition-colors truncate">
                                    {{ data.customer.name }}
                                </Link>
                                <Tag v-if="isOrderLike(data)" severity="info" :value="getOrderTagLabel(data)" :pt="tagPt" />
                            </div>
                            <div v-else-if="data.contact_info?.name" class="flex items-center gap-2 min-w-0">
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.contact_info.name }}</span>
                                <Tag v-if="data.channel !== 'tienda_en_linea'" severity="info" :value="getOrderTagLabel(data)" :pt="tagPt" />
                            </div>
                            <span v-else class="text-sm text-gray-500 italic">Público en general</span>
                        </template>
                    </Column>

                    <Column field="channel" header="Canal" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <Tag :value="getChannelConfig(data.channel).label"
                                :icon="getChannelConfig(data.channel).icon"
                                :severity="getChannelConfig(data.channel).severity"
                                :pt="tagPt" />
                        </template>
                    </Column>
                    <Column field="total" header="Total" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-0.5">
                                <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white">{{ formatCurrency(data.total) }}</span>
                                <span v-if="Number(data.remaining_due) > 0.01" class="text-2xs font-bold text-amber-600 dark:text-amber-400">
                                    Saldo {{ formatCurrency(data.remaining_due) }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="status" header="Estatus" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <Tag :value="formatStatusLabel(data.status)" :severity="getStatusSeverity(data.status)" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column field="user.name" header="Cajero" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400 truncate">{{ data.user?.name || 'N/A' }}</span>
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
                                aria-controls="transaction-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-receipt" message="No hay ventas que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>
            <!-- Tarjetas de venta (móvil) -->
            <TableCardList
                :items="transactions.data"
                :paginator="transactions"
                empty-icon="pi pi-receipt"
                empty-message="No hay ventas que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: transaction }">
                    <article :class="{ 'opacity-60': isVoidedTransaction(transaction) }" @click="openTransaction(transaction)">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-1.5 h-1.5 shrink-0 rounded-full animate-pulse" :class="statusDotClass(transaction.status)"></span>
                                <div class="min-w-0">
                                    <p class="font-mono text-xs font-bold text-gray-900 dark:text-white m-0 truncate">{{ transaction.folio }}</p>
                                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-0.5 truncate">
                                        {{ formatCompactDate(transaction.created_at) }}
                                    </p>
                                </div>
                            </div>
                            <Tag :value="formatStatusLabel(transaction.status)" :severity="getStatusSeverity(transaction.status)"
                                :pt="tagPt" class="shrink-0" />
                        </div>

                        <div class="mt-3 flex items-center gap-2 min-w-0">
                            <i class="pi pi-user !text-xs text-gray-400 shrink-0"></i>
                            <Link v-if="transaction.customer" :href="route('customers.show', transaction.customer.id)"
                                class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate hover:text-accent-orange-strong transition-colors"
                                @click.stop>{{ transaction.customer.name }}</Link>
                            <span v-else-if="transaction.contact_info?.name"
                                class="text-sm font-medium text-gray-900 dark:text-white truncate">
                                {{ transaction.contact_info.name }}
                            </span>
                            <span v-else class="text-sm italic text-gray-500 truncate">Público en general</span>
                            <Tag v-if="isOrderLike(transaction)" severity="info" :value="getOrderTagLabel(transaction)" :pt="tagPt" class="shrink-0" />
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-end justify-between gap-3">
                            <div class="min-w-0 overflow-hidden">
                                <Tag :value="getChannelConfig(transaction.channel).label"
                                    :icon="getChannelConfig(transaction.channel).icon"
                                    :severity="getChannelConfig(transaction.channel).severity"
                                    :pt="tagPt" />
                                <p v-if="transaction.user?.name"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-1.5 truncate">
                                    Atendió: {{ transaction.user.name }}
                                </p>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Total</p>
                                <p class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0">{{ formatCurrency(transaction.total) }}</p>
                                <p v-if="Number(transaction.remaining_due) > 0.01"
                                    class="text-2xs font-bold text-amber-600 dark:text-amber-400 m-0 mt-0.5">
                                    Saldo {{ formatCurrency(transaction.remaining_due) }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-3 flex items-center gap-1.5" @click.stop>
                            <Button v-if="hasPermission('transactions.see_details')" label="Ver detalle" icon="pi pi-eye"
                                size="small" outlined severity="secondary" class="flex-1 !justify-center"
                                @click="openTransaction(transaction)" />
                            <Button v-if="hasPermission('pos.access')" icon="pi pi-print" text rounded
                                class="!w-9 !h-9" aria-label="Imprimir" @click="openPrintModal(transaction)" />
                            <Button icon="pi pi-ellipsis-v" text rounded class="!w-9 !h-9"
                                aria-label="Más acciones" @click="toggleMenu($event, transaction)" />
                        </div>
                    </article>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-receipt" message="No hay ventas que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="menu" id="transaction-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>

        <PrintModal v-if="printDataSource" v-model:visible="isPrintModalVisible" :data-source="printDataSource"
            :available-templates="availableTemplates" />

        <TransactionDrawer v-model:visible="isDrawerVisible" :transaction="drawerTransaction" />

        <TransactionCancellationModal
            v-model:visible="isCancellationModalVisible"
            :transaction="selectedTransactionForMenu"
            :active-session="activeSession"
            :bank-accounts="userBankAccounts"
        />

        <!-- Escáner de folios por cámara (móvil) -->
        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedCode" />
    </AppLayout>
</template>
