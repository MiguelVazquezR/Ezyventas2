<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import FilterPanel from '@/Components/Tables/FilterPanel.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, menuPt, selectPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    cashRegisters: Object,
    filters: Object,
    registerCounts: { type: Object, default: () => ({ all: 0, open: 0, closed: 0 }) },
    cashRegisterLimit: Number,
    cashRegisterUsage: Number,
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
    clearFilters,
    resetAll,
} = useTableQuery({
    routeName: 'cash-registers.index',
    filters: props.filters,
    defaults: { session: 'all', status: 'all' },
    defaultSortField: 'name',
    defaultSortOrder: 'asc',
    rows: 20,
});

const isFiltersOpen = ref(false);

const limitReached = computed(() => {
    if (props.cashRegisterLimit === -1) return false;
    return props.cashRegisterUsage >= props.cashRegisterLimit;
});

const sessionTabs = computed(() => [
    { label: `Todas (${props.registerCounts.all ?? 0})`, value: 'all' },
    { label: `Con sesión abierta (${props.registerCounts.open ?? 0})`, value: 'open' },
    { label: `Cerradas (${props.registerCounts.closed ?? 0})`, value: 'closed' },
]);

const sortOptions = [
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Nombre (Z-A)', value: 'name:desc' },
    { label: 'Con sesión abierta primero', value: 'in_use:desc' },
    { label: 'Activas primero', value: 'is_active:desc' },
];

const statusOptions = [
    { label: 'Todos los estatus', value: 'all' },
    { label: 'Activas', value: 'active' },
    { label: 'Inactivas', value: 'inactive' },
];

// --- ACCIONES ---
const menu = ref();
const selectedRegisterForMenu = ref(null);

const confirmDelete = (register) => {
    if (!register) return;

    confirm.require({
        message: `¿Estás seguro de que quieres eliminar la caja "${register.name}"?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        rejectProps: { label: 'Cancelar', severity: 'secondary', outlined: true },
        acceptProps: { label: 'Eliminar', severity: 'danger' },
        accept: () => {
            router.delete(route('cash-registers.destroy', register.id), {
                preserveScroll: true,
            });
        }
    });
};

const menuItems = computed(() => [
    {
        label: 'Ver detalles',
        icon: 'pi pi-eye',
        command: () => { if (selectedRegisterForMenu.value) router.get(route('cash-registers.show', selectedRegisterForMenu.value.id)); },
    },
    {
        label: 'Editar caja',
        icon: 'pi pi-pencil',
        command: () => { if (selectedRegisterForMenu.value) router.get(route('cash-registers.edit', selectedRegisterForMenu.value.id)); },
        visible: hasPermission('cash_registers.manage'),
    },
    { separator: true },
    {
        label: 'Eliminar',
        icon: 'pi pi-trash',
        class: 'text-red-500',
        command: () => confirmDelete(selectedRegisterForMenu.value),
        visible: hasPermission('cash_registers.manage'),
    },
]);

const toggleMenu = (event, data) => {
    selectedRegisterForMenu.value = data;
    menu.value.toggle(event);
};

const openRegister = (register) => router.get(route('cash-registers.show', register.id));

const onRowClick = (event) => {
    const target = event.originalEvent.target;
    if (target.closest('button') || target.closest('.p-button')) {
        return;
    }

    openRegister(event.data);
};

const statusDotClass = (isInUse) => (isInUse
    ? 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)] animate-pulse'
    : 'bg-gray-400');
</script>

<template>
    <AppLayout title="Cajas registradoras">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Cajas registradoras">
                <template #actions>
                    <span v-tooltip.bottom="limitReached ? `Límite de ${cashRegisterLimit} cajas alcanzado` : 'Crear nueva caja'"
                        class="flex-grow md:flex-none">
                        <Link :href="route('cash-registers.create')" :class="{ 'pointer-events-none': limitReached }" class="block">
                            <Button v-if="hasPermission('cash_registers.manage')" label="Nueva caja" icon="pi pi-plus"
                                severity="warning" :disabled="limitReached" class="w-full md:w-auto" />
                        </Link>
                    </span>
                </template>
            </PageHeader>

            <!-- Aviso de límite del plan -->
            <div v-if="limitReached" class="bg-accent-orange-soft border border-gray-200 dark:border-[#3a3a3a] rounded-border p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div class="flex items-center gap-3">
                    <i class="pi pi-exclamation-circle text-accent-orange-strong !text-xl"></i>
                    <div>
                        <p class="font-bold text-sm text-gray-900 dark:text-white m-0">Límite de cajas alcanzado</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400 m-0 mt-0.5">Has alcanzado el límite de cajas registradoras de tu plan actual.</p>
                    </div>
                </div>
                <Link :href="route('subscription.manage')" class="w-full sm:w-auto">
                    <Button label="Mejorar plan" size="small" severity="warning" class="w-full sm:w-auto" />
                </Link>
            </div>

            <TableToolbar v-model:search="search" placeholder="Buscar caja o sucursal..."
                :tabs="sessionTabs" :active-tab="filterValues.session" :filter-count="activeFilterCount"
                :sort-options="sortOptions" :sort-value="sortValue"
                @update:active-tab="setFilter('session', $event)" @update:sort-value="sortValue = $event"
                @open-filters="isFiltersOpen = true" />

            <FilterPanel v-model:visible="isFiltersOpen" title="Filtros de cajas"
                :active-count="activeFilterCount" @clear="clearFilters" @apply="isFiltersOpen = false">
                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Estatus del servicio</label>
                    <Select :model-value="filterValues.status" :options="statusOptions" optionLabel="label"
                        optionValue="value" :pt="selectPt" @update:model-value="setFilter('status', $event)" />
                </div>
            </FilterPanel>


            <!-- Tabla de cajas (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable :value="cashRegisters.data" lazy paginator :totalRecords="cashRegisters.total"
                    :rows="cashRegisters.per_page" :rowsPerPageOptions="[20, 50, 100]"
                    :sortField="sortField" :sortOrder="sortOrderNumber" dataKey="id" removableSort rowHover
                    class="cursor-pointer" tableStyle="min-width: 54rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} cajas"
                    :pt="dataTablePt" @page="onPage" @sort="onSort" @row-click="onRowClick">
                    <Column field="name" header="Nombre / identificador" sortable style="min-width: 16rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-8 h-8 shrink-0 rounded-full bg-accent-blue-soft text-accent-blue-strong flex items-center justify-center">
                                    <i class="pi pi-desktop !text-sm"></i>
                                </div>
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.name }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column header="Sucursal asignada" style="min-width: 12rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                <i class="pi pi-building !text-2xs"></i> {{ data.branch?.name || '--' }}
                            </span>
                        </template>
                    </Column>

                    <Column field="is_active" header="Estatus de servicio" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <Tag :value="data.is_active ? 'Activa' : 'Inactiva'"
                                :severity="data.is_active ? 'success' : 'secondary'" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column field="in_use" header="Estado de sesión" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="statusDotClass(data.in_use)"></span>
                                <span class="text-2xs uppercase tracking-widest font-bold"
                                    :class="data.in_use ? 'text-accent-green-strong' : 'text-gray-500'">
                                    {{ data.in_use ? 'Sesión abierta' : 'Cerrada' }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column headerStyle="width: 5rem; text-align: center">
                        <template #body="{ data }">
                            <Button @click.stop="toggleMenu($event, data)" icon="pi pi-ellipsis-v" text rounded
                                class="!w-8 !h-8" aria-haspopup="true" aria-controls="cash-register-overlay-menu"
                                v-tooltip.top="'Más acciones'" />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-desktop" message="No hay cajas registradoras que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>


            <!-- Tarjetas de cajas (móvil) -->
            <TableCardList :items="cashRegisters.data" :paginator="cashRegisters"
                :rowsPerPageOptions="[20, 50, 100]"
                empty-icon="pi pi-desktop"
                empty-message="No hay cajas registradoras que coincidan con la búsqueda actual."
                @page="onPage">
                <template #item="{ item }">
                    <div class="cursor-pointer" @click="openRegister(item)">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 shrink-0 rounded-full bg-accent-blue-soft text-accent-blue-strong flex items-center justify-center">
                                    <i class="pi pi-desktop !text-sm"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ item.name }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 truncate flex items-center gap-1.5">
                                        <i class="pi pi-building !text-2xs"></i>{{ item.branch?.name || 'Sin sucursal' }}
                                    </p>
                                </div>
                            </div>
                            <Tag :value="item.is_active ? 'Activa' : 'Inactiva'"
                                :severity="item.is_active ? 'success' : 'secondary'" :pt="tagPt" class="shrink-0" />
                        </div>

                        <div class="mt-3 flex items-center gap-2">
                            <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="statusDotClass(item.in_use)"></span>
                            <span class="text-2xs uppercase tracking-widest font-bold"
                                :class="item.in_use ? 'text-accent-green-strong' : 'text-gray-500'">
                                {{ item.in_use ? 'Sesión abierta' : 'Cerrada' }}
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1"
                            @click.stop>
                            <Button icon="pi pi-eye" text rounded class="!w-9 !h-9"
                                v-tooltip.top="'Ver detalles'" @click="openRegister(item)" />
                            <template v-if="hasPermission('cash_registers.manage')">
                                <Button icon="pi pi-pencil" text rounded class="!w-9 !h-9"
                                    v-tooltip.top="'Editar caja'"
                                    @click="router.get(route('cash-registers.edit', item.id))" />
                                <Button icon="pi pi-trash" text rounded severity="danger" class="!w-9 !h-9"
                                    v-tooltip.top="'Eliminar caja'" @click="confirmDelete(item)" />
                            </template>
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-desktop"
                        message="No hay cajas registradoras que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="menu" id="cash-register-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>
    </AppLayout>
</template>

