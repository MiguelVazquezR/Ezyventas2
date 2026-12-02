<script setup>
import { ref, watch, computed } from 'vue';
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
import ReportsModal from './Partials/ReportsModal.vue';
import { useConfirm } from "primevue/useconfirm";
import { usePermissions } from '@/Composables';
import { useToast } from "primevue/usetoast";

const props = defineProps({
    products: Object,
    filters: Object,
    productLimit: Number,
    productUsage: Number,
    availableTemplates: Array,
    stockByCategory: Array,
    userBankAccounts: Array,
    reportCategories: Array,
});

const page = usePage();

const confirm = useConfirm();
const toast = useToast();
const { hasPermission } = usePermissions();

const hasOnlineStore = computed(() => usePage().props.auth.active_modules?.includes('module_online_store'));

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

const selectedProducts = ref([]);
const showManageStockModal = ref(false);
const productsForStockModal = ref([]);
const showImportModal = ref(false);
const showExportModal = ref(false);
const showBulkEditModal = ref(false); 
const showReportsModal = ref(false);
const searchTerm = ref(props.filters.search || '');

// --- FILTRO POR APARTADOS (stock reservado) ---
const reservedOptions = [
    { label: 'Todos los productos', value: 'all' },
    { label: 'Con apartados', value: 'with_reserved' },
    { label: 'Sin apartados', value: 'without_reserved' },
];
const reservedFilter = ref(props.filters.reserved || 'all');

const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

// --- ESTADOS DEL DRAWER Y MODALES ADICIONALES ---
const isDrawerVisible = ref(false);
const selectedProductDetails = ref(null);
const showInventorySummary = ref(false); 

// --- HELPER FUNCTIONS PARA STOCK Y VARIANTES ---
const getVariants = (product) => {
    if (!product) return [];
    return product.product_attributes || product.productAttributes || [];
};

const hasVariants = (product) => {
    return getVariants(product).length > 0;
};

const isComposite = (product) => {
    return product.components && product.components.length > 0;
};

const isBulk = (product) => {
    return product.is_bulk;
};

const getCalculatedStock = (product) => {
    if (!product) return 0;
    if (hasVariants(product)) {
        return getVariants(product).reduce((sum, v) => sum + (Number(v.current_stock) || 0), 0);
    }
    return Number(product.current_stock) || 0;
};

const getCalculatedReserved = (product) => {
    if (!product) return 0;
    if (hasVariants(product)) {
        return getVariants(product).reduce((sum, v) => sum + (Number(v.reserved_stock) || 0), 0);
    }
    return Number(product.reserved_stock) || 0;
};

const getAvailableStock = (product) => {
    return getCalculatedStock(product) - getCalculatedReserved(product);
};

// --- VARIANTES EN DÉFICIT (existencias negativas) ---
// Una variante está en déficit cuando su stock disponible neto es negativo:
// vendieron (o apartaron) sin haber hecho la entrada de stock correspondiente.
const getNegativeVariants = (product) => {
    if (!product) return [];
    return getVariants(product).filter((v) => {
        const current = Number(v.current_stock) || 0;
        const reserved = Number(v.reserved_stock) || 0;
        return current - reserved < 0;
    });
};

const hasNegativeVariants = (product) => {
    return getNegativeVariants(product).length > 0;
};

// Contenido del tooltip del icono de variantes (soporta HTML con escape: false)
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

// Formateador de stock (Hasta 3 decimales para granel, 0 para normales)
const formatStock = (stock, isBulkProduct) => {
    const num = Number(stock) || 0;
    if (isBulkProduct) {
        return new Intl.NumberFormat('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(num);
    }
    return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(Math.round(num));
};

// --- GESTIÓN DE STOCK ---
const openStockModal = (products) => {
    productsForStockModal.value = Array.isArray(products) ? products : [products];
    showManageStockModal.value = true;
};

const openPrintModal = (product) => {
    printDataSource.value = {
        type: 'product',
        id: product.id
    };
    isPrintModalVisible.value = true;
};

const headerMenu = ref();
const toggleHeaderMenu = (event) => {
    headerMenu.value.toggle(event);
};
const splitButtonItems = ref([
    {
        label: 'Exportar a excel',
        icon: 'pi pi-download',
        command: () => showExportModal.value = true
    },
]);

const deleteSelectedProducts = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar los ${selectedProducts.value.length} productos seleccionados? Esta acción no se puede deshacer.`,
        header: 'Confirmación de eliminación masiva',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            const idsToDelete = selectedProducts.value.map(p => p.id);
            router.post(route('products.batchDestroy'), { ids: idsToDelete }, {
                onSuccess: () => selectedProducts.value = [],
                preserveScroll: true,
            });
        }
    });
};

const menu = ref();
const selectedProductForMenu = ref(null);

const deleteSingleProduct = () => {
    if (!selectedProductForMenu.value) return;
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar el producto "${selectedProductForMenu.value.name}"?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        accept: () => {
            router.delete(route('products.destroy', selectedProductForMenu.value.id), {
                preserveScroll: true,
                onSuccess: () => selectedProducts.value = selectedProducts.value.filter(p => p.id !== selectedProductForMenu.value.id),
            });
        }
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
    { separator: true },
    { label: 'Agregar promoción', icon: 'pi pi-percentage', command: () => { if (selectedProductForMenu.value) router.get(route('products.promotions.create', selectedProductForMenu.value.id)); }, visible: hasPermission('products.manage_promos') },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteSingleProduct, visible: hasPermission('products.delete') },
]);

const toggleMenu = (event, data) => {
    selectedProductForMenu.value = data;
    menu.value.toggle(event);
};

const fetchData = (options = {}) => {
    const queryParams = {
        page: options.page || 1,
        rows: options.rows || props.products.per_page,
        sortField: options.sortField ?? props.filters.sortField,
        // Preserva la dirección actual cuando solo cambian página/filas/búsqueda
        // (sin sortOrder explícito). Solo se aplica la nueva dirección al ordenar.
        sortOrder: options.sortOrder !== undefined && options.sortOrder !== 0
            ? (options.sortOrder === 1 ? 'asc' : 'desc')
            : (props.filters.sortOrder || 'desc'),
        search: searchTerm.value,
        reserved: reservedFilter.value,
    };
    router.get(route('products.index'), queryParams, { preserveState: true, replace: true, });
};
const onPage = (event) => fetchData({ page: event.page + 1, rows: event.rows });
const onSort = (event) => fetchData({ sortField: event.sortField, sortOrder: event.sortOrder });
watch(searchTerm, () => fetchData());
watch(reservedFilter, () => fetchData());

// --- ESCÁNER POR CÁMARA (sólo en la vista móvil) ---
// En el teléfono no hay lector físico: la cámara lee el código del producto y lo
// escribe en el buscador, que es el que filtra la lista.
const isScannerVisible = ref(false);

/**
 * El código leído entra al buscador y dispara el mismo filtro que la búsqueda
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

// --- ORDEN EN MÓVIL (la tabla no se muestra en pantallas pequeñas) ---
const MOBILE_SORT_OPTIONS = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Precio mayor', value: 'selling_price:desc' },
    { label: 'Menos existencias', value: 'current_stock:asc' },
];

const mobileSort = ref(`${props.filters.sortField || 'created_at'}:${props.filters.sortOrder || 'desc'}`);

watch(mobileSort, (value) => {
    if (!value) return;
    const [sortField, sortOrder] = value.split(':');
    fetchData({ sortField, sortOrder: sortOrder === 'asc' ? 1 : -1 });
});

// Mantiene el selector sincronizado cuando se ordena desde la tabla de escritorio.
watch(() => [props.filters.sortField, props.filters.sortOrder], ([sortField, sortOrder]) => {
    const next = `${sortField || 'created_at'}:${sortOrder || 'desc'}`;
    if (MOBILE_SORT_OPTIONS.some((option) => option.value === next) && next !== mobileSort.value) {
        mobileSort.value = next;
    }
});

// --- HELPERS DE PRESENTACIÓN ---
const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

const stockDotClass = (product) => {
    const severity = getStockSeverity(product);
    if (severity === 'danger') return 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.7)]';
    if (severity === 'warn') return 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.7)]';
    return 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]';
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

const goToDetails = (id) => {
    if (hasPermission('products.see_details')) {
        router.visit(route('products.show', id));
    }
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

const selectPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !text-sm' },
    label: { class: '!text-sm !text-gray-700 dark:!text-gray-300' },
    dropdown: { class: '!w-8 !text-gray-400' },
    panel: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-xl !shadow-2xl' },
    item: { class: '!text-sm !text-gray-700 dark:!text-gray-200' }
};

const tagPt = {
    root: { class: '!rounded-full !px-3 !py-1 !text-[10px] !uppercase !tracking-widest !font-bold' },
    icon: { class: '!text-[10px] !mr-1.5' }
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
    <AppLayout title="Mis productos">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4 md:space-y-6">
            
            <div class="md:bg-white md:dark:bg-[#232323] md:p-6 lg:p-8 md:rounded-3xl md:border md:border-gray-100 md:dark:border-[#3a3a3a]">
                
                <!-- Header con Título -->
                <div class="mb-4 md:mb-8">
                    <h1 class="text-2xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">Catálogo de productos</h1>
                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.8)] animate-pulse shrink-0"></span>
                        {{ products.total }} productos · Gestión de inventario y artículos
                    </p>
                </div>

                <!-- Componente de Navegación Existente -->
                <ProductNavigation v-if="hasPermission('products.manage_global_products')" class="mb-6" />

                <!-- Barra de Herramientas de Filtros (Estilo Panel de Control) -->
                <div class="flex flex-col md:flex-row gap-3 md:gap-4 items-center justify-between bg-gray-50 dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] mb-4 md:mb-6">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full md:flex md:w-1/2 lg:w-1/2">
                        <div class="flex items-center gap-2 w-full min-w-0 sm:col-span-2 md:flex-1">
                            <IconField iconPosition="left" class="w-full flex-1 min-w-0">
                                <InputIcon class="pi pi-search !text-sm text-gray-400 dark:text-gray-500"></InputIcon>
                                <InputText v-model="searchTerm" placeholder="Buscar por código o nombre..." :pt="inputPt" class="!pl-10" />
                            </IconField>

                            <!-- Escáner por cámara: sólo vista móvil, ahí no hay lector físico -->
                            <Button @click="isScannerVisible = true" icon="pi pi-camera" severity="primary" rounded
                                aria-label="Escanear código con la cámara" v-tooltip.top="'Escanear código con la cámara'"
                                class="md:!hidden !rounded-xl !size-10 !p-0 shrink-0" />
                        </div>
                        <Select v-model="reservedFilter" :options="reservedOptions" optionLabel="label"
                            optionValue="value" class="w-full md:w-56" :pt="selectPt"
                            v-tooltip.top="'Filtrar productos con apartados (stock reservado)'" />
                        <Select v-model="mobileSort" :options="MOBILE_SORT_OPTIONS" optionLabel="label"
                            optionValue="value" class="w-full md:hidden" :pt="selectPt"
                            v-tooltip.top="'Ordenar productos'" />
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                        <Button v-if="hasPermission('products.create')" label="Nuevo producto"
                            icon="pi pi-plus" @click="router.get(route('products.create'))"
                            severity="warning" :disabled="limitReached" 
                            v-tooltip.bottom="limitReached ? `Límite de ${productLimit} productos alcanzado` : 'Crear nuevo producto'" 
                            class="!rounded-xl !text-xs !uppercase !tracking-wider flex-grow md:flex-none" />
                        
                        <Button icon="pi pi-chart-pie" @click="showInventorySummary = true"
                            severity="primary" v-tooltip.top="'Ver resumen de inventario'" class="!rounded-xl !size-9 !p-0 shrink-0" />

                        <Button icon="pi pi-file" @click="showReportsModal = true"
                            severity="primary" v-tooltip.top="'Reportes de inventario'" class="!rounded-xl !size-9 !p-0 shrink-0" />
                        
                        <Button v-if="hasPermission('products.import_export')" icon="pi pi-chevron-down"
                            @click="toggleHeaderMenu" severity="warning" class="!rounded-xl !size-9 !p-0 shrink-0" />
                        
                        <Menu ref="headerMenu" :model="splitButtonItems" :popup="true" :pt="menuPt" />
                    </div>
                </div>

                <!-- Barra de Acciones Masivas Contextual -->
                <div v-if="selectedProducts.length > 0" class="bg-primary-50 dark:bg-primary-900/10 border border-primary-100 dark:border-primary-900/30 rounded-2xl p-3 mb-6 flex flex-col md:flex-row justify-between items-center gap-4 transition-all duration-300">
                    <span class="font-bold text-xs uppercase tracking-widest text-primary-700 dark:text-primary-300 m-0">
                        <i class="pi pi-check-square mr-1"></i> {{ selectedProducts.length }} seleccionados
                    </span>
                    <div class="flex items-center gap-2 w-full md:w-auto overflow-x-auto custom-scrollbar pb-1 md:pb-0">
                        <Button v-if="hasPermission('products.edit')" @click="showBulkEditModal = true"
                            label="Edición rápida" icon="pi pi-pencil" size="small" severity="success" outlined 
                            class="!rounded-xl !text-xs !uppercase !tracking-wider shrink-0" />

                        <Button v-if="hasPermission('products.manage_stock')" @click="openStockModal(selectedProducts)"
                            label="Ajustar stock" icon="pi pi-box" size="small" severity="info" outlined 
                            class="!rounded-xl !text-xs !uppercase !tracking-wider shrink-0" />

                        <Button v-if="hasPermission('products.delete')" @click="deleteSelectedProducts" label="Eliminar"
                            icon="pi pi-trash" size="small" severity="danger" outlined 
                            class="!rounded-xl !text-xs !uppercase !tracking-wider shrink-0" />
                    </div>
                </div>

                <!-- Tarjetas de productos (móvil) -->
                <div class="md:hidden space-y-3">
                    <div v-for="product in products.data" :key="product.id"
                        class="bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a] p-4 transition-colors active:bg-gray-50 dark:active:bg-[#1a1a1a]"
                        @click="openProduct(product)">

                        <div class="flex items-start gap-3">
                            <div @click.stop
                                class="w-14 h-14 shrink-0 flex items-center justify-center bg-gray-100 dark:bg-[#1a1a1a] rounded-2xl overflow-hidden border border-gray-200 dark:border-[#3a3a3a]">
                                <Image v-if="product.media && product.media.length > 0" :src="product.media[0].original_url"
                                    :alt="product.name" class="!h-full w-full object-cover" preview />
                                <i v-else class="pi pi-image !text-lg text-gray-400 dark:text-gray-500"></i>
                            </div>

                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 w-full">
                                        <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0">{{ product.name }}</p>
                                        <div class="flex items-center gap-1.5 mt-1 min-w-0">
                                            <span class="font-mono text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ product.sku || 'Sin código' }}</span>
                                            <span class="w-1 h-1 rounded-full bg-gray-300 dark:bg-[#3a3a3a] shrink-0"></span>
                                            <span class="flex items-center gap-1 text-[10px] uppercase tracking-widest font-bold text-gray-500 shrink-0">
                                                <span class="w-1.5 h-1.5 rounded-full animate-pulse" :class="stockDotClass(product)"></span>
                                                Stock
                                            </span>
                                        </div>
                                    </div>
                                    <Checkbox v-model="selectedProducts" :value="product" @click.stop class="shrink-0 mt-0.5" />
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                    <Tag v-if="isComposite(product)" value="Kit/Combo" severity="contrast" :pt="tagPt" />
                                    <Tag v-else-if="isBulk(product)" value="Venta a granel" severity="warn" :pt="tagPt" />
                                    <Tag v-for="branch in product.branches?.slice(0, 2)" :key="branch.id" :value="branch.name"
                                        severity="info" :pt="tagPt" />
                                    <Tag v-if="product.branches?.length > 2" :value="`+${product.branches.length - 2}`"
                                        severity="secondary" :pt="tagPt"
                                        v-tooltip.top="product.branches.slice(2).map(b => b.name).join(', ')" />
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="flex flex-col shrink-0">
                                <span class="text-[10px] uppercase tracking-widest font-bold text-gray-500">Precio</span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white">{{ formatCurrency(product.selling_price) }}</span>
                            </div>
                            <div class="flex flex-wrap items-center justify-end gap-1.5 min-w-0">
                                <Tag v-if="isComposite(product)" value="Stock dinámico" severity="info" icon="pi pi-link"
                                    :pt="tagPt" />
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

                        <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#2a2a2a] flex items-center justify-between gap-2">
                            <ProductVisibilityToggles :product="product" :has-online-store="hasOnlineStore"
                                @toggle-pos="togglePos(product)" @toggle-online="toggleOnline(product)"
                                @toggle-featured="toggleFeatured(product)" />

                            <div class="flex items-center gap-1 shrink-0">
                                <Button @click.stop="openProduct(product)" icon="pi pi-eye" text rounded size="small"
                                    class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                    v-tooltip.top="'Ver detalle'" />
                                <Button v-if="product.sku && hasPermission('pos.access')" @click.stop="openPrintModal(product)"
                                    icon="pi pi-print" text rounded size="small"
                                    class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                    v-tooltip.top="'Imprimir etiqueta'" />
                                <Button @click.stop="toggleMenu($event, product)" icon="pi pi-ellipsis-v" text rounded
                                    size="small"
                                    class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors"
                                    v-tooltip.top="'Más acciones'" aria-haspopup="true" aria-controls="overlay_menu" />
                            </div>
                        </div>
                    </div>

                    <div v-if="!products.data.length"
                        class="flex flex-col items-center justify-center text-center py-12 bg-white dark:bg-[#232323] rounded-3xl border border-gray-100 dark:border-[#3a3a3a]">
                        <i class="pi pi-box !text-3xl text-gray-400 mb-3"></i>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                        <p class="text-xs text-gray-400 mt-1">No hay productos que coincidan con la búsqueda actual.</p>
                    </div>

                    <Paginator v-if="products.data.length" :rows="products.per_page" :totalRecords="products.total"
                        :rowsPerPageOptions="[20, 50, 100, 200]"
                        :first="(products.current_page - 1) * products.per_page" @page="onPage"
                        template="FirstPageLink PrevPageLink CurrentPageReport NextPageLink LastPageLink"
                        currentPageReportTemplate="{first}-{last} de {totalRecords}"
                        class="!bg-transparent !border-0 !p-0" />
                </div>

                <!-- Tabla de Productos (escritorio) -->
                <div class="hidden md:block">
                <DataTable :value="products.data" v-model:selection="selectedProducts" lazy paginator
                    :totalRecords="products.total" :rows="products.per_page" :rowsPerPageOptions="[20, 50, 100, 200]"
                    dataKey="id" @page="onPage" @sort="onSort" removableSort tableStyle="min-width: 75rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} productos"
                    class="cursor-pointer" rowHover @row-click="onRowClick" :pt="dataTablePt">

                    <Column selectionMode="multiple" headerStyle="width: 3rem"></Column>

                    <Column header="Imagen" style="width: 5rem">
                        <template #body="{ data }">
                            <div @click.stop class="flex items-center justify-center w-10 h-10 bg-gray-100 dark:bg-[#1a1a1a] rounded-xl overflow-hidden border border-gray-200 dark:border-[#3a3a3a]">
                                <Image v-if="data.media && data.media.length > 0" :src="data.media[0].original_url"
                                    :alt="data.name" class="!h-full w-full object-cover" preview />
                                <i v-else class="pi pi-image text-lg text-gray-400 dark:text-gray-500"></i>
                            </div>
                        </template>
                    </Column>

                    <Column field="sku" header="Código" sortable>
                        <template #body="{ data }">
                            <div class="flex items-center gap-2 -ml-2">
                                <Button v-if="data.sku && hasPermission('pos.access')"
                                    @click.stop="openPrintModal(data)" icon="pi pi-print" text rounded
                                    severity="secondary" v-tooltip.bottom="'Imprimir etiqueta'" class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors" />
                                <span class="font-mono font-bold dark:text-gray-300">{{ data.sku }}</span>
                            </div>
                        </template>
                    </Column>

                    <!-- COLUMNA NOMBRE -->
                    <Column field="name" header="Nombre" sortable>
                        <template #body="{ data }">
                            <div class="flex flex-col gap-1 items-start justify-center">
                                <span class="font-medium text-gray-900 dark:text-gray-100">{{ data.name }}</span>
                                <Tag v-if="isComposite(data)" value="Kit/Combo" severity="contrast" :pt="tagPt" />
                                <Tag v-else-if="isBulk(data)" value="Venta a granel" severity="warn" :pt="tagPt" />
                            </div>
                        </template>
                    </Column>

                    <Column field="show_in_pos" header="Visibilidad" sortable>
                        <template #body="{ data }">
                            <ProductVisibilityToggles :product="data" :has-online-store="hasOnlineStore"
                                @toggle-pos="togglePos(data)" @toggle-online="toggleOnline(data)"
                                @toggle-featured="toggleFeatured(data)" />
                        </template>
                    </Column>

                    <Column header="Sucursales" style="min-width: 10rem">
                        <template #body="{ data }">
                            <div class="flex flex-wrap gap-1">
                                <Tag v-for="branch in data.branches?.slice(0, 2)" :key="branch.id" :value="branch.name"
                                    severity="info" :pt="tagPt" />
                                <Tag v-if="data.branches?.length > 2" :value="`+${data.branches.length - 2}`"
                                    severity="secondary" :pt="tagPt" class="cursor-help"
                                    v-tooltip.top="data.branches.slice(2).map(b => b.name).join(', ')" />
                            </div>
                        </template>
                    </Column>

                    <Column field="location" header="Ubicación" sortable>
                        <template #body="{ data }">
                            <span class="text-gray-600 dark:text-gray-400">
                                <template v-if="isComposite(data)">--</template>
                                <template v-else-if="hasVariants(data)">Múltiples</template>
                                <template v-else>{{ data.location || '--' }}</template>
                            </span>
                        </template>
                    </Column>

                    <!-- COLUMNA EXISTENCIAS ACTUALIZADA CON FORMATEO DINÁMICO -->
                    <Column field="current_stock" header="Existencias" sortable>
                        <template #body="{ data }">
                            <div v-if="isComposite(data)" class="flex items-center space-x-2">
                                <Tag value="Dinámico" severity="info" icon="pi pi-link" :pt="tagPt" v-tooltip.top="'Stock dependiente de sus componentes'" />
                            </div>
                            <div v-else class="flex items-center space-x-2">
                                <Tag :value="formatStock(getAvailableStock(data), isBulk(data))" :severity="getStockSeverity(data)" :pt="tagPt" />

                                <Tag v-if="getCalculatedReserved(data) > 0"
                                    :value="formatStock(getCalculatedReserved(data), isBulk(data)) + ' apartado(s)'"
                                    v-tooltip.bottom="`Stock físico Total: ${formatStock(getCalculatedStock(data), isBulk(data))}`"
                                    severity="secondary" :pt="tagPt" />

                                <!-- Tooltip visual de Variantes -->
                                <i v-if="hasVariants(data)" class="pi pi-sitemap !text-xs cursor-help"
                                    :class="hasNegativeVariants(data) ? 'text-red-500' : 'text-gray-400'"
                                    v-tooltip.top="{ value: getVariantsTooltip(data), escape: false }">
                                </i>
                            </div>
                        </template>
                    </Column>

                    <Column field="selling_price" header="Precio" sortable>
                        <template #body="{ data }">
                            <span class="font-light tracking-tight text-lg dark:text-white">
                                {{ new Intl.NumberFormat('es-MX', {
                                    style: 'currency', currency: 'MXN'
                                }).format(data.selling_price) }}
                            </span>
                        </template>
                    </Column>
                    
                    <Column field="min_stock" header="Mínimo" sortable>
                        <template #body="{ data }">
                            <span class="font-mono dark:text-gray-400">{{ data.min_stock !== null ? formatStock(data.min_stock, isBulk(data)) : '--' }}</span>
                        </template>
                    </Column>
                    
                    <Column headerStyle="width: 5rem; text-align: center">
                        <template #body="{ data }">
                            <!-- Botón con stop propagation -->
                            <Button @click.stop="toggleMenu($event, data)" icon="pi pi-ellipsis-v" text rounded
                                class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors" aria-haspopup="true" aria-controls="overlay_menu" />
                        </template>
                    </Column>
                    
                    <template #empty>
                        <div class="flex flex-col items-center justify-center text-center py-10">
                            <i class="pi pi-box !text-3xl text-gray-400 mb-3"></i>
                            <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                            <p class="text-xs text-gray-400 mt-1">No hay productos que coincidan con la búsqueda actual.</p>
                        </div>
                    </template>
                </DataTable>
                </div>

                <Menu ref="menu" id="overlay_menu" :model="menuItems" :popup="true" :pt="menuPt" />
            </div>
        </div>

        <!-- DRAWER DE DETALLES DEL PRODUCTO -->
        <Drawer v-model:visible="isDrawerVisible" position="right"
            class="w-full md:!w-[32rem]" :pt="drawerPt">
            <template #header>
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center flex-shrink-0 border border-blue-100 dark:border-blue-900/30">
                        <i class="pi pi-box text-blue-500 !text-sm"></i>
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

        <!-- NUEVO MODAL DE RESUMEN DE INVENTARIO -->
        <InventorySummaryModal v-model:visible="showInventorySummary" :stockByCategory="stockByCategory"
            :totalStock="totalStock" />

        <!-- Modales Independientes -->
        <ManageStockModal :visible="showManageStockModal" :products="productsForStockModal"
            @update:visible="showManageStockModal = false" />

        <BulkEditProductsModal v-model:visible="showBulkEditModal" :products="selectedProducts" @success="selectedProducts = []" />

        <ImportProductsModal :visible="showImportModal" @update:visible="showImportModal = false" />

        <ExportProductsModal v-model:visible="showExportModal" />

        <ReportsModal v-model:visible="showReportsModal" :categories="reportCategories" />

        <!-- Escáner por cámara del dispositivo (vista móvil) -->
        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedCode" />

        <PrintModal v-if="printDataSource" v-model:visible="isPrintModalVisible" :data-source="printDataSource"
            :available-templates="availableTemplates" />
    </AppLayout>
</template>