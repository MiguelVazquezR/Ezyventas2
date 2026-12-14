<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    addDays,
    addMonths,
    addWeeks,
    addYears,
    differenceInCalendarDays,
    endOfMonth,
    endOfWeek,
    endOfYear,
    format,
    isSameDay,
    startOfMonth,
    startOfWeek,
    startOfYear,
} from 'date-fns';
import axios from 'axios';

import ReportFilters from './Partials/ReportFilters.vue';
import TopProductsMetrics from './Partials/TopProductsMetrics.vue';
import ProductRankingTable from './Partials/ProductRankingTable.vue';

const props = defineProps({
    report: Object,
    branches: Array,
    selectedBranchId: Number,
    filters: Object,
    canViewProducts: Boolean,
});

const dates = ref([]);
const selectedRange = ref('month');
const isExporting = ref(false);

const safeReport = computed(() => ({
    kpis: props.report?.kpis || { products: 0, units: 0, sales: 0, profit: 0, margin: 0, tickets: 0 },
    rows: props.report?.rows || [],
    max: props.report?.max || { sales: 0, quantity: 0, profit: 0 },
    sort: props.report?.sort || 'sales',
}));

const rangeParams = computed(() => {
    if (!dates.value?.[0] || !dates.value?.[1]) {
        return {};
    }

    return {
        start_date: format(dates.value[0], 'yyyy-MM-dd'),
        end_date: format(dates.value[1], 'yyyy-MM-dd'),
    };
});

const periodLabel = computed(() => {
    if (!dates.value?.[0] || !dates.value?.[1]) {
        return '';
    }

    const [start, end] = dates.value;
    const shortDate = (date) => date.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });

    if (selectedRange.value === 'month') {
        const label = start.toLocaleDateString('es-MX', { month: 'long', year: 'numeric' });

        return label.charAt(0).toUpperCase() + label.slice(1);
    }

    if (selectedRange.value === 'year') {
        return String(start.getFullYear());
    }

    if (selectedRange.value === 'day') {
        return start.toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: 'numeric' });
    }

    return `${shortDate(start)} – ${shortDate(end)}`;
});

const detectRange = (start, end) => {
    if (isSameDay(start, end)) {
        return 'day';
    }

    if (
        isSameDay(start, startOfWeek(start, { weekStartsOn: 1 }))
        && isSameDay(end, endOfWeek(start, { weekStartsOn: 1 }))
    ) {
        return 'week';
    }

    if (isSameDay(start, startOfMonth(start)) && isSameDay(end, endOfMonth(start))) {
        return 'month';
    }

    if (isSameDay(start, startOfYear(start)) && isSameDay(end, endOfYear(start))) {
        return 'year';
    }

    return 'custom';
};

onMounted(() => {
    const start = new Date(props.filters.startDate.replace(/-/g, '/'));
    const end = new Date(props.filters.endDate.replace(/-/g, '/'));

    dates.value = [start, end];
    selectedRange.value = detectRange(start, end);
});

const periodFor = (preset, base = new Date()) => {
    switch (preset) {
        case 'day':
            return [base, base];
        case 'week':
            return [startOfWeek(base, { weekStartsOn: 1 }), endOfWeek(base, { weekStartsOn: 1 })];
        case 'year':
            return [startOfYear(base), endOfYear(base)];
        case 'month':
        default:
            return [startOfMonth(base), endOfMonth(base)];
    }
};

const fetchData = (range = selectedRange.value, branchId = props.selectedBranchId, sort = safeReport.value.sort) => {
    if (!dates.value?.[0] || !dates.value?.[1]) {
        return;
    }

    router.get(
        route('financial-control.top-products'),
        {
            ...rangeParams.value,
            range,
            branch_id: branchId,
            sort,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const applyPreset = (preset) => {
    selectedRange.value = preset;

    if (preset === 'custom') {
        return;
    }

    dates.value = periodFor(preset);
    fetchData(preset);
};

const shiftPeriod = (direction) => {
    if (!dates.value?.[0] || !dates.value?.[1]) {
        return;
    }

    const [start, end] = dates.value;
    let nextStart;
    let nextEnd;

    switch (selectedRange.value) {
        case 'day':
            nextStart = addDays(start, direction);
            nextEnd = addDays(end, direction);
            break;
        case 'week':
            nextStart = addWeeks(start, direction);
            nextEnd = addWeeks(end, direction);
            break;
        case 'year':
            nextStart = addYears(start, direction);
            nextEnd = addYears(end, direction);
            break;
        case 'month': {
            const shifted = addMonths(startOfMonth(start), direction);
            nextStart = startOfMonth(shifted);
            nextEnd = endOfMonth(shifted);
            break;
        }
        default: {
            const totalDays = Math.max(1, differenceInCalendarDays(end, start) + 1);
            nextStart = addDays(start, totalDays * direction);
            nextEnd = addDays(end, totalDays * direction);
            break;
        }
    }

    dates.value = [nextStart, nextEnd];
    fetchData();
};

const applyCustomRange = (range) => {
    if (!Array.isArray(range) || !range[0] || !range[1]) {
        return;
    }

    selectedRange.value = 'custom';
    dates.value = [range[0], range[1]];
    fetchData('custom');
};

const applyBranch = (branchId) => {
    fetchData(selectedRange.value, branchId);
};

const applySort = (sort) => {
    fetchData(selectedRange.value, props.selectedBranchId, sort);
};

const openProduct = (productId) => {
    router.get(route('products.show', productId));
};

const exportReport = async () => {
    if (!dates.value?.[0] || !dates.value?.[1]) {
        return;
    }

    isExporting.value = true;

    try {
        const response = await axios.get(
            route('financial-control.top-products.export', {
                ...rangeParams.value,
                branch_id: props.selectedBranchId,
                sort: safeReport.value.sort,
            }),
            { responseType: 'blob' },
        );
        const url = window.URL.createObjectURL(new Blob([response.data]));
        const link = document.createElement('a');
        link.href = url;

        let fileName = 'ProductosMasVendidos.xlsx';
        const contentDisposition = response.headers['content-disposition'];
        if (contentDisposition) {
            const fileNameMatch = contentDisposition.match(/filename="(.+)"/);
            if (fileNameMatch && fileNameMatch.length === 2) {
                fileName = fileNameMatch[1];
            }
        }

        link.setAttribute('download', fileName);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
    } catch (error) {
        console.error('Error al exportar el reporte:', error);
    } finally {
        isExporting.value = false;
    }
};
</script>

<template>
    <Head title="Productos más vendidos" />

    <AppLayout>
        <div class="p-4 md:p-6 lg:p-8 max-w-6xl mx-auto space-y-5">
            <Link
                :href="route('financial-control.index')"
                class="inline-flex items-center gap-2 text-2xs uppercase tracking-widest font-bold text-gray-500 hover:text-gray-900 dark:hover:text-white transition-colors"
            >
                <i class="pi pi-arrow-left !text-2xs"></i>
                Reportes financieros
            </Link>

            <header class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-3xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">
                        Productos más vendidos
                    </h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1">
                        Rotación, ingresos y margen real de cada producto en el periodo.
                    </p>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400 m-0 mt-2 flex items-center gap-2">
                        <i class="pi pi-calendar !text-3xs"></i>
                        {{ periodLabel }}
                    </p>
                </div>

                <Button
                    label="Exportar"
                    icon="pi pi-download"
                    severity="secondary"
                    :loading="isExporting"
                    class="!rounded-full !text-sm !font-semibold shrink-0"
                    @click="exportReport"
                />
            </header>

            <ReportFilters
                :selected-range="selectedRange"
                :dates="dates"
                :period-label="periodLabel"
                :branches="branches || []"
                :selected-branch-id="selectedBranchId"
                :is-exporting="isExporting"
                :show-export="false"
                @preset-change="applyPreset"
                @shift="shiftPeriod"
                @custom-range-change="applyCustomRange"
                @branch-change="applyBranch"
                @export="exportReport"
            />

            <TopProductsMetrics :kpis="safeReport.kpis" />

            <ProductRankingTable
                :rows="safeReport.rows"
                :sort="safeReport.sort"
                :max="safeReport.max"
                :can-view-products="canViewProducts"
                @sort-change="applySort"
                @open-product="openProduct"
            />
        </div>
    </AppLayout>
</template>

