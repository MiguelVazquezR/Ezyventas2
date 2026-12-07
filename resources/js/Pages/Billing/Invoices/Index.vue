<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/Composables';
import { useConfirm } from 'primevue/useconfirm';
import AcceptRejectModal from './Partials/AcceptRejectModal.vue';
import CancelInvoiceModal from './Partials/CancelInvoiceModal.vue';
import StampOldDateDialog from './Partials/StampOldDateDialog.vue';
import TutorialHelp from '@/Components/Tutorial/TutorialHelp.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import FilterPanel from '@/Components/Tables/FilterPanel.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, menuPt, selectPt, tagPt } from '@/Components/Tables/pt';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    invoices: Object,
    filters: Object,
    fiscalProfiles: Array,
    hasFiscalProfiles: Boolean,
});

const { hasPermission } = usePermissions();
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
    clearFilters,
    resetAll,
} = useTableQuery({
    routeName: 'billing.invoices.index',
    filters: props.filters,
    defaults: { status: null, payment_method: null, fiscal_profile_id: null },
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const isFiltersOpen = ref(false);

const sortOptions = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Más antiguas', value: 'created_at:asc' },
    { label: 'Total mayor', value: 'total:desc' },
    { label: 'Total menor', value: 'total:asc' },
];

// Los valores del filtro son los del enum InvoiceStatus, que es lo que consulta
// el controlador.
const statusOptions = [
    { label: 'Todas las facturas', value: null },
    { label: 'Pre-factura', value: 'borrador' },
    { label: 'Pendiente', value: 'pendiente' },
    { label: 'Timbrada', value: 'certificada' },
    { label: 'En verificación', value: 'en_verificacion' },
    { label: 'Cancelación pendiente', value: 'cancelacion_pendiente' },
    { label: 'Cancelada', value: 'cancelada' },
];

// Método de pago CFDI 4.0 (MetodoPago)
const paymentMethodOptions = [
    { label: 'Todos los métodos', value: null },
    { label: 'PUE — Pago en una sola exhibición', value: 'PUE' },
    { label: 'PPD — Pago en parcialidades o diferido', value: 'PPD' },
];

// Emisores fiscales disponibles para filtrar.
const fiscalProfileOptions = computed(() => [
    { label: 'Todos los emisores', value: null },
    ...(props.fiscalProfiles ?? []).map((fiscalProfile) => ({
        label: `${fiscalProfile.razon_social} (${fiscalProfile.rfc})`,
        value: fiscalProfile.id,
    })),
]);

// Modal único de "fecha de emisión vencida" (>72 h) — compartido con Show y
// la edición de la prefactura. Abre con la factura seleccionada.
const showOldStampDialog = ref(false);
const stampTargetInvoice = ref(null);

function stampTargetWithToday() {
    const invoice = stampTargetInvoice.value;
    if (!invoice) return;
    showOldStampDialog.value = false;
    router.post(route('billing.invoices.stamp', invoice.id), { change_date: true });
}

function editStampTargetDraft() {
    const invoice = stampTargetInvoice.value;
    if (!invoice) return;
    showOldStampDialog.value = false;
    router.get(route('billing.invoices.edit', invoice.id));
}
// --- HELPERS DE FORMATO ---
const formatCurrency = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);

const truncateUuid = (uuid) => {
    if (!uuid) return '—';
    return uuid.length > 16 ? uuid.slice(0, 8) + '...' + uuid.slice(-8) : uuid;
};

const statusSeverity = (status) => {
    const map = {
        borrador: 'info',
        pendiente: 'secondary',
        certificada: 'success',
        en_verificacion: 'warn',
        cancelacion_pendiente: 'warn',
        cancelada: 'danger',
        no_solicitada: 'secondary',
        solicitada: 'info',
        generada: 'success',
    };
    return map[status] || 'secondary';
};

const statusLabel = (status) => {
    const map = {
        borrador: 'Pre-factura',
        pendiente: 'Pendiente',
        certificada: 'Timbrada',
        en_verificacion: 'En verificación',
        cancelacion_pendiente: 'Cancelación pendiente',
        cancelada: 'Cancelada',
        no_solicitada: 'No solicitada',
        solicitada: 'Solicitada',
        generada: 'Generada',
    };
    return map[status] || status;
};

const statusDotClass = (status) => {
    if (status === 'certificada' || status === 'generada') return 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.6)]';
    if (status === 'cancelada') return 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.6)]';
    if (status === 'cancelacion_pendiente') return 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.6)] animate-pulse';
    return 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.6)]';
};

// TipoDeComprobante CFDI 4.0
const tipoComprobanteLabel = (type) => {
    const map = { I: 'Ingreso', E: 'Egreso', P: 'Pago', T: 'Traslado', N: 'Nómina' };
    return map[type] || type || '—';
};

const tipoComprobanteSeverity = (type) => {
    const map = { I: 'info', E: 'warn', P: 'success', T: 'secondary', N: 'danger' };
    return map[type] || 'secondary';
};

const paymentMethodSeverity = (method) => {
    const map = { PUE: 'info', PPD: 'warn' };
    return map[method] || 'secondary';
};

const rowClass = (data) => {
    if (data.status === 'cancelada') return 'opacity-60';
    if (data.status === 'cancelacion_pendiente') return 'bg-amber-50/30 dark:bg-amber-900/10';
    return '';
};

// --- ARCHIVOS ---
const openUrl = (url) => { if (url) window?.open(url, '_blank'); };

const downloadFile = (url) => {
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = '';
    document.body.appendChild(anchor);
    anchor.click();
    document.body.removeChild(anchor);
};

// --- MENÚS ---
const menuRef = ref(null);
const selectedInvoice = ref(null);
const items = ref([]);
const cancelModalRef = ref(null);
const acceptRejectModalRef = ref(null);

const headerMenu = ref(null);
const toggleHeaderMenu = (event) => headerMenu.value?.toggle(event);

const headerMenuItems = computed(() => {
    const menuItems = [
        {
            label: 'Configuración fiscal',
            icon: 'pi pi-cog',
            command: () => router.get(route('billing.settings.index')),
        },
    ];

    if (hasPermission('invoices.cancel')) {
        menuItems.push({
            label: 'Responder cancelación',
            icon: 'pi pi-inbox',
            command: () => acceptRejectModalRef.value?.open(),
        });
    }

    return menuItems;
});
// Un borrador con más de 72 h ya no se puede timbrar con su fecha original
// (regla del SAT). Usa la fecha de emisión efectiva (issued_at ?? created_at).
const isOldDraft = (invoice) => {
    const date = new Date(invoice.issued_at || invoice.created_at);
    if (Number.isNaN(date.getTime())) return false;
    return (Date.now() - date.getTime()) / (1000 * 60 * 60) > 72;
};

const toggleMenu = (event, invoice) => {
    selectedInvoice.value = invoice;

    const isDraft = invoice.status === 'borrador' || invoice.status === 'pendiente';
    const isCertified = invoice.status === 'certificada';

    const options = [
        {
            label: 'Ver detalle',
            icon: 'pi pi-eye',
            command: () => router.get(route('billing.invoices.show', invoice.id)),
        },
        {
            label: 'Ver PDF',
            icon: 'pi pi-file-pdf',
            command: () => window?.open(route('billing.invoices.pdf', invoice.id), '_blank'),
        },
    ];

    if (isDraft) {
        options.push({
            label: 'Editar prefactura',
            icon: 'pi pi-pencil',
            command: () => router.get(route('billing.invoices.edit', invoice.id)),
        });
        options.push({
            label: 'Timbrar factura',
            icon: 'pi pi-check-circle',
            command: () => {
                if (isOldDraft(invoice)) {
                    stampTargetInvoice.value = invoice;
                    showOldStampDialog.value = true;
                    return;
                }

                confirm.require({
                    message: '¿Timbrar factura? La factura se registrará y validará ante el SAT.',
                    header: 'Timbrar factura',
                    icon: 'pi pi-shield',
                    acceptLabel: 'Timbrar',
                    rejectLabel: 'Cancelar',
                    rejectClass: 'p-button-outlined',
                    accept: () => router.post(route('billing.invoices.stamp', invoice.id)),
                });
            },
        });
        options.push({
            label: 'Eliminar prefactura',
            icon: 'pi pi-trash',
            command: () => {
                confirm.require({
                    message: '¿Eliminar esta prefactura? Esta acción no se puede deshacer.',
                    header: 'Eliminar prefactura',
                    icon: 'pi pi-exclamation-triangle',
                    acceptLabel: 'Eliminar',
                    rejectLabel: 'Cancelar',
                    acceptClass: 'p-button-danger',
                    accept: () => router.delete(route('billing.invoices.destroy', invoice.id)),
                });
            },
        });
    }

    if (isCertified) {
        options.push({
            label: 'Solicitar cancelación',
            icon: 'pi pi-times-circle',
            command: () => cancelModalRef.value?.open(),
        });
    }

    items.value = options;
    menuRef.value?.toggle(event);
};

const onRowClick = (event) => {
    router.get(route('billing.invoices.show', event.data.id));
};

const openInvoice = (invoice) => router.get(route('billing.invoices.show', invoice.id));
</script>
<template>
    <AppLayout title="Facturas">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Lista de facturas">
                <template #actions>
                    <TutorialHelp module="billing" default-section="facturas" />
                    <Button
                        v-if="hasPermission('invoices.create')"
                        label="Emitir factura"
                        icon="pi pi-plus"
                        severity="warning"
                        class="flex-grow md:flex-none"
                        @click="router.get(route('billing.invoices.create'))"
                    />
                    <Button
                        label="Opciones"
                        icon="pi pi-chevron-down"
                        iconPos="right"
                        severity="warning"
                        class="flex-grow md:flex-none"
                        aria-haspopup="true"
                        aria-controls="invoice-toolbar-menu"
                        @click="toggleHeaderMenu"
                    />
                </template>
            </PageHeader>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por folio, cliente, razón social, RFC o UUID..."
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                @update:sort-value="sortValue = $event"
                @open-filters="isFiltersOpen = true"
            />

            <FilterPanel
                v-model:visible="isFiltersOpen"
                title="Filtros de facturas"
                :active-count="activeFilterCount"
                @clear="clearFilters"
                @apply="isFiltersOpen = false"
            >
                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Estado</label>
                    <Select
                        :modelValue="filterValues.status"
                        :options="statusOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todas las facturas"
                        showClear
                        :pt="selectPt"
                        @update:modelValue="setFilter('status', $event)"
                    />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Método de pago</label>
                    <Select
                        :modelValue="filterValues.payment_method"
                        :options="paymentMethodOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todos los métodos"
                        showClear
                        :pt="selectPt"
                        @update:modelValue="setFilter('payment_method', $event)"
                    />
                </div>

                <div v-if="fiscalProfiles && fiscalProfiles.length > 1" class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Emisor fiscal</label>
                    <Select
                        :modelValue="filterValues.fiscal_profile_id"
                        :options="fiscalProfileOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todos los emisores"
                        showClear
                        :pt="selectPt"
                        @update:modelValue="setFilter('fiscal_profile_id', $event)"
                    />
                </div>
            </FilterPanel>
            <!-- Tabla de facturas (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="invoices.data"
                    lazy
                    paginator
                    :totalRecords="invoices.total"
                    :rows="invoices.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 64rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} facturas"
                    :rowClass="rowClass"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                    @row-click="onRowClick"
                >
                    <Column field="folio" header="Folio" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(data.status)"></span>
                                <div class="flex flex-col min-w-0">
                                    <span class="font-mono text-xs font-bold text-gray-700 dark:text-gray-300 truncate">
                                        {{ data.series ? data.series + ' ' : '' }}{{ data.folio }}
                                    </span>
                                    <span v-if="data.series" class="text-2xs uppercase tracking-widest text-gray-500">
                                        Serie {{ data.series }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column field="tipo_comprobante" header="Tipo" style="min-width: 11rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <Tag :value="tipoComprobanteLabel(data.tipo_comprobante)"
                                    :severity="tipoComprobanteSeverity(data.tipo_comprobante)" :pt="tagPt" />
                                <Tag v-if="data.tipo_comprobante === 'I' && data.payment_method"
                                    :value="data.payment_method"
                                    :severity="paymentMethodSeverity(data.payment_method)" :pt="tagPt" />
                            </div>
                        </template>
                    </Column>

                    <Column field="receiver_legal_name" header="Razón social" sortable style="min-width: 16rem">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.receiver_legal_name }}</span>
                                <span v-if="data.customer" class="text-2xs uppercase tracking-widest text-gray-500 truncate">
                                    {{ data.customer.name || data.customer.company_name }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="receiver_rfc" header="RFC" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-mono text-xs text-gray-600 dark:text-gray-400">{{ data.receiver_rfc }}</span>
                        </template>
                    </Column>
                    <Column v-if="fiscalProfiles && fiscalProfiles.length > 1" field="fiscal_profile_id" header="Emisor" style="min-width: 13rem">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.fiscal_profile?.razon_social }}</span>
                                <span class="text-2xs uppercase tracking-widest text-gray-500">{{ data.fiscal_profile?.rfc }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column field="uuid" header="UUID" sortable style="min-width: 12rem">
                        <template #body="{ data }">
                            <span v-if="data.uuid" class="font-mono text-xs text-gray-600 dark:text-gray-400 cursor-copy"
                                :title="data.uuid">
                                {{ truncateUuid(data.uuid) }}
                            </span>
                            <span v-else class="text-sm text-gray-500 italic">Pendiente de timbrado</span>
                        </template>
                    </Column>

                    <Column field="total" header="Total" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white">{{ formatCurrency(data.total) }}</span>
                        </template>
                    </Column>

                    <Column field="status" header="Estado" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <Tag :value="statusLabel(data.status)" :severity="statusSeverity(data.status)" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column headerStyle="width: 9rem; text-align: center">
                        <template #body="{ data }">
                            <div class="flex items-center justify-center gap-1" @click.stop>
                                <Button icon="pi pi-file-pdf" text rounded class="!w-8 !h-8"
                                    v-tooltip.top="'Ver PDF'" @click="openUrl(route('billing.invoices.pdf', data.id))" />
                                <Button v-if="data.xml_url" icon="pi pi-download" text rounded class="!w-8 !h-8"
                                    v-tooltip.top="'Descargar XML'" @click="downloadFile(route('billing.invoices.xml', data.id))" />
                                <span v-else class="w-8 h-8 shrink-0"></span>
                                <Button icon="pi pi-ellipsis-v" text rounded class="!w-8 !h-8"
                                    aria-haspopup="true" aria-controls="invoice-overlay-menu"
                                    v-tooltip.top="'Más acciones'" @click="toggleMenu($event, data)" />
                            </div>
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-receipt" message="No se encontraron facturas emitidas con los filtros actuales.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>
            <!-- Tarjetas de facturas (móvil) -->
            <TableCardList
                :items="invoices.data"
                :paginator="invoices"
                empty-icon="pi pi-receipt"
                empty-message="No se encontraron facturas emitidas con los filtros actuales."
                @page="onPage"
            >
                <template #item="{ item: invoice }">
                    <div :class="rowClass(invoice)" @click="openInvoice(invoice)">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(invoice.status)"></span>
                                <div class="flex flex-col min-w-0">
                                    <span class="font-mono text-xs font-bold text-gray-900 dark:text-white truncate">
                                        {{ invoice.series ? invoice.series + ' ' : '' }}{{ invoice.folio }}
                                    </span>
                                    <span class="text-2xs uppercase tracking-widest text-gray-500 truncate">
                                        {{ invoice.receiver_legal_name || 'Sin razón social' }}
                                    </span>
                                </div>
                            </div>
                            <Tag :value="statusLabel(invoice.status)" :severity="statusSeverity(invoice.status)" :pt="tagPt" class="shrink-0" />
                        </div>

                        <div class="mt-3 flex items-center justify-between gap-3">
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">RFC</span>
                                <span class="font-mono text-xs text-gray-600 dark:text-gray-400">{{ invoice.receiver_rfc || '—' }}</span>
                            </div>
                            <div class="flex items-center gap-1.5 flex-wrap justify-end shrink-0">
                                <Tag :value="tipoComprobanteLabel(invoice.tipo_comprobante)"
                                    :severity="tipoComprobanteSeverity(invoice.tipo_comprobante)" :pt="tagPt" />
                                <Tag v-if="invoice.tipo_comprobante === 'I' && invoice.payment_method"
                                    :value="invoice.payment_method" :severity="paymentMethodSeverity(invoice.payment_method)" :pt="tagPt" />
                            </div>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-between gap-3">
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Total</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(invoice.total) }}</span>
                            </div>
                            <div class="flex items-center gap-1 shrink-0" @click.stop>
                                <Button icon="pi pi-file-pdf" text rounded class="!w-9 !h-9"
                                    aria-label="Ver PDF" @click="openUrl(route('billing.invoices.pdf', invoice.id))" />
                                <Button v-if="invoice.xml_url" icon="pi pi-download" text rounded class="!w-9 !h-9"
                                    aria-label="Descargar XML" @click="downloadFile(route('billing.invoices.xml', invoice.id))" />
                                <Button icon="pi pi-ellipsis-v" text rounded class="!w-9 !h-9"
                                    aria-label="Más acciones" @click="toggleMenu($event, invoice)" />
                            </div>
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-receipt" message="No se encontraron facturas emitidas con los filtros actuales.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="headerMenu" id="invoice-toolbar-menu" :model="headerMenuItems" :popup="true" :pt="menuPt" />
            <Menu ref="menuRef" id="invoice-overlay-menu" :model="items" :popup="true" :pt="menuPt" />
        </div>

        <CancelInvoiceModal
            v-if="selectedInvoice"
            ref="cancelModalRef"
            :invoice="selectedInvoice"
            @success="router.reload()"
        />

        <AcceptRejectModal ref="acceptRejectModalRef" :fiscal-profiles="fiscalProfiles" />

        <!-- Modal único: fecha de emisión vencida (>72 h) → timbrar hoy / editar fecha -->
        <StampOldDateDialog
            v-model:visible="showOldStampDialog"
            @stamp-today="stampTargetWithToday"
            @edit="editStampTargetDraft"
        />
    </AppLayout>
</template>
