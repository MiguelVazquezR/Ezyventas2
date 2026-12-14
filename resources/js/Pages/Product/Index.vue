<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ManageStockModal from './Partials/ManageStockModal.vue';
import ImportProductsModal from './Partials/ImportProductsModal.vue';
import ExportProductsModal from './Partials/ExportProductsModal.vue';
import ProductNavigation from './Partials/ProductNavigation.vue';
import InventorySummaryModal from './Partials/InventorySummaryModal.vue';
import ProductDrawerDetails from './Partials/ProductDrawerDetails.vue';
import BulkEditProductsModal from './Partials/BulkEditProductsModal.vue';
import ProductVisibilityToggles from './Partials/ProductVisibilityToggles.vue';
import PrintModal from '@/Components/PrintModal.vue';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import FilterPanel from '@/Components/Tables/FilterPanel.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import ColumnFilterMenu from '@/Components/Tables/ColumnFilterMenu.vue';
import { dataTablePt, drawerPt, menuPt, selectPt, tagPt } from '@/Components/Tables/pt';
import { useConfirm } from 'primevue/useconfirm';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    products: Object,
    filters: Object,
    productLimit: Number,
    productUsage: Number,
    availableTemplates: Array,
    stockByCategory: Array,
    userBankAccounts: Array,
    reportCategories: { type: Array, default: () => [] },
    productCounts: { type: Object, default: () => ({ all: 0, low: 0, out: 0 }) },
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
    routeName: 'products.index',
    filters: props.filters,
    defaults: { stock: 'all', reserved: 'all', category_id: null },
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const isFiltersOpen = ref(false);

const stockTabs = computed(() => [
    { label: `Todos (${props.productCounts.all ?? 0})`, value: 'all' },
    { label: `Stock bajo (${props.productCounts.low ?? 0})`, value: 'low' },
    { label: `Agotados (${props.productCounts.out ?? 0})`, value: 'out' },
]);

const sortOptions = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Precio mayor', value: 'selling_price:desc' },
    { label: 'Menos existencias', value: 'current_stock:asc' },
];

const reservedOptions = [
    { label: 'Todos los productos', value: 'all' },
    { label: 'Con apartados', value: 'with_reserved' },
    { label: 'Sin apartados', value: 'without_reserved' },
];

const categoryOptions = computed(() => [
    { label: 'Todas las categorías', value: null },
    ...props.reportCategories.map((category) => ({ label: category.name, value: category.id })),
]);

// --- PERMISOS Y CONTADORES DE LA PÁGINA ---
const hasOnlineStore = computed(() => page.props.auth.active_modules?.includes('module_online_store'));

const limitReached = computed(() => {
    if (props.productLimit === -1) return false;
    return props.productUsage >= props.productLimit;
});

const totalStock = computed(() => {
    if (!props.stockByCategory || props.stockByCategory.length === 0) {
        return 0;
    }
    return props.stockByCategory.reduce((total, category) => {
        return total + (Number(category.products_sum_current_stock) || 0);
    }, 0);
});

// --- ESTADO DE SELECCIÓN Y MODALES ---
const selectedProducts = ref([]);
const showManageStockModal = ref(false);
const productsForStockModal = ref([]);
const showImportModal = ref(false);
const showExportModal = ref(false);
const showBulkEditModal = ref(false);

const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

const isDrawerVisible = ref(false);
const selectedProductDetails = ref(null);
const showInventorySummary = ref(false);
const isScannerVisible = ref(false);

// --- HELPERS DE STOCK Y VARIANTES ---
const getVariants = (product) => {
    if (!product) return [];
    return product.product_attributes || product.productAttributes || [];
};

const hasVariants = (product) => getVariants(product).length > 0;

const isComposite = (product) => product.components && product.components.length > 0;

const isBulk = (product) => product.is_bulk;

const getCalculatedStock = (product) => {
    if (!product) return 0;
    if (hasVariants(product)) {
        return getVariants(product).reduce((sum, variant) => sum + (Number(variant.current_stock) || 0), 0);
    }
    return Number(product.current_stock) || 0;
};

const getCalculatedReserved = (product) => {
    if (!product) return 0;
    if (hasVariants(product)) {
        return getVariants(product).reduce((sum, variant) => sum + (Number(variant.reserved_stock) || 0), 0);
    }
    return Number(product.reserved_stock) || 0;
};

const getAvailableStock = (product) => getCalculatedStock(product) - getCalculatedReserved(product);

// Una variante está en déficit cuando su stock disponible neto es negativo:
// vendieron (o apartaron) sin haber hecho la entrada de stock correspondiente.
const getNegativeVariants = (product) => {
    if (!product) return [];
    return getVariants(product).filter((variant) => {
        const current = Number(variant.current_stock) || 0;
        const reserved = Number(variant.reserved_stock) || 0;
        return current - reserved < 0;
    });
};

const hasNegativeVariants = (product) => getNegativeVariants(product).length > 0;

const getVariantsTooltip = (product) => {
    const totalVariants = getVariants(product).length;
    const negativeCount = getNegativeVariants(product).length;

    if (negativeCount === 0) {
        return `Se suman existencias de ${totalVariants} variantes`;
    }

    const warning = negativeCount === 1
        ? 'Tienes 1 variante con existencias negativas, revísala'
        : `Tienes ${negativeCount} variantes con existencias negativas, revísalas`;

    return `Se suman existencias de ${totalVariants} variantes<br><span class="text-red-500 font-bold">⚠️ ${warning}</span>`;
};

const getStockSeverity = (product) => {
    const availableStock = getAvailableStock(product);
    if (availableStock <= 0) return 'danger';
    const minStock = Number(product.min_stock);
    if (minStock && availableStock <= minStock) {
        return 'warn';
    }
    return 'success';
};

// Formateador de stock (hasta 3 decimales para granel, 0 para productos normales)
const formatStock = (stock, isBulkProduct) => {
    const num = Number(stock) || 0;
    if (isBulkProduct) {
        return new Intl.NumberFormat('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(num);
    }
    return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(Math.round(num));
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

const openStockModal = (products) => {
    productsForStockModal.value = Array.isArray(products) ? products : [products];
    showManageStockModal.value = true;
};

const openPrintModal = (product) => {
    printDataSource.value = { type: 'product', id: product.id };
    isPrintModalVisible.value = true;
};

const toolbarMenu = ref();
const toggleToolbarMenu = (event) => toolbarMenu.value.toggle(event);

// "Más opciones": el inventario va siempre disponible y la importación /
// exportación se agregan sólo cuando el usuario tiene el permiso. El reporte
// de inventario vive ahora dentro de los reportes financieros.
const toolbarMenuItems = computed(() => {
    const items = [
        {
            label: 'Resumen de inventario',
            icon: 'pi pi-chart-pie',
            command: () => { showInventorySummary.value = true; },
        },
    ];

    if (hasPermission('financial_reports.access')) {
        items.push({
            label: 'Reportes de inventario',
            icon: 'pi pi-file',
            command: () => { router.visit(route('financial-control.inventory')); },
        });
    }

    if (hasPermission('products.import_export')) {
        items.push(
            { separator: true },
            {
                label: 'Importar productos',
                icon: 'pi pi-upload',
                command: () => { showImportModal.value = true; },
            },
            {
                label: 'Exportar a excel',
                icon: 'pi pi-download',
                command: () => { showExportModal.value = true; },
            },
        );
    }

    return items;
});

const goToDetails = (id) => {
    if (hasPermission('products.see_details')) {
        router.visit(route('products.show', id));
    }
};

const openProduct = (product) => {
    const clickAction = page.props.auth.preferences?.product_table_row_click_action || 'Vista lateral con algunos detalles';

    if (clickAction === 'Redirección a vista de detalles') {
        router.get(route('products.show', product.id));
    } else {
        selectedProductDetails.value = product;
        isDrawerVisible.value = true;
    }
};

const onRowClick = (event) => {
    const target = event.originalEvent.target;
    if (target.closest('button') || target.closest('.p-image-preview-indicator') || target.closest('.p-checkbox')) {
        return;
    }

    openProduct(event.data);
};

const deleteSelectedProducts = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar los ${selectedProducts.value.length} productos seleccionados? Esta acción no se puede deshacer.`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedProducts.value.map((product) => product.id);
            router.post(route('products.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => { selectedProducts.value = []; },
                preserveScroll: true,
            });
        },
    });
};

const menu = ref();
const selectedProductForMenu = ref(null);

const deleteSingleProduct = () => {
    if (!selectedProductForMenu.value) return;

    const productToDelete = selectedProductForMenu.value;

    confirm.require({
        message: `¿Estás seguro de que quieres eliminar el producto "${productToDelete.name}"?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        accept: () => {
            router.delete(route('products.destroy', productToDelete.id), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedProducts.value = selectedProducts.value.filter((product) => product.id !== productToDelete.id);
                },
            });
        },
    });
};

const toggleOnline = (product) => {
    product.show_online = !product.show_online;
    router.put(route('products.toggle-online', product.id), {}, {
        preserveScroll: true,
        onError: () => { product.show_online = !product.show_online; },
    });
};

const toggleFeatured = (product) => {
    product.is_featured = !product.is_featured;
    router.put(route('products.toggle-featured', product.id), {}, {
        preserveScroll: true,
        onError: () => { product.is_featured = !product.is_featured; },
    });
};

const togglePos = (product) => {
    product.show_in_pos = !product.show_in_pos;
    router.put(route('products.toggle-pos', product.id), {}, {
        preserveScroll: true,
        onError: () => { product.show_in_pos = !product.show_in_pos; },
    });
};

const menuItems = ref([
    { label: 'Ver', icon: 'pi pi-eye', command: () => { if (selectedProductForMenu.value) router.get(route('products.show', selectedProductForMenu.value.id)); }, visible: hasPermission('products.see_details') },
    { label: 'Editar', icon: 'pi pi-pencil', command: () => { if (selectedProductForMenu.value) router.get(route('products.edit', selectedProductForMenu.value.id)); }, visible: hasPermission('products.edit') },
    { separator: true },
    { label: 'Entrada/salida de stock', icon: 'pi pi-box', class: 'text-green-600', command: () => openStockModal(selectedProductForMenu.value), visible: hasPermission('products.manage_stock') },
    { label: 'Imprimir etiqueta', icon: 'pi pi-print', command: () => { if (selectedProductForMenu.value) openPrintModal(selectedProductForMenu.value); }, visible: hasPermission('pos.access') },
    { separator: true },
    { label: 'Agregar promoción', icon: 'pi pi-percentage', command: () => { if (selectedProductForMenu.value) router.get(route('products.promotions.create', selectedProductForMenu.value.id)); }, visible: hasPermission('products.manage_promos') },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteSingleProduct, visible: hasPermission('products.delete') },
]);

const toggleMenu = (event, data) => {
    selectedProductForMenu.value = data;
    menu.value.toggle(event);
};

// --- ESCÁNER POR CÁMARA (sólo en la vista móvil) ---
// En el teléfono no hay lector físico: la cámara lee el código del producto y lo
// escribe en el buscador, que es el que filtra la lista.
const handleScannedCode = (code) => {
    isScannerVisible.value = false;

    const cleanCode = String(code ?? '').trim();

    if (!cleanCode) return;

    search.value = cleanCode;
};
</script>

<template>
    <AppLayout title="Mis productos">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Catálogo de productos">
                <template #actions>
                    <Button
                        v-if="hasPermission('products.manage_stock')"
                        label="Hacer conteo de inventario"
                        icon="pi pi-clipboard"
                        severity="secondary"
                        outlined
                        class="flex-grow md:flex-none"
                        v-tooltip.bottom="'Contar existencias con el escáner o el buscador'"
                        @click="router.get(route('products.inventory-count.index'))"
                    />
                    <Button
                        v-if="hasPermission('products.create')"
                        label="Nuevo producto"
                        icon="pi pi-plus"
                        severity="warning"
                        :disabled="limitReached"
                        class="flex-grow md:flex-none"
                        v-tooltip.bottom="limitReached ? `Límite de ${productLimit} productos alcanzado` : 'Crear nuevo producto'"
                        @click="router.get(route('products.create'))"
                    />
                    <Button
                        icon="pi pi-chevron-down"
                        severity="warning"
                        v-tooltip.top="'Más opciones'"
                        aria-haspopup="true"
                        aria-controls="product-toolbar-menu"
                        @click="toggleToolbarMenu"
                    />
                </template>
            </PageHeader>

            <ProductNavigation v-if="hasPermission('products.manage_global_products')" />

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por código o nombre..."
                :tabs="stockTabs"
                :active-tab="filterValues.stock"
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                :selected-count="selectedProducts.length"
                @update:active-tab="setFilter('stock', $event)"
                @update:sort-value="sortValue = $event"
                @open-filters="isFiltersOpen = true"
                @clear-selection="selectedProducts = []"
            >
                <template #bulk>
                    <Button
                        v-if="hasPermission('products.edit')"
                        label="Edición rápida"
                        icon="pi pi-pencil"
                        size="small"
                        severity="success"
                        outlined
                        @click="showBulkEditModal = true"
                    />
                    <Button
                        v-if="hasPermission('products.manage_stock')"
                        label="Ajustar stock"
                        icon="pi pi-box"
                        size="small"
                        severity="info"
                        outlined
                        @click="openStockModal(selectedProducts)"
                    />
                    <Button
                        v-if="hasPermission('products.delete')"
                        label="Eliminar"
                        icon="pi pi-trash"
                        size="small"
                        severity="danger"
                        outlined
                        @click="deleteSelectedProducts"
                    />
                </template>

                <template #search-trailing>
                    <Button
                        icon="pi pi-camera"
                        severity="secondary"
                        outlined
                        class="md:!hidden shrink-0"
                        aria-label="Escanear código con la cámara"
                        v-tooltip.top="'Escanear código con la cámara'"
                        @click="isScannerVisible = true"
                    />
                </template>
            </TableToolbar>

            <FilterPanel
                v-model:visible="isFiltersOpen"
                title="Filtros de productos"
                :active-count="activeFilterCount"
                @clear="clearFilters"
                @apply="isFiltersOpen = false"
            >
                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Apartados</label>
                    <Select
                        :modelValue="filterValues.reserved"
                        :options="reservedOptions"
                        optionLabel="label"
                        optionValue="value"
                        :pt="selectPt"
                        @update:modelValue="setFilter('reserved', $event)"
                    />
                </div>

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

            <!-- Tabla de productos (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="products.data"
                    v-model:selection="selectedProducts"
                    lazy
                    paginator
                    :totalRecords="products.total"
                    :rows="products.per_page"
                    :rowsPerPageOptions="[20, 50, 100, 200]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    class="cursor-pointer"
                    tableStyle="min-width: 62rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} productos"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                    @row-click="onRowClick"
                >
                    <Column selectionMode="multiple" headerStyle="width: 3rem" />

                    <Column field="name" header="Producto" sortable style="min-width: 18rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-3">
                                <div @click.stop
                                    class="w-10 h-10 shrink-0 flex items-center justify-center bg-product-image dark:bg-[#1a1a1a] rounded-xl overflow-hidden border border-gray-200 dark:border-[#3a3a3a]">
                                    <Image v-if="data.media && data.media.length > 0" :src="data.media[0].original_url"
                                        :alt="data.name" preview class="!w-full !h-full"
                                        imageClass="!w-full !h-full object-cover"
                                        :pt="{ root: { class: '!w-full !h-full flex items-center justify-center' } }" />
                                    <i v-else class="pi pi-image !text-sm text-gray-400"></i>
                                </div>

                                <div class="flex flex-col gap-1 min-w-0">
                                    <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.name }}</span>
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono text-2xs text-gray-500">{{ data.sku || 'Sin código' }}</span>
                                        <Tag v-if="isComposite(data)" value="Kit/Combo" severity="contrast" :pt="tagPt" />
                                        <Tag v-else-if="isBulk(data)" value="Granel" severity="warn" :pt="tagPt" />
                                    </div>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column field="category.name" sortable style="min-width: 10rem">
                        <template #header>
                            <div class="flex items-center gap-1">
                                <!-- Reuses the PrimeVue column title class so the label keeps the same
                                     weight and size as the headers rendered from the `header` prop. -->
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
                            <Tag v-if="data.category" :value="data.category.name" severity="secondary" :pt="tagPt" />
                            <span v-else class="text-sm text-gray-500">Sin categoría</span>
                        </template>
                    </Column>

                    <Column field="current_stock" header="Existencias" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <div v-if="isComposite(data)" class="flex items-center gap-2">
                                <Tag value="Dinámico" severity="info" icon="pi pi-link" :pt="tagPt"
                                    v-tooltip.top="'Stock dependiente de sus componentes'" />
                            </div>
                            <div v-else class="flex items-center gap-2">
                                <Tag :value="formatStock(getAvailableStock(data), isBulk(data))"
                                    :severity="getStockSeverity(data)" :pt="tagPt" />

                                <Tag v-if="getCalculatedReserved(data) > 0"
                                    :value="`${formatStock(getCalculatedReserved(data), isBulk(data))} apartado(s)`"
                                    severity="secondary" :pt="tagPt"
                                    v-tooltip.bottom="`Stock físico total: ${formatStock(getCalculatedStock(data), isBulk(data))}`" />

                                <i v-if="hasVariants(data)" class="pi pi-sitemap !text-xs cursor-help"
                                    :class="hasNegativeVariants(data) ? 'text-red-500' : 'text-gray-400'"
                                    v-tooltip.top="{ value: getVariantsTooltip(data), escape: false }"></i>
                            </div>
                        </template>
                    </Column>

                    <Column field="selling_price" header="Precio" sortable style="min-width: 8rem">
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg text-gray-900 dark:text-white">
                                {{ formatCurrency(data.selling_price) }}
                            </span>
                        </template>
                    </Column>

                    <Column header="Visibilidad" style="min-width: 9rem">
                        <template #body="{ data }">
                            <ProductVisibilityToggles :product="data" :has-online-store="hasOnlineStore"
                                @toggle-pos="togglePos(data)" @toggle-online="toggleOnline(data)"
                                @toggle-featured="toggleFeatured(data)" />
                        </template>
                    </Column>

                    <Column headerStyle="width: 6rem; text-align: center">
                        <template #body="{ data }">
                            <div class="flex items-center justify-center gap-1">
                                <Button v-if="data.sku && hasPermission('pos.access')" @click.stop="openPrintModal(data)"
                                    icon="pi pi-print" text rounded severity="secondary" class="!w-8 !h-8"
                                    v-tooltip.top="'Imprimir etiqueta'" />
                                <Button @click.stop="toggleMenu($event, data)" icon="pi pi-ellipsis-v" text rounded
                                    class="!w-8 !h-8" aria-haspopup="true" aria-controls="product-overlay-menu"
                                    v-tooltip.top="'Más acciones'" />
                            </div>
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-box" message="No hay productos que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="resetAll" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>

            <!-- Tarjetas de productos (móvil) -->
            <TableCardList
                :items="products.data"
                :paginator="products"
                empty-icon="pi pi-box"
                empty-message="No hay productos que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: product }">
                    <div @click="openProduct(product)">
                        <div class="flex items-start gap-3">
                            <div @click.stop
                                class="w-14 h-14 shrink-0 flex items-center justify-center bg-product-image dark:bg-[#1a1a1a] rounded-2xl overflow-hidden border border-gray-200 dark:border-[#3a3a3a]">
                                <Image v-if="product.media && product.media.length > 0" :src="product.media[0].original_url"
                                    :alt="product.name" preview class="!w-full !h-full"
                                    imageClass="!w-full !h-full object-cover"
                                    :pt="{ root: { class: '!w-full !h-full flex items-center justify-center' } }" />
                                <i v-else class="pi pi-image !text-lg text-gray-400"></i>
                            </div>

                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 w-full">
                                        <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0 mb-0">{{ product.name }}</p>
                                        <div class="flex items-center gap-1.5 mt-1 min-w-0">
                                            <i v-if="product.sku" class="pi pi-barcode !text-2xs text-gray-400 shrink-0"></i>
                                            <span class="font-mono text-xs text-gray-500 truncate">{{ product.sku || 'Sin código' }}</span>
                                        </div>
                                    </div>
                                    <Checkbox v-model="selectedProducts" :value="product" @click.stop class="shrink-0 mt-0.5" />
                                </div>

                                <div v-if="isComposite(product) || isBulk(product)" class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                    <Tag v-if="isComposite(product)" value="Kit/Combo" severity="contrast" :pt="tagPt" />
                                    <Tag v-else value="Venta a granel" severity="warn" :pt="tagPt" />
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Precio</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(product.selling_price) }}</span>
                            </div>
                            <div class="flex flex-wrap items-center justify-end gap-1.5 min-w-0">
                                <Tag v-if="isComposite(product)" value="Stock dinámico" severity="info" icon="pi pi-link" :pt="tagPt" />
                                <template v-else>
                                    <Tag :value="`${formatStock(getAvailableStock(product), isBulk(product))} disp.`"
                                        :severity="getStockSeverity(product)" :pt="tagPt" />
                                    <Tag v-if="getCalculatedReserved(product) > 0"
                                        :value="`${formatStock(getCalculatedReserved(product), isBulk(product))} apartados`"
                                        severity="secondary" :pt="tagPt"
                                        v-tooltip.top="`Stock físico total: ${formatStock(getCalculatedStock(product), isBulk(product))}`" />
                                </template>
                                <i v-if="hasVariants(product)" class="pi pi-sitemap !text-xs cursor-help"
                                    :class="hasNegativeVariants(product) ? 'text-red-500' : 'text-gray-400'"
                                    v-tooltip.top="{ value: getVariantsTooltip(product), escape: false }"></i>
                            </div>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-between gap-2">
                            <ProductVisibilityToggles :product="product" :has-online-store="hasOnlineStore"
                                @toggle-pos="togglePos(product)" @toggle-online="toggleOnline(product)"
                                @toggle-featured="toggleFeatured(product)" />

                            <div class="flex items-center gap-1" @click.stop>
                                <Button v-if="product.sku && hasPermission('pos.access')" icon="pi pi-print" text rounded
                                    severity="secondary" class="!w-9 !h-9" @click="openPrintModal(product)"
                                    v-tooltip.top="'Imprimir etiqueta'" />
                                <Button icon="pi pi-ellipsis-v" text rounded class="!w-9 !h-9"
                                    @click="toggleMenu($event, product)" aria-haspopup="true"
                                    aria-controls="product-overlay-menu" v-tooltip.top="'Más acciones'" />
                            </div>
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-box" message="No hay productos que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="resetAll" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="toolbarMenu" id="product-toolbar-menu" :model="toolbarMenuItems" :popup="true" :pt="menuPt" />
            <Menu ref="menu" id="product-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />

            <!-- Vista rápida del producto -->
            <Drawer v-model:visible="isDrawerVisible" position="right" class="w-full md:!w-[32rem]" :pt="drawerPt">
                <template #header>
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 shrink-0 flex items-center justify-center bg-accent-blue-soft rounded-full">
                            <i class="pi pi-box !text-sm text-accent-blue-strong"></i>
                        </div>
                        <span class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">Vista rápida</span>
                    </div>
                </template>

                <ProductDrawerDetails
                    v-if="selectedProductDetails"
                    :product="selectedProductDetails"
                    :can-see-details="hasPermission('products.see_details')"
                    @go-to-details="goToDetails"
                />
            </Drawer>

            <!-- Modales de inventario e importación -->
            <ManageStockModal
                :visible="showManageStockModal"
                :products="productsForStockModal"
                @update:visible="showManageStockModal = false"
            />

            <BulkEditProductsModal
                v-model:visible="showBulkEditModal"
                :products="selectedProducts"
                @success="selectedProducts = []"
            />

            <ImportProductsModal :visible="showImportModal" @update:visible="showImportModal = false" />

            <ExportProductsModal v-model:visible="showExportModal" />

            <InventorySummaryModal
                v-model:visible="showInventorySummary"
                :stock-by-category="stockByCategory"
                :total-stock="totalStock"
            />

            <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedCode" />

            <PrintModal
                v-if="printDataSource"
                v-model:visible="isPrintModalVisible"
                :data-source="printDataSource"
                :available-templates="availableTemplates"
            />
        </div>
    </AppLayout>
</template>
