<script setup>
import { ref, computed, nextTick } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ReportTabs from './Partials/ReportTabs.vue';

const props = defineProps({
    categories: Array,
    report: Object,
    filters: Object,
    overview: { type: Object, default: null },
});

// Report type definitions
const reportTypes = [
    {
        value: 'dead_stock',
        label: 'Mercancía sin movimiento',
        icon: 'pi pi-ban',
        description: 'Productos con stock que no han tenido salidas en el período seleccionado.',
        needsDateRange: true,
        needsOrderBy: false,
        needsGroupBy: false,
        needsMinStock: true,
    },
    {
        value: 'top_sellers',
        label: 'Productos más vendidos',
        icon: 'pi pi-chart-bar',
        description: 'Ranking de productos por cantidad vendida, frecuencia de venta o ingreso generado.',
        needsDateRange: true,
        needsOrderBy: true,
        needsGroupBy: false,
        needsMinStock: false,
    },
    {
        value: 'inventory_turnover',
        label: 'Rotación de inventario',
        icon: 'pi pi-sync',
        description: 'Cuántas veces se "voltea" el stock en el período (ventas / inventario promedio).',
        needsDateRange: true,
        needsOrderBy: false,
        needsGroupBy: false,
        needsMinStock: false,
    },
    {
        value: 'stockouts',
        label: 'Quiebres de stock',
        icon: 'pi pi-exclamation-triangle',
        description: 'Productos que llegaron a cero durante el período. Ventas potencialmente perdidas.',
        needsDateRange: true,
        needsOrderBy: false,
        needsGroupBy: false,
        needsMinStock: false,
    },
    {
        value: 'inventory_valuation',
        label: 'Valorización de inventario',
        icon: 'pi pi-dollar',
        description: 'Valor actual del inventario (stock × costo) por producto o categoría.',
        needsDateRange: false,
        needsOrderBy: false,
        needsGroupBy: true,
        needsMinStock: false,
    },
    {
        value: 'high_value_stagnant',
        label: 'Mayor valor inmovilizado',
        icon: 'pi pi-lock',
        description: 'Productos sin movimiento con alto valor en stock. Prioriza qué liquidar primero.',
        needsDateRange: true,
        needsOrderBy: false,
        needsGroupBy: false,
        needsMinStock: false,
    },
    {
        value: 'margin_by_product',
        label: 'Margen por producto',
        icon: 'pi pi-percentage',
        description: 'Cruza ventas con costo para ver qué productos generan mayor utilidad real.',
        needsDateRange: true,
        needsOrderBy: false,
        needsGroupBy: false,
        needsMinStock: false,
    },
];

const selectedReportType = ref(props.filters?.report_type || '');
const startDate = ref(props.filters?.start_date || '');
const endDate = ref(props.filters?.end_date || '');
const categoryId = ref(props.filters?.category_id || null);
const orderBy = ref(props.filters?.order_by || 'quantity');
const groupBy = ref(props.filters?.group_by || 'product');
const minStock = ref(props.filters?.min_stock || 1);
const limit = ref(props.filters?.limit || 50);
const isLoading = ref(false);
// Deep links (?report_type=...) already bring a report from the controller.
const showReportInline = ref(Boolean(props.report));
const generatedReport = ref(props.report || null);
const reportSection = ref(null);

const selectedReport = computed(() => {
    return reportTypes.find(r => r.value === selectedReportType.value) || null;
});

const orderByOptions = [
    { label: 'Por cantidad vendida', value: 'quantity' },
    { label: 'Por frecuencia (transacciones)', value: 'transactions' },
    { label: 'Por ingreso generado', value: 'revenue' },
];

const groupByOptions = [
    { label: 'Por producto', value: 'product' },
    { label: 'Por categoría', value: 'category' },
];

function formatDateForServer(date) {
    if (!date) return undefined;
    const d = new Date(date);
    if (isNaN(d.getTime())) return undefined;
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function generateReport() {
    if (!selectedReportType.value) return;

    isLoading.value = true;

    router.get(route('financial-control.inventory'), {
        report_type: selectedReportType.value,
        start_date: formatDateForServer(startDate.value),
        end_date: formatDateForServer(endDate.value),
        category_id: categoryId.value || undefined,
        order_by: selectedReport.value?.needsOrderBy ? orderBy.value : undefined,
        group_by: selectedReport.value?.needsGroupBy ? groupBy.value : undefined,
        min_stock: selectedReport.value?.needsMinStock ? minStock.value : undefined,
        limit: limit.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        only: ['report', 'filters'],
        onSuccess: (page) => {
            generatedReport.value = page.props.report;
            showReportInline.value = true;
            isLoading.value = false;
        },
        onError: () => {
            isLoading.value = false;
        },
    });
}

/**
 * The overview cards mirror the inventory reports, so "Ver detalle" opens the
 * matching report right below the selector using the same period.
 */
function openOverviewReport(reportType) {
    isLoading.value = true;
    selectedReportType.value = reportType;

    router.get(route('financial-control.inventory'), {
        report_type: reportType,
        start_date: formatDateForServer(startDate.value),
        end_date: formatDateForServer(endDate.value),
        min_stock: reportType === 'dead_stock' ? minStock.value : undefined,
        limit: limit.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        only: ['report', 'filters'],
        onSuccess: (page) => {
            generatedReport.value = page.props.report;
            showReportInline.value = Boolean(page.props.report);
            isLoading.value = false;

            nextTick(() => {
                reportSection.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        },
        onError: () => {
            isLoading.value = false;
        },
    });
}

function formatShortDate(value) {
    if (!value) {
        return '';
    }

    const [year, month, day] = String(value).split('-');

    return `${day}/${month}/${year}`;
}

const overviewPeriodLabel = computed(() => {
    const start = formatShortDate(formatDateForServer(startDate.value));
    const end = formatShortDate(formatDateForServer(endDate.value));

    if (!start || !end) {
        return 'los últimos 30 días';
    }

    return `del ${start} al ${end}`;
});

// Inventory reports are a tab of the financial reports module, so both tabs
// share the selected period when the user navigates between them.
const inventoryTabUrl = computed(() => route('financial-control.inventory'));

const salesTabUrl = computed(() => {
    const start = formatDateForServer(startDate.value);
    const end = formatDateForServer(endDate.value);

    return route('financial-control.index', start && end ? { start_date: start, end_date: end } : {});
});

function openPrintableReport() {
    if (!selectedReportType.value) return;

    const params = new URLSearchParams({
        report_type: selectedReportType.value,
        ...(startDate.value && { start_date: formatDateForServer(startDate.value) }),
        ...(endDate.value && { end_date: formatDateForServer(endDate.value) }),
        ...(categoryId.value && { category_id: categoryId.value }),
        ...(selectedReport.value?.needsOrderBy && { order_by: orderBy.value }),
        ...(selectedReport.value?.needsGroupBy && { group_by: groupBy.value }),
        ...(selectedReport.value?.needsMinStock && { min_stock: minStock.value }),
        limit: limit.value,
    });

    window.open(route('financial-control.inventory.print') + '?' + params.toString(), '_blank');
}

const formatCurrency = (value) => {
    if (value === undefined || value === null) return '—';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
};

const formatNumber = (value) => {
    if (value === undefined || value === null) return '—';
    return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 2 }).format(value);
};

// Maps a Spanish header to the row object key
const headerToKeyMap = {
    'Producto': 'name',
    'SKU': 'sku',
    'Categoría': 'category',
    'Marca': 'brand',
    'Stock actual': 'current_stock',
    'Stock': 'current_stock',
    'Costo unit.': 'cost_price',
    'Costo total': 'total_cost',
    'Precio venta': 'selling_price',
    'Valor total': 'total_value',
    'Valor inmovilizado': 'total_value',
    'Valor de costo': 'total_value',
    'Última venta': 'last_sale_date',
    'Días sin venta': 'days_without_sale',
    'Cantidad vendida': 'total_quantity',
    'Vendido': 'total_quantity',
    'Ventas período': 'total_sold',
    'Transacciones': 'transaction_count',
    'Ingreso total': 'total_revenue',
    'Ingreso': 'total_revenue',
    'Ingreso potencial': 'potential_revenue',
    'Margen bruto': 'margin',
    'Margen': 'margin',
    'Margen %': 'margin_pct',
    'Rotación (veces)': 'turnover',
    'Veces en cero': 'stockout_count',
    'Primer quiebre': 'first_stockout',
    'Último quiebre': 'last_stockout',
    'Productos': 'product_count',
    'Unidades totales': 'total_stock',
};

const moneyHeaders = [
    'Costo unit.', 'Costo total', 'Precio venta', 'Valor total', 'Valor inmovilizado',
    'Valor de costo', 'Ingreso total', 'Ingreso', 'Ingreso potencial',
    'Margen bruto', 'Margen',
];

const pctHeaders = ['Margen %'];

function getRowValue(row, header) {
    const key = headerToKeyMap[header] || header.toLowerCase().replace(/ /g, '_');
    return row[key];
}

function formatRowValue(row, header) {
    const value = getRowValue(row, header);
    if (value === undefined || value === null) return '—';
    if (moneyHeaders.includes(header)) return formatCurrency(value);
    if (pctHeaders.includes(header)) return value + '%';
    if (typeof value === 'number') return formatNumber(value);
    return value;
}
</script>

<template>
    <Head title="Reportes financieros" />

    <AppLayout>
        <div class="p-4 md:p-6 lg:p-8 max-w-[1600px] mx-auto space-y-6">

            <!-- Header -->
            <header class="flex flex-col gap-4">
                <div class="min-w-0">
                    <h1 class="text-3xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">
                        Reportes financieros
                    </h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1">
                        Valuación, rotación y movimiento de tu inventario en el periodo.
                    </p>
                </div>

                <ReportTabs
                    active-tab="inventory"
                    :sales-url="salesTabUrl"
                    :inventory-url="inventoryTabUrl"
                />
            </header>

            <!-- Overview: inventory snapshot moved from the dashboard -->
            <div v-if="overview" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <section
                    class="bg-white dark:bg-[#232323] p-6 lg:p-8 rounded-3xl border border-gray-100 dark:border-[#3a3a3a] flex flex-col">
                    <header class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-gray-900 dark:text-white m-0">Inventario disponible</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1">Valor del stock actual de tu sucursal</p>
                        </div>
                        <button v-if="overview.valuation" type="button"
                            class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange bg-transparent border-0 p-0 cursor-pointer shrink-0"
                            @click="openOverviewReport('inventory_valuation')">
                            Ver detalle
                            <i class="pi pi-arrow-right !text-2xs"></i>
                        </button>
                    </header>

                    <template v-if="overview.valuation">
                        <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 mt-5 tabular-nums">
                            {{ formatCurrency(overview.valuation.total_cost) }}
                        </p>
                        <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-1">valor a costo</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-2">
                            Valor a precio de venta:
                            <span class="font-medium text-gray-700 dark:text-gray-300">
                                {{ formatCurrency(overview.valuation.total_sale_value) }}
                            </span>
                        </p>

                        <div class="grid grid-cols-3 gap-2 mt-5">
                            <div class="rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] p-3 text-center">
                                <p class="text-lg font-light text-gray-900 dark:text-white m-0 tabular-nums">
                                    {{ formatNumber(overview.valuation.in_stock_count) }}
                                </p>
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-0.5">En stock</p>
                            </div>
                            <div class="rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] p-3 text-center">
                                <p class="text-lg font-light text-gray-900 dark:text-white m-0 tabular-nums">
                                    {{ formatNumber(overview.valuation.low_stock_count) }}
                                </p>
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-0.5">Stock bajo</p>
                            </div>
                            <div class="rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] p-3 text-center">
                                <p class="text-lg font-light text-gray-900 dark:text-white m-0 tabular-nums">
                                    {{ formatNumber(overview.valuation.out_of_stock_count) }}
                                </p>
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-0.5">Agotados</p>
                            </div>
                        </div>
                    </template>

                    <p v-else
                        class="m-0 mt-5 rounded-2xl border border-dashed border-gray-200 dark:border-[#3a3a3a] p-4 text-center text-sm text-gray-500 dark:text-gray-400">
                        Aún no hay inventario registrado en tu sucursal.
                    </p>
                </section>

                <section
                    class="bg-white dark:bg-[#232323] p-6 lg:p-8 rounded-3xl border border-gray-100 dark:border-[#3a3a3a] flex flex-col">
                    <header class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-gray-900 dark:text-white m-0">Mercancía sin movimiento</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1">
                                Capital inmovilizado {{ overviewPeriodLabel }}
                            </p>
                        </div>
                        <button v-if="overview.slow_moving?.rows?.length" type="button"
                            class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange bg-transparent border-0 p-0 cursor-pointer shrink-0"
                            @click="openOverviewReport('dead_stock')">
                            Ver detalle
                            <i class="pi pi-arrow-right !text-2xs"></i>
                        </button>
                    </header>

                    <div class="flex items-end justify-between gap-4 mt-5">
                        <div>
                            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums">
                                {{ formatCurrency(overview.slow_moving.total_capital_tied) }}
                            </p>
                            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-1">capital inmovilizado</p>
                        </div>
                        <p class="text-sm text-gray-500 dark:text-gray-400 m-0 text-right">
                            {{ formatNumber(overview.slow_moving.total_products) }} productos ·
                            {{ formatNumber(overview.slow_moving.total_stock) }} unidades
                        </p>
                    </div>

                    <ul v-if="overview.slow_moving.rows.length"
                        class="m-0 mt-5 p-0 list-none divide-y divide-gray-100 dark:divide-[#3a3a3a]">
                        <li v-for="item in overview.slow_moving.rows" :key="item.id"
                            class="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0">
                            <div class="w-10 h-10 rounded-2xl bg-product-image dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-center shrink-0 overflow-hidden">
                                <img v-if="item.image" :src="item.image" :alt="item.name" loading="lazy"
                                    class="h-full w-full object-contain p-1" />
                                <i v-else class="pi pi-box !text-xs text-gray-400"></i>
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ item.name }}</p>
                                <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-0.5 truncate">
                                    <span v-if="item.sku">{{ item.sku }} · </span>{{ formatNumber(item.current_stock) }} en stock
                                </p>
                            </div>

                            <p class="text-sm font-semibold text-gray-900 dark:text-white m-0 tabular-nums">
                                {{ formatCurrency(item.capital_tied) }}
                            </p>
                        </li>
                    </ul>

                    <p v-else
                        class="m-0 mt-5 rounded-2xl border border-dashed border-gray-200 dark:border-[#3a3a3a] p-4 text-center text-sm text-gray-500 dark:text-gray-400">
                        Todo tu inventario registró ventas {{ overviewPeriodLabel }}.
                    </p>
                </section>

            </div>

            <!-- Report Selector -->
            <div class="bg-white dark:bg-[#232323] p-6 lg:p-8 rounded-3xl border border-gray-100 dark:border-[#3a3a3a]">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-4 m-0 flex items-center gap-2">
                    <i class="pi pi-sliders-h text-gray-400"></i> Configuración del reporte
                </h2>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
                    <div v-for="rt in reportTypes" :key="rt.value"
                        class="cursor-pointer rounded-2xl border-2 p-4 transition-all hover:border-primary-400"
                        :class="selectedReportType === rt.value
                            ? 'border-primary-500 bg-primary-50 dark:bg-primary-900/10 dark:border-primary-400'
                            : 'border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]'"
                        @click="selectedReportType = rt.value">
                        <div class="flex items-start gap-3">
                            <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0"
                                :class="selectedReportType === rt.value
                                    ? 'bg-primary-500 text-white'
                                    : 'bg-gray-200 dark:bg-gray-700 text-gray-500 dark:text-gray-400'">
                                <i :class="rt.icon" class="!text-sm"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900 dark:text-white m-0">{{ rt.label }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">{{ rt.description }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div v-if="selectedReport" class="border-t border-gray-100 dark:border-[#3a3a3a] pt-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Date Range -->
                        <template v-if="selectedReport.needsDateRange">
                            <div class="flex flex-col gap-1.5">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Fecha inicio</label>
                                <DatePicker v-model="startDate" dateFormat="dd/mm/yy" showIcon class="w-full"
                                    :pt="{ input: { class: 'w-full' } }" />
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Fecha fin</label>
                                <DatePicker v-model="endDate" dateFormat="dd/mm/yy" showIcon class="w-full"
                                    :pt="{ input: { class: 'w-full' } }" />
                            </div>
                        </template>

                        <!-- Category -->
                        <div class="flex flex-col gap-1.5">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Categoría</label>
                            <Select v-model="categoryId" :options="categories" optionLabel="name" optionValue="id"
                                placeholder="Todas las categorías" showClear
                                class="w-full"
                                />
                        </div>

                        <!-- Order By (top sellers) -->
                        <div v-if="selectedReport.needsOrderBy" class="flex flex-col gap-1.5">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ordenar por</label>
                            <Select v-model="orderBy" :options="orderByOptions" optionLabel="label" optionValue="value"
                                class="w-full"
                                />
                        </div>

                        <!-- Group By (valuation) -->
                        <div v-if="selectedReport.needsGroupBy" class="flex flex-col gap-1.5">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Agrupar por</label>
                            <Select v-model="groupBy" :options="groupByOptions" optionLabel="label" optionValue="value"
                                class="w-full"
                                />
                        </div>

                        <!-- Min Stock (dead stock) -->
                        <div v-if="selectedReport.needsMinStock" class="flex flex-col gap-1.5">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Stock mínimo</label>
                            <InputNumber v-model="minStock" :min="0" class="w-full"
                                :pt="{ input: { root: { class: 'w-full' } } }" />
                        </div>
                    </div>

                    <!-- Action buttons -->
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <Button :label="'Generar reporte'" icon="pi pi-play" @click="generateReport" :loading="isLoading"
                            />
                        <Button label="Abrir para imprimir" icon="pi pi-print" @click="openPrintableReport"
                            severity="secondary" outlined
                            :disabled="!selectedReportType" />
                    </div>
                </div>

                <!-- Empty state -->
                <div v-if="!selectedReport" class="text-center py-8 text-gray-400">
                    <i class="pi pi-arrow-up text-3xl mb-2 block"></i>
                    <p class="text-sm m-0">Selecciona un tipo de reporte para comenzar</p>
                </div>
            </div>

            <!-- Report Result (inline) -->
            <div v-if="showReportInline && generatedReport" ref="reportSection" class="bg-white dark:bg-[#232323] p-6 lg:p-8 rounded-3xl border border-gray-100 dark:border-[#3a3a3a] print:shadow-none print:border-none scroll-mt-6">

                <!-- Report header -->
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6 pb-4 border-b border-gray-100 dark:border-[#3a3a3a]">
                    <div>
                        <h2 class="text-xl font-light tracking-tight text-gray-900 dark:text-white m-0">{{ generatedReport.title }}</h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 m-0">{{ generatedReport.subtitle }}</p>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        <Button label="Imprimir / PDF" icon="pi pi-print" @click="openPrintableReport"
                            severity="secondary" outlined size="small" />
                    </div>
                </div>

                <!-- Summary cards -->
                <div v-if="generatedReport.summary" class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
                    <div v-for="(value, key) in generatedReport.summary" :key="key"
                        class="bg-gray-50 dark:bg-[#1a1a1a] rounded-2xl p-4 border border-gray-100 dark:border-[#3a3a3a]">
                        <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">{{
                            key === 'total_products' ? 'Productos' :
                            key === 'total_value' ? 'Valor total' :
                            key === 'total_stock' ? 'Unidades' :
                            key === 'total_quantity' ? 'Cantidad' :
                            key === 'total_revenue' ? 'Ingreso total' :
                            key === 'total_cost' ? 'Costo total' :
                            key === 'total_margin' ? 'Margen' :
                            key === 'avg_margin_pct' ? 'Margen prom.' :
                            key === 'potential_revenue' ? 'Ingreso potencial' :
                            key === 'total_potential' ? 'Ingreso potencial' :
                            key === 'avg_turnover' ? 'Rotación prom.' :
                            key === 'high_rotation' ? 'Alta rotación' :
                            key === 'low_rotation' ? 'Baja rotación' :
                            key === 'total_stockouts' ? 'Quiebres' :
                            key === 'affected_products' ? 'Afectados' :
                            key === 'avg_days_without_sale' ? 'Días sin venta prom.' :
                            key.replace(/_/g, ' ')
                        }}</p>
                        <p class="text-lg font-light tracking-tight text-gray-900 dark:text-white m-0 mt-1">
                            {{ typeof value === 'number' && (key.includes('value') || key.includes('revenue') || key.includes('cost') || key.includes('margin') || key.includes('potential')) ? formatCurrency(value) : formatNumber(value) }}
                            <span v-if="key === 'avg_margin_pct'" class="text-sm">%</span>
                        </p>
                    </div>
                </div>

                <!-- Data table -->
                <div v-if="generatedReport.rows && generatedReport.rows.length > 0" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-[#3a3a3a]">
                                <th v-for="header in generatedReport.headers" :key="header"
                                    class="text-left py-3 px-3 text-2xs uppercase tracking-widest font-bold text-gray-500 whitespace-nowrap">
                                    {{ header }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in generatedReport.rows" :key="idx"
                                class="border-b border-gray-50 dark:border-gray-800/50 hover:bg-gray-50 dark:hover:bg-[#1a1a1a] transition-colors">
                                <td v-for="(header, hIdx) in generatedReport.headers" :key="hIdx"
                                    class="py-2.5 px-3 whitespace-nowrap"
                                    :class="{
                                        'font-medium text-gray-900 dark:text-white': hIdx === 0,
                                        'text-gray-600 dark:text-gray-400': hIdx !== 0,
                                        'text-red-500 dark:text-red-400 font-medium':
                                            (header === 'Margen bruto' || header === 'Margen %') && getRowValue(row, header) < 0,
                                        'text-green-600 dark:text-green-400 font-medium':
                                            (header === 'Margen bruto' || header === 'Margen %') && getRowValue(row, header) > 0,
                                    }">
                                    <div v-if="hIdx === 0" class="flex items-center gap-2.5">
                                        <div class="w-9 h-9 rounded-xl bg-product-image dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-center shrink-0 overflow-hidden print:hidden">
                                            <img v-if="row.image" :src="row.image" :alt="row.name" loading="lazy"
                                                class="h-full w-full object-contain p-1" />
                                            <i v-else class="pi pi-box !text-2xs text-gray-400"></i>
                                        </div>
                                        <span>{{ formatRowValue(row, header) }}</span>
                                    </div>
                                    <template v-else>{{ formatRowValue(row, header) }}</template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Empty rows -->
                <div v-else class="text-center py-12 text-gray-400">
                    <i class="pi pi-inbox text-3xl mb-2 block opacity-50"></i>
                    <p class="text-sm m-0">No se encontraron registros para este reporte en el período seleccionado.</p>
                </div>
            </div>

        </div>
    </AppLayout>
</template>

<style scoped>
/* Print-friendly: hide non-essential elements when printing */
@media print {
    :deep(.layout-topbar),
    :deep(.layout-sidebar),
    :deep(.p-button) {
        display: none !important;
    }
    .print\:shadow-none { box-shadow: none !important; }
    .print\:border-none { border: none !important; }
}
</style>
