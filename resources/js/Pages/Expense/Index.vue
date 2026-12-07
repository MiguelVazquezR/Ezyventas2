<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import ImportExpensesModal from './Partials/ImportExpensesModal.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, menuPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    expenses: Object,
    filters: Object,
    statusCounts: { type: Object, default: () => ({ all: 0, pagado: 0, pendiente: 0 }) },
});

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
    routeName: 'expenses.index',
    filters: props.filters,
    defaults: { status: 'all' },
    defaultSortField: 'expense_date',
    defaultSortOrder: 'desc',
    rows: 20,
});

const statusTabs = computed(() => [
    { label: `Todos (${props.statusCounts.all ?? 0})`, value: 'all' },
    { label: `Pagados (${props.statusCounts.pagado ?? 0})`, value: 'pagado' },
    { label: `Pendientes (${props.statusCounts.pendiente ?? 0})`, value: 'pendiente' },
]);

const sortOptions = [
    { label: 'Más recientes', value: 'expense_date:desc' },
    { label: 'Más antiguos', value: 'expense_date:asc' },
    { label: 'Monto mayor', value: 'amount:desc' },
    { label: 'Monto menor', value: 'amount:asc' },
];

// --- ESTADO DE SELECCIÓN, MENÚS Y MODALES ---
const selectedExpenses = ref([]);
const showImportModal = ref(false);

const headerMenu = ref();
const toggleHeaderMenu = (event) => headerMenu.value.toggle(event);

// "Más opciones": la importación y la exportación de gastos dependen del
// permiso de importación / exportación.
const toolbarMenuItems = computed(() => {
    if (!hasPermission('expenses.import_export')) {
        return [];
    }

    return [
        {
            label: 'Importar gastos',
            icon: 'pi pi-upload',
            command: () => { showImportModal.value = true; },
        },
        {
            label: 'Exportar gastos',
            icon: 'pi pi-download',
            command: () => { window.location.href = route('import-export.expenses.export'); },
        },
    ];
});

const menu = ref();
const selectedExpenseForMenu = ref(null);

const deleteSingleExpense = () => {
    if (!selectedExpenseForMenu.value) return;

    const expenseToDelete = selectedExpenseForMenu.value;

    confirm.require({
        message: `¿Estás seguro de que quieres eliminar el gasto con folio "${expenseToDelete.folio || 'N/A'}"?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('expenses.destroy', expenseToDelete.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedExpenses.value = selectedExpenses.value.filter((expense) => expense.id !== expenseToDelete.id);
                },
            });
        },
    });
};

const deleteSelectedExpenses = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar los ${selectedExpenses.value.length} gastos seleccionados? Esta acción no se puede deshacer.`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedExpenses.value.map((expense) => expense.id);

            router.post(route('expenses.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => { selectedExpenses.value = []; },
                preserveScroll: true,
            });
        },
    });
};

const menuItems = ref([
    { label: 'Ver detalle', icon: 'pi pi-eye', command: () => router.get(route('expenses.show', selectedExpenseForMenu.value.id)), visible: hasPermission('expenses.see_details') },
    { label: 'Editar gasto', icon: 'pi pi-pencil', command: () => router.get(route('expenses.edit', selectedExpenseForMenu.value.id)), visible: hasPermission('expenses.edit') },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteSingleExpense, visible: hasPermission('expenses.delete') },
]);

const toggleMenu = (event, data) => {
    selectedExpenseForMenu.value = data;
    menu.value.toggle(event);
};
// --- NAVEGACIÓN ---
const openExpense = (expense) => {
    if (hasPermission('expenses.see_details')) {
        router.visit(route('expenses.show', expense.id));
    }
};

const onRowClick = (event) => {
    const target = event.originalEvent.target;

    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox')) {
        return;
    }

    openExpense(event.data);
};

// --- HELPERS DE FORMATO ---
const statusDotClass = (status) => status === 'pagado'
    ? 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]'
    : 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]';

const getStatusSeverity = (status) => (status === 'pagado' ? 'success' : 'warn');

const formatDate = (dateString) => {
    if (!dateString) return '--';
    const date = new Date(dateString);
    const userTimezoneOffset = date.getTimezoneOffset() * 60000;
    return new Date(date.getTime() + userTimezoneOffset).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

const formatCurrency = (value) => {
    if (value === null || value === undefined) return '';
    const numberValue = Number(value);
    if (Number.isNaN(numberValue)) return '';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(numberValue);
};

const getPaymentMethodIcon = (method) => {
    const icons = {
        efectivo: 'pi pi-money-bill',
        tarjeta: 'pi pi-credit-card',
        transferencia: 'pi pi-arrows-h',
    };
    return icons[method] || 'pi pi-question-circle';
};

// Origen del dinero: externo (no afecta el flujo del negocio) o cuentas propias.
const getOriginLabel = (expense) => {
    if (expense.is_external) {
        return { label: 'Dinero externo', icon: 'pi pi-wallet', severity: 'info', tooltip: 'Gasto con dinero externo. No afecta tu flujo de dinero.' };
    }
    if (expense.payment_method === 'efectivo') {
        return { label: 'Caja del negocio', icon: 'pi pi-inbox', severity: 'success', tooltip: 'Gasto con efectivo de la caja del negocio.' };
    }
    return { label: 'Cuenta del negocio', icon: 'pi pi-building', severity: 'success', tooltip: 'Gasto con cuenta bancaria del negocio.' };
};
</script>

<template>
    <AppLayout title="Gastos">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Historial de gastos">
                <template #actions>
                    <Button
                        v-if="hasPermission('expenses.create')"
                        label="Nuevo gasto"
                        icon="pi pi-plus"
                        severity="warning"
                        class="flex-grow md:flex-none"
                        @click="router.get(route('expenses.create'))"
                    />
                    <Button
                        v-if="hasPermission('expenses.import_export')"
                        icon="pi pi-chevron-down"
                        severity="warning"
                        v-tooltip.top="'Más opciones'"
                        aria-haspopup="true"
                        aria-controls="expense-toolbar-menu"
                        @click="toggleHeaderMenu"
                    />
                </template>
            </PageHeader>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por folio o concepto..."
                :tabs="statusTabs"
                :active-tab="filterValues.status"
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                :selected-count="selectedExpenses.length"
                :show-filters="false"
                @update:active-tab="setFilter('status', $event)"
                @update:sort-value="sortValue = $event"
                @clear-selection="selectedExpenses = []"
            >
                <template #bulk>
                    <Button
                        v-if="hasPermission('expenses.delete')"
                        label="Eliminar"
                        icon="pi pi-trash"
                        size="small"
                        severity="danger"
                        outlined
                        @click="deleteSelectedExpenses"
                    />
                </template>
            </TableToolbar>
            <!-- Tabla de gastos (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="expenses.data"
                    v-model:selection="selectedExpenses"
                    lazy
                    paginator
                    :totalRecords="expenses.total"
                    :rows="expenses.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 62rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} gastos"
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
                                <span class="font-mono text-xs font-bold text-gray-700 dark:text-gray-300 truncate">{{ data.folio || 'Sin folio' }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column field="category.name" header="Categoría" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.category?.name || 'Sin categoría' }}</span>
                        </template>
                    </Column>

                    <Column field="description" header="Descripción" style="min-width: 14rem">
                        <template #body="{ data }">
                            <span class="block truncate max-w-[16rem] text-sm text-gray-600 dark:text-gray-400" :title="data.description">
                                {{ data.description || '--' }}
                            </span>
                        </template>
                    </Column>

                    <Column field="expense_date" header="Fecha" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ formatDate(data.expense_date) }}</span>
                        </template>
                    </Column>
                    <Column field="is_external" header="Origen" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <Tag :value="getOriginLabel(data).label" :severity="getOriginLabel(data).severity" :pt="tagPt"
                                v-tooltip.top="getOriginLabel(data).tooltip">
                                <i :class="getOriginLabel(data).icon" class="mr-1"></i>
                            </Tag>
                        </template>
                    </Column>

                    <Column field="payment_method" header="Método de pago" sortable style="min-width: 12rem">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-1">
                                <span class="flex items-center gap-1.5 text-sm text-gray-700 dark:text-gray-300 capitalize">
                                    <i :class="getPaymentMethodIcon(data.payment_method)" class="!text-2xs text-gray-400"></i>
                                    {{ data.payment_method }}
                                </span>
                                <span v-if="data.bank_account"
                                    class="text-2xs uppercase tracking-widest text-gray-500 flex items-center gap-1"
                                    v-tooltip.bottom="data.bank_account.bank_name">
                                    <i class="pi pi-building !text-3xs"></i>
                                    <span class="truncate max-w-[9rem]">{{ data.bank_account.account_name }}</span>
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="amount" header="Monto" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white">{{ formatCurrency(data.amount) }}</span>
                        </template>
                    </Column>

                    <Column field="status" header="Estatus" sortable style="min-width: 8rem">
                        <template #body="{ data }">
                            <Tag :value="data.status" :severity="getStatusSeverity(data.status)" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column field="user.name" header="Registrado por" sortable style="min-width: 11rem">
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
                                aria-controls="expense-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-wallet" message="No hay gastos que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>
            <!-- Tarjetas de gastos (móvil) -->
            <TableCardList
                :items="expenses.data"
                :paginator="expenses"
                empty-icon="pi pi-wallet"
                empty-message="No hay gastos que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: expense }">
                    <div @click="openExpense(expense)">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 w-full">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(expense.status)"></span>
                                    <span class="font-mono text-xs font-bold text-gray-500 dark:text-gray-400 truncate">{{ expense.folio || 'Sin folio' }}</span>
                                </div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0 mt-1">
                                    {{ expense.category?.name || 'Sin categoría' }}
                                </p>
                                <p class="text-sm text-gray-600 dark:text-gray-400 truncate m-0 mt-0.5" :title="expense.description">
                                    {{ expense.description || 'Sin descripción' }}
                                </p>
                            </div>
                            <Checkbox v-model="selectedExpenses" :value="expense" @click.stop class="shrink-0 mt-0.5" />
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Monto</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(expense.amount) }}</span>
                            </div>
                            <div class="flex flex-wrap items-center justify-end gap-1.5 min-w-0">
                                <Tag :value="expense.status" :severity="getStatusSeverity(expense.status)" :pt="tagPt" />
                                <Tag :value="getOriginLabel(expense).label" :severity="getOriginLabel(expense).severity"
                                    :pt="tagPt" v-tooltip.top="getOriginLabel(expense).tooltip">
                                    <i :class="getOriginLabel(expense).icon" class="mr-1"></i>
                                </Tag>
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span class="flex items-center gap-1">
                                <i class="pi pi-calendar !text-2xs"></i>{{ formatDate(expense.expense_date) }}
                            </span>
                            <span class="flex items-center gap-1 capitalize">
                                <i :class="getPaymentMethodIcon(expense.payment_method)" class="!text-2xs"></i>{{ expense.payment_method }}
                            </span>
                            <span v-if="expense.bank_account" class="flex items-center gap-1 min-w-0"
                                v-tooltip.top="expense.bank_account.bank_name">
                                <i class="pi pi-building !text-2xs"></i>
                                <span class="truncate max-w-[9rem]">{{ expense.bank_account.account_name }}</span>
                            </span>
                            <span class="flex items-center gap-1 min-w-0">
                                <i class="pi pi-user !text-2xs"></i>
                                <span class="truncate max-w-[9rem]">{{ expense.user?.name || 'N/A' }}</span>
                            </span>
                        </div>
                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1" @click.stop>
                            <Button v-if="hasPermission('expenses.see_details')" icon="pi pi-eye" text rounded
                                class="!w-9 !h-9" v-tooltip.top="'Ver detalle'" @click="openExpense(expense)" />
                            <Button v-if="hasPermission('expenses.edit')" icon="pi pi-pencil" text rounded
                                class="!w-9 !h-9" v-tooltip.top="'Editar gasto'"
                                @click="router.get(route('expenses.edit', expense.id))" />
                            <Button icon="pi pi-ellipsis-v" text rounded class="!w-9 !h-9"
                                aria-haspopup="true" aria-controls="expense-overlay-menu"
                                v-tooltip.top="'Más acciones'" @click="toggleMenu($event, expense)" />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-wallet" message="No hay gastos que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="headerMenu" id="expense-toolbar-menu" :model="toolbarMenuItems" :popup="true" :pt="menuPt" />
            <Menu ref="menu" id="expense-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>

        <!-- Importación masiva de gastos -->
        <ImportExpensesModal :visible="showImportModal" @update:visible="showImportModal = false" />
    </AppLayout>
</template>
