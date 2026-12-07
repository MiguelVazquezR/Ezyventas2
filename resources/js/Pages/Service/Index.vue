<script setup>
import { computed, ref } from 'vue';
import { router, usePage, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import ImportServicesModal from './Partials/ImportServicesModal.vue';
import ServiceDrawerDetails from './Partials/ServiceDrawerDetails.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import FilterPanel from '@/Components/Tables/FilterPanel.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import ColumnFilterMenu from '@/Components/Tables/ColumnFilterMenu.vue';
import { dataTablePt, drawerPt, menuPt, selectPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    services: Object,
    filters: Object,
    categories: { type: Array, default: () => [] },
    serviceLimitReached: Boolean,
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
    clearFilters,
    resetAll,
} = useTableQuery({
    routeName: 'services.index',
    filters: props.filters,
    defaults: { category_id: null },
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const isFiltersOpen = ref(false);

const sortOptions = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Categoría (A-Z)', value: 'category.name:asc' },
    { label: 'Precio mayor', value: 'base_price:desc' },
    { label: 'Precio menor', value: 'base_price:asc' },
];

const categoryOptions = computed(() => [
    { label: 'Todas las categorías', value: null },
    ...props.categories.map((category) => ({ label: category.name, value: category.id })),
]);

// --- ESTADO DE SELECCIÓN, MENÚS Y MODALES ---
const selectedServices = ref([]);
const showImportModal = ref(false);

const isDrawerVisible = ref(false);
const drawerService = ref(null);

const headerMenu = ref();
const toggleHeaderMenu = (event) => headerMenu.value.toggle(event);

// "Más opciones": importación y exportación del catálogo de servicios.
const toolbarMenuItems = computed(() => [
    {
        label: 'Importar servicios',
        icon: 'pi pi-upload',
        command: () => { showImportModal.value = true; },
    },
    {
        label: 'Exportar servicios',
        icon: 'pi pi-download',
        command: () => { window.location.href = route('import-export.services.export'); },
    },
]);

const menu = ref();
const selectedServiceForMenu = ref(null);

const deleteSingleService = () => {
    if (!selectedServiceForMenu.value) return;

    const serviceToDelete = selectedServiceForMenu.value;

    confirm.require({
        message: `¿Estás seguro de que quieres eliminar "${serviceToDelete.name}"?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('services.destroy', serviceToDelete.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedServices.value = selectedServices.value.filter((service) => service.id !== serviceToDelete.id);
                    if (drawerService.value?.id === serviceToDelete.id) {
                        isDrawerVisible.value = false;
                    }
                },
            });
        },
    });
};

const deleteSelectedServices = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar los ${selectedServices.value.length} servicios seleccionados? Esta acción no se puede deshacer.`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedServices.value.map((service) => service.id);

            router.post(route('services.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => {
                    selectedServices.value = [];
                    isDrawerVisible.value = false;
                },
                preserveScroll: true,
            });
        },
    });
};

const menuItems = ref([
    { label: 'Ver detalles', icon: 'pi pi-eye', command: () => router.get(route('services.show', selectedServiceForMenu.value.id)), visible: hasPermission('services.catalog.see_details') },
    { label: 'Editar servicio', icon: 'pi pi-pencil', command: () => router.get(route('services.edit', selectedServiceForMenu.value.id)), visible: hasPermission('services.catalog.edit') },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteSingleService, visible: hasPermission('services.catalog.delete') },
]);

const toggleMenu = (event, data) => {
    selectedServiceForMenu.value = data;
    menu.value.toggle(event);
};
// --- NAVEGACIÓN ---
const onRowClick = (event) => {
    const target = event.originalEvent.target;

    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox')) {
        return;
    }

    openService(event.data);
};

// Abre el servicio respetando la preferencia de navegación del usuario.
const openService = (service) => {
    const clickAction = page.props.auth.preferences?.service_table_row_click_action || 'Vista lateral con algunos detalles';

    if (clickAction === 'Redirección a vista de detalles') {
        router.get(route('services.show', service.id));
    } else {
        drawerService.value = service;
        isDrawerVisible.value = true;
    }
};

const goToDetails = (id) => router.visit(route('services.show', id));
const goToEdit = (id) => router.visit(route('services.edit', id));

// --- HELPERS DE FORMATO ---
const formatCurrency = (value) => {
    const num = Number(value);
    if (Number.isNaN(num)) return '$0.00';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num);
};

const variantCount = (service) => (service.variants ? service.variants.length : 0);
</script>

<template>
    <AppLayout title="Catálogo de servicios">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Catálogo de servicios">
                <template #actions>
                    <Button
                        v-if="hasPermission('services.catalog.create')"
                        label="Nuevo servicio"
                        icon="pi pi-plus"
                        severity="warning"
                        :disabled="serviceLimitReached"
                        class="flex-grow md:flex-none"
                        v-tooltip.bottom="serviceLimitReached ? 'Límite de servicios alcanzado' : 'Crear nuevo servicio'"
                        @click="router.get(route('services.create'))"
                    />
                    <Button
                        v-if="hasPermission('services.catalog.import_export')"
                        icon="pi pi-chevron-down"
                        severity="warning"
                        v-tooltip.top="'Más opciones'"
                        aria-haspopup="true"
                        aria-controls="service-toolbar-menu"
                        @click="toggleHeaderMenu"
                    />
                </template>
            </PageHeader>

            <!-- Banner de alerta de límite del plan -->
            <div v-if="serviceLimitReached" class="bg-accent-orange-soft border border-gray-200 dark:border-[#3a3a3a] rounded-border p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div class="flex items-center gap-3">
                    <i class="pi pi-exclamation-circle text-accent-orange-strong !text-xl"></i>
                    <div>
                        <p class="font-bold text-sm text-gray-900 dark:text-white m-0">Límite de servicios alcanzado</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400 m-0 mt-0.5">Has alcanzado el límite de servicios o variantes de tu plan actual.</p>
                    </div>
                </div>
                <Link :href="route('subscription.manage')">
                    <Button label="Mejorar plan" size="small" severity="warning" />
                </Link>
            </div>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar servicio..."
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                :selected-count="selectedServices.length"
                @update:sort-value="sortValue = $event"
                @open-filters="isFiltersOpen = true"
                @clear-selection="selectedServices = []"
            >
                <template #bulk>
                    <Button
                        v-if="hasPermission('services.catalog.delete')"
                        label="Eliminar"
                        icon="pi pi-trash"
                        size="small"
                        severity="danger"
                        outlined
                        @click="deleteSelectedServices"
                    />
                </template>
            </TableToolbar>

            <FilterPanel
                v-model:visible="isFiltersOpen"
                title="Filtros de servicios"
                :active-count="activeFilterCount"
                @clear="clearFilters"
                @apply="isFiltersOpen = false"
            >
                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Categoría</label>
                    <Select
                        :modelValue="filterValues.category_id"
                        :options="categoryOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todas las categorías"
                        showClear
                        :pt="selectPt"
                        @update:modelValue="setFilter('category_id', $event)"
                    />
                </div>
            </FilterPanel>
            <!-- Tabla de servicios (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="services.data"
                    v-model:selection="selectedServices"
                    lazy
                    paginator
                    :totalRecords="services.total"
                    :rows="services.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 62rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} servicios"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                    @row-click="onRowClick"
                >
                    <Column selectionMode="multiple" headerStyle="width: 3rem" />

                    <Column field="name" header="Servicio" sortable style="min-width: 16rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full bg-sky-500 shadow-[0_0_8px_rgba(14,165,233,0.7)] animate-pulse shrink-0"></span>
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.name }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column field="category.name" sortable style="min-width: 12rem">
                        <template #header>
                            <div class="flex items-center gap-1">
                                <!-- Reusa la clase del título de columna de PrimeVue para conservar
                                     el mismo peso y tamaño que los encabezados del prop `header`. -->
                                <span class="p-datatable-column-title">Categoría</span>
                                <ColumnFilterMenu
                                    :options="categoryOptions"
                                    :model-value="filterValues.category_id"
                                    tooltip="Filtrar por categoría"
                                    @update:model-value="setFilter('category_id', $event)"
                                />
                            </div>
                        </template>
                        <template #body="{ data }">
                            <Tag v-if="data.category" :value="data.category.name" severity="info" :pt="tagPt" />
                            <span v-else class="text-sm text-gray-500">Sin categoría</span>
                        </template>
                    </Column>

                    <Column field="base_price" header="Precio base" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span v-if="parseFloat(data.base_price) === 0" class="text-sm text-gray-500 italic">Variable</span>
                            <span v-else class="font-light tracking-tight text-lg text-gray-900 dark:text-white">
                                {{ formatCurrency(data.base_price) }}
                            </span>
                        </template>
                    </Column>

                    <Column field="duration_estimate" header="Duración" sortable style="min-width: 10rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400 truncate">{{ data.duration_estimate || 'Variable' }}</span>
                        </template>
                    </Column>
                    <Column header="Variantes" style="min-width: 8rem">
                        <template #body="{ data }">
                            <Tag
                                :value="String(variantCount(data))"
                                :severity="variantCount(data) > 0 ? 'info' : 'secondary'"
                                :pt="tagPt"
                                v-tooltip.top="variantCount(data) > 0 ? 'Ver variantes en el detalle' : 'Servicio único sin variantes'"
                            />
                        </template>
                    </Column>

                    <Column header="Sucursales" style="min-width: 12rem">
                        <template #body="{ data }">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <Tag
                                    v-for="branch in data.branches?.slice(0, 2)"
                                    :key="branch.id"
                                    :value="branch.name"
                                    severity="secondary"
                                    :pt="tagPt"
                                />
                                <Tag v-if="data.branches?.length > 2" :value="`+${data.branches.length - 2}`"
                                    severity="secondary" :pt="tagPt" class="cursor-help"
                                    v-tooltip.top="data.branches.slice(2).map((branch) => branch.name).join(', ')" />
                                <span v-if="!data.branches || data.branches.length === 0" class="text-sm text-gray-500 italic">
                                    Ninguna
                                </span>
                            </div>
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
                                aria-controls="service-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-wrench" message="No hay servicios registrados o que coincidan con la búsqueda.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>
            <!-- Tarjetas de servicios (móvil) -->
            <TableCardList
                :items="services.data"
                :paginator="services"
                empty-icon="pi pi-wrench"
                empty-message="No hay servicios registrados o que coincidan con la búsqueda."
                @page="onPage"
            >
                <template #item="{ item: service }">
                    <div @click="openService(service)">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 w-full">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500 shadow-[0_0_8px_rgba(14,165,233,0.7)] animate-pulse shrink-0"></span>
                                    <span class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ service.name }}</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                    <Tag v-if="service.category" :value="service.category.name" severity="info" :pt="tagPt" />
                                    <span v-else class="text-sm text-gray-500 italic">Sin categoría</span>
                                    <Tag :value="`${variantCount(service)} variantes`"
                                        :severity="variantCount(service) > 0 ? 'info' : 'secondary'"
                                        :pt="tagPt"
                                        v-tooltip.top="variantCount(service) > 0 ? 'Ver variantes en el detalle' : 'Servicio único sin variantes'" />
                                </div>
                            </div>
                            <Checkbox v-model="selectedServices" :value="service" @click.stop class="shrink-0 mt-0.5" />
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Precio base</span>
                                <span v-if="parseFloat(service.base_price) === 0" class="text-sm text-gray-500 italic">Variable</span>
                                <span v-else class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">
                                    {{ formatCurrency(service.base_price) }}
                                </span>
                            </div>
                            <span class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400 min-w-0">
                                <i class="pi pi-clock !text-2xs shrink-0"></i>
                                <span class="truncate">{{ service.duration_estimate || 'Duración variable' }}</span>
                            </span>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-1.5 min-h-5">
                            <Tag v-for="branch in service.branches?.slice(0, 2)" :key="branch.id"
                                :value="branch.name" severity="secondary" :pt="tagPt" />
                            <Tag v-if="service.branches?.length > 2" :value="`+${service.branches.length - 2}`"
                                severity="secondary" :pt="tagPt" class="cursor-help"
                                v-tooltip.top="service.branches.slice(2).map((branch) => branch.name).join(', ')" />
                            <span v-if="!service.branches || service.branches.length === 0"
                                class="text-xs text-gray-500 italic flex items-center gap-1">
                                <i class="pi pi-map-marker !text-2xs"></i>Sin sucursales
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1" @click.stop>
                            <Button v-if="hasPermission('services.catalog.see_details')" icon="pi pi-eye" text rounded
                                class="!w-9 !h-9" v-tooltip.top="'Ver detalle'" @click="openService(service)" />
                            <Button v-if="hasPermission('services.catalog.edit')" icon="pi pi-pencil" text rounded
                                class="!w-9 !h-9" v-tooltip.top="'Editar servicio'" @click="goToEdit(service.id)" />
                            <Button icon="pi pi-ellipsis-v" text rounded class="!w-9 !h-9"
                                aria-haspopup="true" aria-controls="service-overlay-menu"
                                v-tooltip.top="'Más acciones'" @click="toggleMenu($event, service)" />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-wrench" message="No hay servicios registrados o que coincidan con la búsqueda.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="headerMenu" id="service-toolbar-menu" :model="toolbarMenuItems" :popup="true" :pt="menuPt" />
            <Menu ref="menu" id="service-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>

        <!-- Detalles rápidos del servicio -->
        <Drawer v-model:visible="isDrawerVisible" position="right" class="w-full md:!w-[30rem]" :pt="drawerPt">
            <template #header>
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 shrink-0 flex items-center justify-center bg-accent-blue-soft rounded-full">
                        <i class="pi pi-wrench !text-sm text-accent-blue-strong"></i>
                    </div>
                    <span class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">Detalles rápidos</span>
                </div>
            </template>

            <ServiceDrawerDetails
                v-if="drawerService"
                :service="drawerService"
                :can-see-details="hasPermission('services.catalog.see_details')"
                :can-edit="hasPermission('services.catalog.edit')"
                @go-to-details="goToDetails(drawerService.id)"
                @go-to-edit="goToEdit(drawerService.id)"
            />
        </Drawer>

        <!-- Importación masiva de servicios -->
        <ImportServicesModal :visible="showImportModal" @update:visible="showImportModal = false" />
    </AppLayout>
</template>
