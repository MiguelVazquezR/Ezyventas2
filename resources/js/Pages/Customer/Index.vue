<script setup>
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AppLayout from '@/Layouts/AppLayout.vue';
import ImportCustomersModal from './Partials/ImportCustomersModal.vue';
import CustomerDrawerDetails from './Partials/CustomerDrawerDetails.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import FilterPanel from '@/Components/Tables/FilterPanel.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, drawerPt, menuPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    customers: Object,
    filters: Object,
    statusCounts: { type: Object, default: () => ({ all: 0, debt: 0, layaway: 0 }) },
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
    routeName: 'customers.index',
    filters: props.filters,
    defaults: { status: 'all' },
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const statusTabs = computed(() => [
    { label: `Todos (${props.statusCounts.all ?? 0})`, value: 'all' },
    { label: `Con adeudo (${props.statusCounts.debt ?? 0})`, value: 'debt' },
    { label: `Con apartados (${props.statusCounts.layaway ?? 0})`, value: 'layaway' },
]);

const sortOptions = [
    { label: 'Registro más reciente', value: 'created_at:desc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Nombre (Z-A)', value: 'name:desc' },
    { label: 'Saldo mayor', value: 'balance:desc' },
    { label: 'Saldo menor', value: 'balance:asc' },
    { label: 'Límite de crédito mayor', value: 'credit_limit:desc' },
];

const canSeeFinancials = computed(() => hasPermission('customers.see_financial_info'));

// --- ESTADO DE SELECCIÓN, MENÚS Y MODALES ---
const selectedCustomers = ref([]);
const showImportModal = ref(false);

const isDrawerVisible = ref(false);
const selectedCustomerForDrawer = ref(null);

const headerMenu = ref();
const toggleHeaderMenu = (event) => headerMenu.value.toggle(event);

const splitButtonItems = ref([
    {
        label: 'Importar clientes',
        icon: 'pi pi-upload',
        command: () => { showImportModal.value = true; },
    },
    {
        label: 'Exportar clientes',
        icon: 'pi pi-download',
        command: () => { window.location.href = route('import-export.customers.export'); },
    },
]);

const menu = ref();
const selectedCustomerForMenu = ref(null);

// --- ACCIONES ---
const deleteSingleCustomer = () => {
    if (!selectedCustomerForMenu.value) return;

    const customerToDelete = selectedCustomerForMenu.value;

    confirm.require({
        message: `¿Estás seguro de que quieres eliminar a ${customerToDelete.name}?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('customers.destroy', customerToDelete.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedCustomers.value = selectedCustomers.value.filter((customer) => customer.id !== customerToDelete.id);
                    if (selectedCustomerForDrawer.value?.id === customerToDelete.id) {
                        isDrawerVisible.value = false;
                    }
                },
            });
        },
    });
};

const deleteSelectedCustomers = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar los ${selectedCustomers.value.length} clientes seleccionados? Esta acción no se puede deshacer.`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedCustomers.value.map((customer) => customer.id);

            router.post(route('customers.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => {
                    selectedCustomers.value = [];
                    isDrawerVisible.value = false;
                },
                preserveScroll: true,
            });
        },
    });
};

const menuItems = ref([
    { label: 'Ver', icon: 'pi pi-eye', command: () => router.get(route('customers.show', selectedCustomerForMenu.value.id)), visible: hasPermission('customers.see_details') },
    { label: 'Editar cliente', icon: 'pi pi-pencil', command: () => router.get(route('customers.edit', selectedCustomerForMenu.value.id)), visible: hasPermission('customers.edit') },
    { label: 'Estado de cuenta', icon: 'pi pi-file-pdf', command: () => window.open(route('customers.printStatement', selectedCustomerForMenu.value.id), '_blank'), visible: hasPermission('customers.see_details') },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteSingleCustomer, visible: hasPermission('customers.delete') },
]);

const toggleMenu = (event, data) => {
    selectedCustomerForMenu.value = data;
    menu.value.toggle(event);
};

// Abre el cliente respetando la preferencia de navegación del usuario.
const openCustomer = (customer) => {
    const clickAction = page.props.auth.preferences?.customer_table_row_click_action || 'Vista lateral con algunos detalles';

    if (clickAction === 'Redirección a vista de detalles') {
        router.get(route('customers.show', customer.id));
    } else {
        selectedCustomerForDrawer.value = customer;
        isDrawerVisible.value = true;
    }
};

const onRowClick = (event) => {
    const target = event.originalEvent.target;

    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox')) {
        return;
    }

    openCustomer(event.data);
};

const goToDetails = (id) => router.visit(route('customers.show', id));
const goToEdit = (id) => router.visit(route('customers.edit', id));

// --- HELPERS DE FORMATO ---
const getBalanceClass = (balance) => {
    if (balance > 0) return 'text-accent-green-strong';
    if (balance < 0) return 'text-red-500';
    return 'text-gray-500';
};

// Punto de telemetría: verde si tiene saldo a favor, ámbar si debe, gris si está en cero.
const balanceDotClass = (balance) => {
    if (balance > 0) return 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]';
    if (balance < 0) return 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]';
    return 'bg-gray-400';
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);
</script>

<template>
    <Head title="Clientes" />

    <AppLayout title="Clientes">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Directorio de clientes">
                <template #actions>
                    <Button
                        v-if="hasPermission('customers.create')"
                        label="Nuevo cliente"
                        icon="pi pi-plus"
                        severity="warning"
                        class="flex-grow md:flex-none"
                        @click="router.get(route('customers.create'))"
                    />
                    <Button
                        v-if="hasPermission('customers.import_export')"
                        icon="pi pi-chevron-down"
                        severity="warning"
                        v-tooltip.top="'Importar y exportar'"
                        @click="toggleHeaderMenu"
                    />
                </template>
            </PageHeader>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por nombre, empresa, email o teléfono..."
                :tabs="statusTabs"
                :active-tab="filterValues.status"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                :selected-count="selectedCustomers.length"
                :show-filters="false"
                @update:active-tab="setFilter('status', $event)"
                @update:sort-value="sortValue = $event"
                @clear-selection="selectedCustomers = []"
            >
                <template #bulk>
                    <Button
                        v-if="hasPermission('customers.delete')"
                        label="Eliminar"
                        icon="pi pi-trash"
                        size="small"
                        severity="danger"
                        outlined
                        @click="deleteSelectedCustomers"
                    />
                </template>
            </TableToolbar>

            <!-- Tabla de clientes (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="customers.data"
                    v-model:selection="selectedCustomers"
                    lazy
                    paginator
                    :totalRecords="customers.total"
                    :rows="customers.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 60rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} clientes"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                    @row-click="onRowClick"
                >
                    <Column selectionMode="multiple" headerStyle="width: 3rem" />

                    <Column field="name" header="Cliente" sortable style="min-width: 16rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="balanceDotClass(data.balance)"></span>
                                <div class="flex flex-col gap-0.5 min-w-0">
                                    <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.name }}</span>
                                    <span
                                        v-if="data.company_name"
                                        class="text-2xs text-gray-500 uppercase tracking-widest flex items-center gap-1 min-w-0"
                                    >
                                        <i class="pi pi-building !text-3xs shrink-0"></i>
                                        <span class="truncate">{{ data.company_name }}</span>
                                    </span>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column field="phone" header="Contacto" sortable style="min-width: 14rem">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-1">
                                <span v-if="data.phone" class="text-xs text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                    <i class="pi pi-phone !text-2xs"></i>{{ data.phone }}
                                </span>
                                <span v-if="data.email" class="text-xs text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                    <i class="pi pi-envelope !text-2xs"></i>{{ data.email }}
                                </span>
                                <span v-if="!data.phone && !data.email" class="text-xs text-gray-500 italic">Sin contacto registrado</span>
                            </div>
                        </template>
                    </Column>

                    <Column v-if="canSeeFinancials" field="balance" header="Saldo" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg" :class="getBalanceClass(data.balance)">
                                {{ formatCurrency(data.balance) }}
                            </span>
                        </template>
                    </Column>

                    <Column v-if="canSeeFinancials" field="layaway_items_quantity_sum" header="Apartados" sortable style="min-width: 8rem">
                        <template #body="{ data }">
                            <span
                                v-if="data.layaway_items_quantity_sum > 0"
                                class="font-medium text-accent-purple-strong flex items-center gap-1"
                            >
                                {{ data.layaway_items_quantity_sum }}
                                <span class="text-2xs uppercase tracking-widest">unid.</span>
                            </span>
                            <span v-else class="text-gray-500 font-mono">0</span>
                        </template>
                    </Column>

                    <Column v-if="canSeeFinancials" field="credit_limit" header="Límite de crédito" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <span class="font-mono text-sm text-gray-700 dark:text-gray-300">{{ formatCurrency(data.credit_limit) }}</span>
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
                                aria-controls="customer-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-users" message="No hay clientes registrados o que coincidan con la búsqueda actual.">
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
                </DataTable>
            </div>

            <!-- Tarjetas de clientes (móvil) -->
            <TableCardList
                :items="customers.data"
                :paginator="customers"
                empty-icon="pi pi-users"
                empty-message="No hay clientes registrados o que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: customer }">
                    <div @click="openCustomer(customer)">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 w-full">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="balanceDotClass(customer.balance)"></span>
                                    <span class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ customer.name }}</span>
                                </div>
                                <p v-if="customer.company_name" class="text-2xs text-gray-500 uppercase tracking-widest m-0 mt-1 flex items-center gap-1 min-w-0">
                                    <i class="pi pi-building !text-3xs shrink-0"></i>
                                    <span class="truncate">{{ customer.company_name }}</span>
                                </p>
                            </div>
                            <Checkbox v-model="selectedCustomers" :value="customer" @click.stop class="shrink-0 mt-0.5" />
                        </div>

                        <div class="mt-3 flex flex-col gap-1 text-xs text-gray-600 dark:text-gray-400">
                            <span v-if="customer.phone" class="flex items-center gap-1.5 min-w-0">
                                <i class="pi pi-phone !text-2xs shrink-0"></i>
                                <span class="truncate">{{ customer.phone }}</span>
                            </span>
                            <span v-if="customer.email" class="flex items-center gap-1.5 min-w-0">
                                <i class="pi pi-envelope !text-2xs shrink-0"></i>
                                <span class="truncate">{{ customer.email }}</span>
                            </span>
                            <span v-if="!customer.phone && !customer.email" class="text-gray-500 italic flex items-center gap-1.5">
                                <i class="pi pi-minus !text-2xs shrink-0"></i>Sin contacto registrado
                            </span>
                        </div>

                        <div
                            v-if="canSeeFinancials"
                            class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-end justify-between gap-3"
                        >
                            <div class="flex flex-col shrink-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Saldo</span>
                                <span class="text-2xl font-light tracking-tight" :class="getBalanceClass(customer.balance)">
                                    {{ formatCurrency(customer.balance) }}
                                </span>
                            </div>
                            <div class="flex flex-col items-end gap-1 min-w-0">
                                <Tag
                                    v-if="customer.layaway_items_quantity_sum > 0"
                                    :value="`${customer.layaway_items_quantity_sum} apartados`"
                                    severity="contrast"
                                    :pt="tagPt"
                                />
                                <span class="font-mono text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                    Límite {{ formatCurrency(customer.credit_limit) }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-3 flex items-center justify-end gap-1" @click.stop>
                            <Button
                                v-if="hasPermission('customers.see_details')"
                                icon="pi pi-eye"
                                text
                                rounded
                                class="!w-9 !h-9"
                                v-tooltip.top="'Ver detalle'"
                                @click="openCustomer(customer)"
                            />
                            <Button
                                v-if="hasPermission('customers.edit')"
                                icon="pi pi-pencil"
                                text
                                rounded
                                class="!w-9 !h-9"
                                v-tooltip.top="'Editar cliente'"
                                @click="goToEdit(customer.id)"
                            />
                            <Button
                                icon="pi pi-ellipsis-v"
                                text
                                rounded
                                class="!w-9 !h-9"
                                aria-haspopup="true"
                                aria-controls="customer-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click="toggleMenu($event, customer)"
                            />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-users" message="No hay clientes registrados o que coincidan con la búsqueda actual.">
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
            <Menu ref="menu" id="customer-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>

        <!-- Detalles rápidos del cliente -->
        <Drawer v-model:visible="isDrawerVisible" position="right" class="w-full md:!w-[30rem]" :pt="drawerPt">
            <template #header>
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-accent-blue-soft flex items-center justify-center shrink-0">
                        <i class="pi pi-user text-accent-blue-strong !text-sm"></i>
                    </div>
                    <span class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">Detalles rápidos</span>
                </div>
            </template>

            <CustomerDrawerDetails
                v-if="selectedCustomerForDrawer"
                :customer="selectedCustomerForDrawer"
                :can-see-details="hasPermission('customers.see_details')"
                :can-edit="hasPermission('customers.edit')"
                :can-see-financials="canSeeFinancials"
                @go-to-details="goToDetails(selectedCustomerForDrawer.id)"
                @go-to-edit="goToEdit(selectedCustomerForDrawer.id)"
            />
        </Drawer>

        <!-- Importación masiva de clientes -->
        <ImportCustomersModal :visible="showImportModal" @update:visible="showImportModal = false" />
    </AppLayout>
</template>

