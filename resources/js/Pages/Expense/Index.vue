<script setup>
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from "primevue/useconfirm";
import ImportExpensesModal from './Partials/ImportExpensesModal.vue';
import { usePermissions } from '@/Composables';

const props = defineProps({
    expenses: Object,
    filters: Object,
});

const confirm = useConfirm();

// composables
const { hasPermission } = usePermissions();

const selectedExpenses = ref([]);
const searchTerm = ref(props.filters.search || '');
const showImportModal = ref(false);

const headerMenu = ref();
const toggleHeaderMenu = (event) => {
    headerMenu.value.toggle(event);
};
const splitButtonItems = ref([
    { label: 'Exportar gastos', icon: 'pi pi-download', command: () => window.location.href = route('import-export.expenses.export') },
]);

const menu = ref();
const selectedExpenseForMenu = ref(null);

const deleteSingleExpense = () => {
    if (!selectedExpenseForMenu.value) return;
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar el gasto con concepto "${selectedExpenseForMenu.value.folio || 'N/A'}"?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        accept: () => {
            router.delete(route('expenses.destroy', selectedExpenseForMenu.value.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedExpenses.value = selectedExpenses.value.filter(e => e.id !== selectedExpenseForMenu.value.id);
                }
            });
        }
    });
};

const deleteSelectedExpenses = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar los ${selectedExpenses.value.length} gastos seleccionados?`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedExpenses.value.map(e => e.id);
            router.post(route('expenses.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => selectedExpenses.value = [],
                preserveScroll: true,
            });
        }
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

const fetchData = (options = {}) => {
    const queryParams = {
        page: options.page || 1,
        rows: options.rows || props.expenses.per_page,
        sortField: options.sortField || props.filters.sortField,
        sortOrder: options.sortOrder === 1 ? 'asc' : (options.sortOrder === -1 ? 'desc' : (props.filters.sortOrder || 'desc')),
        search: searchTerm.value,
    };
    router.get(route('expenses.index'), queryParams, { preserveState: true, replace: true });
};

const onPage = (event) => fetchData({ page: event.page + 1, rows: event.rows });
const onSort = (event) => fetchData({ sortField: event.sortField, sortOrder: event.sortOrder });
watch(searchTerm, () => fetchData());

// --- ORDEN EN MÓVIL (la tabla no se muestra en pantallas pequeñas) ---
const MOBILE_SORT_OPTIONS = [
    { label: 'Más recientes', value: 'expense_date:desc' },
    { label: 'Más antiguos', value: 'expense_date:asc' },
    { label: 'Monto mayor', value: 'amount:desc' },
    { label: 'Monto menor', value: 'amount:asc' },
];

const mobileSort = ref(`${props.filters.sortField || 'expense_date'}:${props.filters.sortOrder || 'desc'}`);

watch(mobileSort, (value) => {
    if (!value) return;
    const [sortField, sortOrder] = value.split(':');
    fetchData({ sortField, sortOrder: sortOrder === 'asc' ? 1 : -1 });
});

// Mantiene el selector sincronizado cuando se ordena desde la tabla de escritorio.
watch(() => [props.filters.sortField, props.filters.sortOrder], ([sortField, sortOrder]) => {
    const next = `${sortField || 'expense_date'}:${sortOrder || 'desc'}`;
    if (MOBILE_SORT_OPTIONS.some((option) => option.value === next) && next !== mobileSort.value) {
        mobileSort.value = next;
    }
});

const statusDotClass = (status) => status === 'pagado'
    ? 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]'
    : 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]';

const getStatusSeverity = (status) => {
    return status === 'pagado' ? 'success' : 'warn';
};

const formatDate = (dateString) => {
    const date = new Date(dateString);
    const userTimezoneOffset = date.getTimezoneOffset() * 60000;
    return new Date(date.getTime() + userTimezoneOffset).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

const formatCurrency = (value) => {
    if (value === null || value === undefined) return '';
    const numberValue = Number(value);
    if (isNaN(numberValue)) return '';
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

const getOriginLabel = (expense) => {
    if (expense.is_external) {
        return { label: 'Dinero externo', icon: 'pi pi-wallet', severity: 'info', tooltip: 'Gasto con dinero externo. No afecta tu flujo de dinero.' };
    }
    if (expense.payment_method === 'efectivo') {
        return { label: 'Caja del negocio', icon: 'pi pi-inbox', severity: 'success', tooltip: 'Gasto con efectivo de la caja del negocio.' };
    }
    if (expense.bank_account) {
        return { label: 'Cuenta del negocio', icon: 'pi pi-building', severity: 'success', tooltip: 'Gasto con cuenta bancaria del negocio.' };
    }
    return { label: 'Cuenta del negocio', icon: 'pi pi-building', severity: 'success', tooltip: 'Gasto con cuenta bancaria del negocio.' };
};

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
    root: { class: '!rounded-full !px-3 !py-1 !text-[10px] !uppercase !tracking-widest !font-bold' },
    icon: { class: '!text-[10px] !mr-1.5' }
};

const selectPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !text-sm w-full' },
    label: { class: '!text-sm !text-gray-700 dark:!text-gray-300' },
    dropdown: { class: '!w-8 !text-gray-400' },
    panel: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-xl !shadow-2xl' },
    item: { class: '!text-sm !text-gray-700 dark:!text-gray-200' }
};
</script>

<template>
    <Head title="Gastos" />
    <AppLayout>
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4 md:space-y-6">
            
            <div class="md:bg-white md:dark:bg-[#232323] md:p-6 lg:p-8 md:rounded-3xl md:border md:border-gray-100 md:dark:border-[#3a3a3a]">
                
                <!-- Header con Título -->
                <div class="mb-4 md:mb-8">
                    <h1 class="text-2xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">Historial de gastos</h1>
                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                        <span class="w-1.5 h-1.5 rounded-full bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.8)] animate-pulse shrink-0"></span>
                        {{ expenses.total }} gastos · Egresos operativos y administrativos
                    </p>
                </div>

                <!-- Barra de Herramientas de Filtros (Estilo Panel de Control) -->
                <div class="flex flex-col md:flex-row gap-3 md:gap-4 items-center justify-between bg-gray-50 dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] mb-4 md:mb-6">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full md:flex md:items-center md:w-1/2 lg:w-2/3">
                        <IconField iconPosition="left" class="w-full sm:col-span-2 md:flex-1">
                            <InputIcon class="pi pi-search !text-sm text-gray-400 dark:text-gray-500"></InputIcon>
                            <InputText v-model="searchTerm" placeholder="Buscar por folio, concepto o descripción..." :pt="inputPt" class="!pl-10" />
                        </IconField>
                        <Select v-model="mobileSort" :options="MOBILE_SORT_OPTIONS" optionLabel="label"
                            optionValue="value" class="w-full md:hidden" :pt="selectPt"
                            v-tooltip.top="'Ordenar gastos'" />
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                        <Button v-if="hasPermission('expenses.create')" label="Nuevo gasto"
                            icon="pi pi-plus" @click="router.get(route('expenses.create'))"
                            severity="warning"
                            class="!rounded-xl !text-xs !uppercase !tracking-wider flex-grow md:flex-none" />
                        
                        <Button v-if="hasPermission('expenses.import_export')" icon="pi pi-chevron-down"
                            @click="toggleHeaderMenu" severity="warning" class="!rounded-xl !size-9 !p-0 shrink-0" />
                        
                        <Menu ref="headerMenu" :model="splitButtonItems" :popup="true" :pt="menuPt" />
                    </div>
                </div>

                <!-- Barra de Acciones Masivas Contextual -->
                <div v-if="selectedExpenses.length > 0" class="bg-red-50 dark:bg-red-900/10 border border-red-100 dark:border-red-900/30 rounded-2xl p-3 mb-4 md:mb-6 flex flex-col md:flex-row justify-between items-center gap-4 transition-all duration-300">
                    <span class="font-bold text-xs uppercase tracking-widest text-red-700 dark:text-red-300 m-0">
                        <i class="pi pi-check-square mr-1"></i> {{ selectedExpenses.length }} seleccionados
                    </span>
                    <div class="flex items-center gap-2 w-full md:w-auto overflow-x-auto custom-scrollbar pb-1 md:pb-0">
                        <Button v-if="hasPermission('expenses.delete')" @click="deleteSelectedExpenses" label="Eliminar"
                            icon="pi pi-trash" size="small" severity="danger" outlined 
                            class="!rounded-xl !text-xs !uppercase !tracking-wider shrink-0" />
                    </div>
                </div>

                <!-- Tarjetas de gastos (móvil) -->
                <div class="md:hidden space-y-3">
                    <div v-for="expense in expenses.data" :key="expense.id"
                        class="bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a] p-4 transition-colors active:bg-gray-50 dark:active:bg-[#1a1a1a]"
                        @click="openExpense(expense)">

                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 w-full">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(expense.status)"></span>
                                    <span class="font-mono text-xs font-bold text-gray-500 dark:text-gray-400 truncate">{{ expense.folio || 'Sin folio' }}</span>
                                </div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0 mt-1">
                                    {{ expense.category?.name || 'Sin categoría' }}
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate m-0 mt-0.5" :title="expense.description">
                                    {{ expense.description || 'Sin descripción' }}
                                </p>
                            </div>
                            <Checkbox v-model="selectedExpenses" :value="expense" @click.stop class="shrink-0 mt-0.5" />
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-[10px] uppercase tracking-widest font-bold text-gray-500">Monto</span>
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

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-gray-500 dark:text-gray-400">
                            <span class="flex items-center gap-1">
                                <i class="pi pi-calendar !text-[10px]"></i>{{ formatDate(expense.expense_date) }}
                            </span>
                            <span class="flex items-center gap-1 capitalize">
                                <i :class="getPaymentMethodIcon(expense.payment_method)" class="!text-[10px]"></i>{{ expense.payment_method }}
                            </span>
                            <span v-if="expense.bank_account" class="flex items-center gap-1 min-w-0"
                                v-tooltip.top="expense.bank_account.bank_name">
                                <i class="pi pi-building !text-[10px]"></i>
                                <span class="truncate max-w-[9rem]">{{ expense.bank_account.account_name }}</span>
                            </span>
                            <span class="flex items-center gap-1 min-w-0">
                                <i class="pi pi-user !text-[10px]"></i>
                                <span class="truncate max-w-[9rem]">{{ expense.user?.name || 'N/A' }}</span>
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#2a2a2a] flex items-center justify-end gap-1">
                            <Button v-if="hasPermission('expenses.see_details')" @click.stop="openExpense(expense)"
                                icon="pi pi-eye" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Ver detalle'" />
                            <Button v-if="hasPermission('expenses.edit')" @click.stop="router.get(route('expenses.edit', expense.id))"
                                icon="pi pi-pencil" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Editar gasto'" />
                            <Button @click.stop="toggleMenu($event, expense)" icon="pi pi-ellipsis-v" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                v-tooltip.top="'Más acciones'" aria-haspopup="true" aria-controls="overlay_menu" />
                        </div>
                    </div>

                    <div v-if="!expenses.data.length"
                        class="flex flex-col items-center justify-center text-center py-12 bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a]">
                        <i class="pi pi-arrow-up-right !text-3xl text-gray-400 mb-3"></i>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                        <p class="text-xs text-gray-400 mt-1">No hay gastos que coincidan con la búsqueda actual.</p>
                    </div>

                    <Paginator v-if="expenses.data.length" :rows="expenses.per_page" :totalRecords="expenses.total"
                        :rowsPerPageOptions="[20, 50, 100, 200]"
                        :first="(expenses.current_page - 1) * expenses.per_page" @page="onPage"
                        template="FirstPageLink PrevPageLink CurrentPageReport NextPageLink LastPageLink"
                        currentPageReportTemplate="{first}-{last} de {totalRecords}"
                        class="!bg-transparent !border-0 !p-0" />
                </div>

                <!-- Tabla de Gastos (escritorio) -->
                <div class="hidden md:block">
                <DataTable :value="expenses.data" v-model:selection="selectedExpenses" lazy paginator
                    :totalRecords="expenses.total" :rows="expenses.per_page" :rowsPerPageOptions="[20, 50, 100, 200]"
                    dataKey="id" @page="onPage" @sort="onSort" removableSort tableStyle="min-width: 60rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} gastos"
                    class="cursor-pointer" rowHover @row-click="onRowClick" :pt="dataTablePt">

                    <Column selectionMode="multiple" headerStyle="width: 3rem"></Column>
                    
                    <Column field="folio" header="Concepto" sortable>
                        <template #body="{ data }">
                            <span class="font-mono font-bold dark:text-gray-300">{{ data.folio }}</span>
                        </template>
                    </Column>
                    
                    <Column field="expense_date" header="Fecha" sortable>
                        <template #body="{ data }"> 
                            <span class="text-gray-600 dark:text-gray-400">{{ formatDate(data.expense_date) }}</span> 
                        </template>
                    </Column>
                    
                    <Column field="category.name" header="Categoría" sortable>
                        <template #body="{ data }">
                            <span class="font-medium text-gray-900 dark:text-gray-100">{{ data.category?.name || '--' }}</span>
                        </template>
                    </Column>
                    
                    <Column field="description" header="Descripción" style="max-width: 120px">
                        <template #body="{ data }">
                            <span class="text-gray-500 dark:text-gray-400 truncate max-w-[120px] block" :title="data.description">
                                {{ data.description || '--' }}
                            </span>
                        </template>
                    </Column>

                    <Column field="is_external" header="Origen" sortable>
                        <template #body="{ data }">
                            <Tag :value="getOriginLabel(data).label" :severity="getOriginLabel(data).severity" :pt="tagPt" class="capitalize" v-tooltip.top="getOriginLabel(data).tooltip">
                                <i :class="getOriginLabel(data).icon" class="mr-1"></i>
                            </Tag>
                        </template>
                    </Column>
                    
                    <Column field="amount" header="Monto" sortable>
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg dark:text-white">{{ formatCurrency(data.amount) }}</span>
                        </template>
                    </Column>
                    
                    <Column field="payment_method" header="Método de pago" sortable>
                        <template #body="{ data }">
                            <div class="flex flex-col gap-0.5">
                                <div class="flex items-center gap-2">
                                    <i :class="getPaymentMethodIcon(data.payment_method)" class="!text-[10px] text-gray-400"></i>
                                    <span class="capitalize font-medium text-gray-700 dark:text-gray-300">{{ data.payment_method }}</span>
                                </div>
                                <span v-if="data.bank_account" class="text-[9px] uppercase tracking-widest text-gray-500 dark:text-gray-500 flex items-center gap-1 pl-4" v-tooltip.bottom="data.bank_account.bank_name">
                                    <i class="pi pi-building !text-[8px]"></i> {{ data.bank_account.account_name }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="status" header="Estatus" sortable>
                        <template #body="{ data }">
                            <Tag :value="data.status" :severity="getStatusSeverity(data.status)" :pt="tagPt" />
                        </template>
                    </Column>
                    
                    <Column field="user.name" header="Registrado por" sortable>
                        <template #body="{ data }">
                            <span class="text-gray-600 dark:text-gray-400">{{ data.user?.name || 'N/A' }}</span>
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
                            <i class="pi pi-arrow-up-right !text-3xl text-gray-400 mb-3"></i>
                            <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                            <p class="text-xs text-gray-400 mt-1">No hay gastos que coincidan con la búsqueda actual.</p>
                        </div>
                    </template>
                </DataTable>
                </div>

                <Menu ref="menu" id="overlay_menu" :model="menuItems" :popup="true" :pt="menuPt" />
            </div>
        </div>
        
        <!-- Modal de Importación -->
        <ImportExpensesModal :visible="showImportModal" @update:visible="showImportModal = false" />
    </AppLayout>
</template>