<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AppLayout from '@/Layouts/AppLayout.vue';
import QuoteDrawerDetail from './Partials/QuoteDrawerDetail.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { compactDataTablePt, dataTablePt, drawerPt, menuPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    quotes: Object,
    filters: Object,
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
    onSort,
    onPage,
    setFilter,
    resetAll,
} = useTableQuery({
    routeName: 'quotes.index',
    filters: props.filters,
    defaults: { status: null },
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const statusTabs = computed(() => [
    { label: `Todas (${props.statusCounts.all ?? 0})`, value: null },
    { label: `Borradores (${props.statusCounts.borrador ?? 0})`, value: 'borrador' },
    { label: `Enviadas (${props.statusCounts.enviado ?? 0})`, value: 'enviado' },
    { label: `Autorizadas (${props.statusCounts.autorizada ?? 0})`, value: 'autorizada' },
    { label: `Ventas generadas (${props.statusCounts.venta_generada ?? 0})`, value: 'venta_generada' },
]);

const sortOptions = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Vencimiento más próximo', value: 'expiry_date:asc' },
    { label: 'Total mayor', value: 'total_amount:desc' },
    { label: 'Folio (A-Z)', value: 'folio:asc' },
    { label: 'Cliente (A-Z)', value: 'customer.name:asc' },
];

// --- ESTADO DE SELECCIÓN, MENÚS Y MODALES ---
const selectedQuotes = ref([]);
const expandedRows = ref({});

const isDrawerVisible = ref(false);
const selectedQuoteForDrawer = ref(null);

const headerMenu = ref();
const toggleHeaderMenu = (event) => headerMenu.value.toggle(event);

const splitButtonItems = ref([
    {
        label: 'Exportar cotizaciones',
        icon: 'pi pi-download',
        command: () => { window.location.href = route('import-export.quotes.export'); },
    },
]);

const menu = ref();
const selectedQuoteForMenu = ref(null);

// --- ACCIONES ---
const deleteSingleQuote = () => {
    if (!selectedQuoteForMenu.value) return;

    const quoteToDelete = selectedQuoteForMenu.value;

    confirm.require({
        message: `¿Estás seguro de que quieres eliminar la cotización #${quoteToDelete.folio}?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('quotes.destroy', quoteToDelete.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedQuotes.value = selectedQuotes.value.filter((quote) => quote.id !== quoteToDelete.id);
                    if (selectedQuoteForDrawer.value?.id === quoteToDelete.id) {
                        isDrawerVisible.value = false;
                    }
                },
            });
        },
    });
};

const deleteSelectedQuotes = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar las ${selectedQuotes.value.length} cotizaciones seleccionadas?`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedQuotes.value.map((quote) => quote.id);

            router.post(route('quotes.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => {
                    selectedQuotes.value = [];
                    isDrawerVisible.value = false;
                },
                preserveScroll: true,
            });
        },
    });
};

const convertToSale = () => {
    if (!selectedQuoteForMenu.value) return;

    confirm.require({
        message: 'Se creará una nueva venta con los datos de esta cotización. El estatus cambiará a "Venta generada". ¿Deseas continuar?',
        header: 'Confirmar conversión a venta',
        icon: 'pi pi-dollar',
        acceptClass: 'p-button-success',
        acceptLabel: 'Sí, convertir',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.post(route('quotes.convertToSale', selectedQuoteForMenu.value.id), {}, {
                preserveScroll: true,
                onSuccess: () => {
                    selectedQuoteForMenu.value = null;
                    isDrawerVisible.value = false;
                },
            });
        },
    });
};

const cancelSale = () => {
    if (!selectedQuoteForMenu.value) return;

    confirm.require({
        message: 'Esta acción cancelará la venta asociada (marcando la transacción como cancelada/reembolsada) y devolverá el stock al inventario. ¿Estás seguro?',
        header: 'Confirmar cancelación de venta',
        icon: 'pi pi-times-circle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, cancelar',
        rejectLabel: 'Volver',
        accept: () => {
            router.patch(route('quotes.updateStatus', selectedQuoteForMenu.value.id), { status: 'cancelada' }, {
                preserveScroll: true,
                onSuccess: () => {
                    selectedQuoteForMenu.value = null;
                    isDrawerVisible.value = false;
                },
            });
        },
    });
};

// El menú se arma en cada apertura para reflejar el estatus de la cotización.
const menuItems = ref([]);

const toggleMenu = (event, data) => {
    selectedQuoteForMenu.value = data;

    const quote = data;
    const items = [];

    items.push({
        label: 'Ver detalles',
        icon: 'pi pi-eye',
        command: () => router.get(route('quotes.show', quote.id)),
        visible: hasPermission('quotes.see_details'),
    });

    if (canEditQuote(quote)) {
        items.push({
            label: 'Editar cotización',
            icon: 'pi pi-pencil',
            command: () => router.get(route('quotes.edit', quote.id)),
            visible: hasPermission('quotes.edit'),
        });
    }

    if (quote.status === 'autorizada' && !quote.transaction_id) {
        items.push({
            label: 'Convertir a venta',
            icon: 'pi pi-dollar',
            command: convertToSale,
            visible: hasPermission('quotes.create_sale'),
        });
    }

    if (quote.status === 'venta_generada') {
        items.push({
            label: 'Cancelar venta',
            icon: 'pi pi-times-circle',
            class: 'text-orange-500',
            command: cancelSale,
            visible: hasPermission('quotes.change_status'),
        });
    }

    items.push({ separator: true });

    if (quote.status !== 'venta_generada') {
        items.push({
            label: 'Eliminar',
            icon: 'pi pi-trash',
            class: 'text-red-500',
            command: deleteSingleQuote,
            visible: hasPermission('quotes.delete'),
        });
    }

    menuItems.value = items;
    menu.value.toggle(event);
};

// --- HELPERS DE FORMATO Y ESTATUS ---
const getStatusSeverity = (status) => {
    const map = {
        borrador: 'secondary',
        enviado: 'info',
        autorizada: 'success',
        rechazada: 'danger',
        venta_generada: 'success',
        expirada: 'warn',
        cancelada: 'danger',
    };

    return map[status] || 'secondary';
};

const formatDate = (dateString) => {
    if (!dateString) return 'N/A';

    const date = new Date(dateString);
    const userTimezoneOffset = date.getTimezoneOffset() * 60000;

    return new Date(date.getTime() + userTimezoneOffset).toLocaleDateString('es-MX', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

// Punto de telemetría del estatus para las tarjetas móviles.
const statusDotClass = (status) => {
    const map = {
        borrador: 'bg-gray-400',
        enviado: 'bg-sky-500 shadow-[0_0_8px_rgba(14,165,233,0.7)]',
        autorizada: 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]',
        venta_generada: 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]',
        expirada: 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]',
        rechazada: 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.7)]',
        cancelada: 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.7)]',
    };

    return map[status] || 'bg-gray-400';
};

const statusLabel = (status) => (status || '').replace('_', ' ');

// Una cotización es editable mientras no se haya convertido en venta.
const canEditQuote = (quote) => ['borrador', 'enviado', 'autorizada'].includes(quote?.status);

const openQuote = (quote) => {
    const clickAction = page.props.auth.preferences?.quote_table_row_click_action || 'Vista lateral con algunos detalles';

    if (clickAction === 'Redirección a vista de detalles') {
        router.get(route('quotes.show', quote.id));
    } else {
        selectedQuoteForDrawer.value = quote;
        isDrawerVisible.value = true;
    }
};

const onRowClick = (event) => {
    const target = event.originalEvent.target;

    // No abrir el drawer al usar botones, checkboxes, enlaces o el toggler de versiones.
    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox')
        || target.closest('.p-row-toggler') || target.closest('a')) {
        return;
    }

    openQuote(event.data);
};
</script>

<template>
    <Head title="Cotizaciones" />

    <AppLayout title="Cotizaciones">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Catálogo de cotizaciones">
                <template #actions>
                    <Button
                        v-if="hasPermission('quotes.create')"
                        label="Nueva cotización"
                        icon="pi pi-plus"
                        severity="warning"
                        class="flex-grow md:flex-none"
                        @click="router.get(route('quotes.create'))"
                    />
                    <Button
                        v-if="hasPermission('quotes.export')"
                        icon="pi pi-chevron-down"
                        severity="warning"
                        v-tooltip.top="'Exportar cotizaciones'"
                        @click="toggleHeaderMenu"
                    />
                </template>
            </PageHeader>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por folio o cliente..."
                :tabs="statusTabs"
                :active-tab="filterValues.status"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                :selected-count="selectedQuotes.length"
                :show-filters="false"
                @update:active-tab="setFilter('status', $event)"
                @update:sort-value="sortValue = $event"
                @clear-selection="selectedQuotes = []"
            >
                <template #bulk>
                    <Button
                        v-if="hasPermission('quotes.delete')"
                        label="Eliminar"
                        icon="pi pi-trash"
                        size="small"
                        severity="danger"
                        outlined
                        @click="deleteSelectedQuotes"
                    />
                </template>
            </TableToolbar>

            <!-- Tabla de cotizaciones (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="quotes.data"
                    v-model:selection="selectedQuotes"
                    v-model:expandedRows="expandedRows"
                    lazy
                    paginator
                    :totalRecords="quotes.total"
                    :rows="quotes.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 62rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} cotizaciones"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                    @row-click="onRowClick"
                >
                    <Column selectionMode="multiple" headerStyle="width: 3rem" />

                    <Column expander headerStyle="width: 3rem" />

                    <Column field="folio" header="Folio" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-bold text-gray-900 dark:text-gray-300">{{ data.folio }}</span>
                                <Tag
                                    v-if="data.versions && data.versions.length > 0"
                                    :value="`+${data.versions.length} ${data.versions.length > 1 ? 'versiones' : 'versión'}`"
                                    severity="secondary"
                                    :pt="tagPt"
                                />
                            </div>
                        </template>
                    </Column>

                    <Column field="customer.name" header="Cliente" sortable style="min-width: 16rem">
                        <template #body="{ data }">
                            <div v-if="data.customer">
                                <Link
                                    :href="route('customers.show', data.customer.id)"
                                    class="font-medium text-gray-900 dark:text-gray-100 hover:text-primary-500 transition-colors m-0 block w-max"
                                    @click.stop
                                >
                                    {{ data.customer.name }}
                                </Link>
                                <div
                                    v-if="data.recipient_name && data.recipient_name !== data.customer.name"
                                    class="text-2xs text-gray-500 uppercase tracking-widest mt-0.5"
                                >
                                    <i class="pi pi-user !text-3xs mr-1"></i>{{ data.recipient_name }}
                                </div>
                            </div>
                            <span v-else class="font-medium text-gray-900 dark:text-gray-100 m-0">
                                {{ data.recipient_name || 'N/A' }}
                            </span>
                        </template>
                    </Column>

                    <Column field="expiry_date" header="Vencimiento" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ formatDate(data.expiry_date) }}</span>
                        </template>
                    </Column>

                    <Column field="status" header="Estatus" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <Tag :value="statusLabel(data.status)" :severity="getStatusSeverity(data.status)" class="capitalize" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column field="total_amount" header="Total" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white">
                                {{ formatCurrency(data.total_amount) }}
                            </span>
                        </template>
                    </Column>

                    <Column headerStyle="width: 5rem; text-align: center">
                        <template #body="{ data }">
                            <Button
                                icon="pi pi-ellipsis-v"
                                text
                                rounded
                                class="!w-8 !h-8 !transition-colors"
                                aria-haspopup="true"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-file" message="No hay cotizaciones que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button
                                    label="Limpiar filtros"
                                    severity="secondary"
                                    outlined
                                    size="small"
                                    icon="pi pi-filter-slash"
                                    @click="resetAll"
                                />
                            </template>
                        </EmptyState>
                    </template>

                    <!-- Historial de versiones de la cotización -->
                    <template #expansion="{ data }">
                        <div
                            v-if="data.versions && data.versions.length > 0"
                            class="p-4 mx-4 my-2 bg-gray-50 dark:bg-[#1a1a1a] rounded-2xl border border-gray-200 dark:border-[#3a3a3a]"
                        >
                            <h4 class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-3">
                                Historial de versiones: {{ data.folio }}
                            </h4>

                            <DataTable :value="data.versions" @row-click.stop :pt="compactDataTablePt">
                                <Column field="folio" header="Folio" style="width: 10rem">
                                    <template #body="{ data: version }">
                                        <span class="font-mono text-xs text-gray-700 dark:text-gray-300">{{ version.folio }}</span>
                                    </template>
                                </Column>
                                <Column field="status" header="Estatus" style="width: 10rem">
                                    <template #body="{ data: version }">
                                        <Tag :value="statusLabel(version.status)" :severity="getStatusSeverity(version.status)" class="capitalize" :pt="tagPt" />
                                    </template>
                                </Column>
                                <Column field="total_amount" header="Total" style="width: 10rem">
                                    <template #body="{ data: version }">
                                        <span class="font-light tracking-tight text-sm text-gray-900 dark:text-white">
                                            {{ formatCurrency(version.total_amount) }}
                                        </span>
                                    </template>
                                </Column>
                                <Column headerStyle="width: 5rem; text-align: center">
                                    <template #body="{ data: version }">
                                        <Button
                                            icon="pi pi-eye"
                                            text
                                            rounded
                                            class="!w-8 !h-8 !transition-colors"
                                            v-tooltip.top="'Ver detalles'"
                                            @click.stop="router.get(route('quotes.show', version.id))"
                                        />
                                    </template>
                                </Column>
                            </DataTable>
                        </div>

                        <div
                            v-else
                            class="p-4 mx-4 my-2 bg-gray-50 dark:bg-[#1a1a1a] rounded-2xl border border-gray-200 dark:border-[#3a3a3a] text-center"
                        >
                            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Única versión</p>
                            <p class="text-sm text-gray-500 mt-1 m-0">Esta cotización no tiene variaciones registradas.</p>
                        </div>
                    </template>
                </DataTable>
            </div>

            <!-- Tarjetas de cotizaciones (móvil) -->
            <TableCardList
                :items="quotes.data"
                :paginator="quotes"
                empty-icon="pi pi-file"
                empty-message="No hay cotizaciones que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: quote }">
                    <div @click="openQuote(quote)">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 w-full">
                                <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(quote.status)"></span>
                                    <span class="font-mono text-xs font-bold text-gray-500 dark:text-gray-400 truncate">{{ quote.folio }}</span>
                                    <Tag
                                        v-if="quote.versions && quote.versions.length > 0"
                                        :value="`+${quote.versions.length} ${quote.versions.length > 1 ? 'versiones' : 'versión'}`"
                                        severity="secondary"
                                        :pt="tagPt"
                                    />
                                </div>

                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0 mt-1">
                                    {{ quote.customer?.name || quote.recipient_name || 'N/A' }}
                                </p>

                                <p
                                    v-if="quote.recipient_name && quote.recipient_name !== quote.customer?.name"
                                    class="text-2xs uppercase tracking-widest text-gray-500 truncate m-0 mt-0.5"
                                >
                                    <i class="pi pi-user !text-3xs mr-1"></i>{{ quote.recipient_name }}
                                </p>
                            </div>

                            <Checkbox v-model="selectedQuotes" :value="quote" @click.stop class="shrink-0 mt-0.5" />
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Total</span>
                                <span class="text-3xl font-light tracking-tight text-gray-900 dark:text-white">
                                    {{ formatCurrency(quote.total_amount) }}
                                </span>
                            </div>
                            <Tag :value="statusLabel(quote.status)" :severity="getStatusSeverity(quote.status)" class="capitalize" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span class="flex items-center gap-1" v-tooltip.top="'Fecha de vencimiento'">
                                <i class="pi pi-calendar-clock !text-2xs"></i>Vence {{ formatDate(quote.expiry_date) }}
                            </span>
                            <span v-if="quote.transaction_id" class="flex items-center gap-1 min-w-0">
                                <i class="pi pi-shopping-cart !text-2xs"></i>
                                <span class="truncate">Venta vinculada</span>
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1" @click.stop>
                            <Button
                                v-if="hasPermission('quotes.see_details')"
                                icon="pi pi-eye"
                                text
                                rounded
                                size="small"
                                class="!w-9 !h-9"
                                v-tooltip.top="'Ver detalle'"
                                @click="openQuote(quote)"
                            />
                            <Button
                                v-if="hasPermission('quotes.edit') && canEditQuote(quote)"
                                icon="pi pi-pencil"
                                text
                                rounded
                                size="small"
                                class="!w-9 !h-9"
                                v-tooltip.top="'Editar cotización'"
                                @click="router.get(route('quotes.edit', quote.id))"
                            />
                            <Button
                                icon="pi pi-ellipsis-v"
                                text
                                rounded
                                size="small"
                                class="!w-9 !h-9"
                                aria-haspopup="true"
                                v-tooltip.top="'Más acciones'"
                                @click="toggleMenu($event, quote)"
                            />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-file" message="No hay cotizaciones que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button
                                label="Limpiar filtros"
                                severity="secondary"
                                outlined
                                size="small"
                                icon="pi pi-filter-slash"
                                @click="resetAll"
                            />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="headerMenu" :model="splitButtonItems" :popup="true" :pt="menuPt" />
            <Menu ref="menu" :model="menuItems" :popup="true" :pt="menuPt" />

            <!-- Vista rápida de la cotización -->
            <Drawer v-model:visible="isDrawerVisible" position="right" class="w-full md:!w-[30rem]" :pt="drawerPt">
                <template #header>
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 shrink-0 flex items-center justify-center bg-accent-blue-soft rounded-full">
                            <i class="pi pi-file !text-sm text-accent-blue-strong"></i>
                        </div>
                        <span class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">Detalles rápidos</span>
                    </div>
                </template>

                <QuoteDrawerDetail
                    v-if="selectedQuoteForDrawer"
                    :quote="selectedQuoteForDrawer"
                    :can-see-details="hasPermission('quotes.see_details')"
                    :can-edit="hasPermission('quotes.edit')"
                    @go-to-details="router.visit(route('quotes.show', selectedQuoteForDrawer.id))"
                    @go-to-edit="router.visit(route('quotes.edit', selectedQuoteForDrawer.id))"
                />
            </Drawer>
        </div>
    </AppLayout>
</template>

