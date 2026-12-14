<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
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
import ReportTabs from './Partials/ReportTabs.vue';
import MetricCard from './Partials/MetricCard.vue';
import SecondaryMetrics from './Partials/SecondaryMetrics.vue';
import TopProductsCard from './Partials/TopProductsCard.vue';
import SalesByCategoryCard from './Partials/SalesByCategoryCard.vue';
import TopCustomersCard from './Partials/TopCustomersCard.vue';
import RecentCustomersCard from './Partials/RecentCustomersCard.vue';
import SalesHeatmapCard from './Partials/SalesHeatmapCard.vue';
import PaymentMethodsCard from './Partials/PaymentMethodsCard.vue';
import ExpensesByCategoryCard from './Partials/ExpensesByCategoryCard.vue';
import SalesByChannelCard from './Partials/SalesByChannelCard.vue';
import BankAccountsPanel from './Partials/BankAccountsPanel.vue';
import ReportModals from './Partials/ReportModals.vue';

const props = defineProps({
    kpis: Object,
    paymentMethods: Array,
    salesByChannel: Array,
    expensesByCategory: Array,
    expensesByMethod: Object,
    detailedExpenses: Array,
    detailedTransactions: Array,
    detailedPayments: Array,
    bankAccounts: Array,
    allBankAccounts: Array,
    filters: Object,
    comparison: Object,
    insights: Object,
    branches: Array,
    selectedBranchId: Number,
    recentCustomers: { type: Array, default: () => [] },
    canViewCustomerDetails: { type: Boolean, default: false },
});

const dates = ref([]);
const selectedRange = ref('month');
const isExporting = ref(false);

const isSalesModalVisible = ref(false);
const isPaymentsModalVisible = ref(false);
const isExpensesModalVisible = ref(false);
const isHelpModalVisible = ref(false);

const safeInsights = computed(() => ({
    trend: props.insights?.trend || { labels: [], sales: [], transactions: [], profit: [] },
    topProducts: props.insights?.topProducts || [],
    categories: props.insights?.categories || [],
    customers: props.insights?.customers || [],
    salesWithoutCustomer: props.insights?.salesWithoutCustomer || 0,
    heatmap: props.insights?.heatmap || { days: [], hours: [], values: [], counts: [], max: 0, total: 0 },
    grossProfit: props.insights?.grossProfit || {
        current: 0,
        previous: 0,
        percentage_change: 0,
        margin: 0,
    },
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

const inventoryTabUrl = computed(() => {
    return route('financial-control.inventory', rangeParams.value);
});

const topProductsReportUrl = computed(() => {
    return route('financial-control.top-products', {
        ...rangeParams.value,
        branch_id: props.selectedBranchId,
    });
});

const categoriesReportUrl = computed(() => {
    return route('financial-control.inventory', {
        ...rangeParams.value,
        report_type: 'top_sellers',
    });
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

const profitDescription = computed(() => {
    return `Margen de ${safeInsights.value.grossProfit.margin} % sobre los productos vendidos`;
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

const fetchData = (range = selectedRange.value, branchId = props.selectedBranchId) => {
    if (!dates.value?.[0] || !dates.value?.[1]) {
        return;
    }

    router.get(
        route('financial-control.index'),
        {
            ...rangeParams.value,
            range,
            branch_id: branchId,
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

const handleExport = async () => {
    if (!dates.value?.[0] || !dates.value?.[1]) {
        return;
    }

    isExporting.value = true;

    try {
        const response = await axios.get(
            route('financial-control.export', {
                ...rangeParams.value,
                branch_id: props.selectedBranchId,
            }),
            { responseType: 'blob' },
        );
        const url = window.URL.createObjectURL(new Blob([response.data]));
        const link = document.createElement('a');
        link.href = url;

        let fileName = 'ReporteFinanciero.xlsx';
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
    <Head title="Reportes financieros" />

    <AppLayout>
        <div class="p-4 md:p-6 lg:p-8 space-y-5 max-w-[1600px] mx-auto">
            <header class="flex flex-col gap-4">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h1 class="text-3xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">
                                Reportes financieros
                            </h1>

                            <Button
                                icon="pi pi-question-circle"
                                text
                                rounded
                                aria-label="Ayuda sobre las métricas"
                                v-tooltip.top="'¿Qué significan estas métricas?'"
                                class="!w-9 !h-9"
                                @click="isHelpModalVisible = true"
                            />
                        </div>

                        <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1">
                            Ventas, ganancias y gastos de tu negocio en un solo lugar.
                        </p>

                        <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                            <span class="w-1.5 h-1.5 rounded-full bg-green-500 shadow-[0_0_8px_rgba(34,197,94,0.8)] animate-pulse"></span>
                            Comparado con {{ comparison.label }}
                        </p>
                    </div>
                </div>

                <ReportTabs
                    active-tab="sales"
                    :sales-url="route('financial-control.index')"
                    :inventory-url="inventoryTabUrl"
                />

                <ReportFilters
                    :selected-range="selectedRange"
                    :dates="dates"
                    :period-label="periodLabel"
                    :branches="branches || []"
                    :selected-branch-id="selectedBranchId"
                    :is-exporting="isExporting"
                    @preset-change="applyPreset"
                    @shift="shiftPeriod"
                    @custom-range-change="applyCustomRange"
                    @branch-change="applyBranch"
                    @export="handleExport"
                />
            </header>
            <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <MetricCard
                    title="Ventas"
                    description="Monto total facturado en el periodo"
                    :value="kpis.sales.current"
                    :delta="kpis.sales.percentage_change"
                    :comparison-value="kpis.sales.previous"
                    :comparison-label="comparison.label"
                    :labels="safeInsights.trend.labels"
                    :series="safeInsights.trend.sales"
                    color="#FE6A12"
                    empty-message="Aún no hay ventas en este periodo"
                    empty-description="Registra una venta en el punto de venta para ver la tendencia."
                >
                    <template #action>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange bg-transparent border-0 p-0 cursor-pointer"
                            @click="isSalesModalVisible = true"
                        >
                            Ver detalle
                            <i class="pi pi-arrow-right !text-2xs"></i>
                        </button>
                    </template>
                </MetricCard>

                <MetricCard
                    title="Número de ventas"
                    description="Tickets registrados en el periodo"
                    :value="kpis.salesCount.current"
                    format="number"
                    :delta="kpis.salesCount.percentage_change"
                    :comparison-value="kpis.salesCount.previous"
                    :comparison-label="comparison.label"
                    :labels="safeInsights.trend.labels"
                    :series="safeInsights.trend.transactions"
                    color="#3B82F6"
                    empty-message="Aún no hay tickets en este periodo"
                    empty-description="Cada venta cobrada en el punto de venta suma un ticket."
                >
                    <template #action>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange bg-transparent border-0 p-0 cursor-pointer"
                            @click="isSalesModalVisible = true"
                        >
                            Ver detalle
                            <i class="pi pi-arrow-right !text-2xs"></i>
                        </button>
                    </template>
                </MetricCard>

                <MetricCard
                    title="Ganancia"
                    :description="profitDescription"
                    :value="safeInsights.grossProfit.current"
                    :delta="safeInsights.grossProfit.percentage_change"
                    :comparison-value="safeInsights.grossProfit.previous"
                    :comparison-label="comparison.label"
                    :labels="safeInsights.trend.labels"
                    :series="safeInsights.trend.profit"
                    color="#1FAE07"
                    empty-message="Aún no hay margen calculado"
                    empty-description="Agrega el costo a tus productos para conocer tu ganancia real."
                >
                    <template #action>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange bg-transparent border-0 p-0 cursor-pointer"
                            @click="isSalesModalVisible = true"
                        >
                            Ver detalle
                            <i class="pi pi-arrow-right !text-2xs"></i>
                        </button>
                    </template>
                </MetricCard>
            </section>

            <SecondaryMetrics
                :kpis="kpis"
                :comparison-label="comparison.label"
                @open-payments="isPaymentsModalVisible = true"
                @open-expenses="isExpensesModalVisible = true"
            />
            <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <TopProductsCard
                    :products="safeInsights.topProducts"
                    :report-url="topProductsReportUrl"
                />

                <SalesByCategoryCard
                    :categories="safeInsights.categories"
                    :report-url="categoriesReportUrl"
                />

                <TopCustomersCard
                    :customers="safeInsights.customers"
                    :sales-without-customer="safeInsights.salesWithoutCustomer"
                    :can-view-details="canViewCustomerDetails"
                />

                <RecentCustomersCard :customers="recentCustomers" />
            </section>

            <section class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                <SalesHeatmapCard
                    :heatmap="safeInsights.heatmap"
                    @view-detail="isSalesModalVisible = true"
                />

                <PaymentMethodsCard
                    :payment-methods="paymentMethods"
                    @view-detail="isPaymentsModalVisible = true"
                />
            </section>

            <section class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <ExpensesByCategoryCard
                    :expenses-by-category="expensesByCategory"
                    @view-detail="isExpensesModalVisible = true"
                />

                <SalesByChannelCard :sales-by-channel="salesByChannel" />

                <BankAccountsPanel
                    :bank-accounts="bankAccounts"
                    :all-bank-accounts="allBankAccounts"
                />
            </section>
        </div>

        <ReportModals
            v-model:isSalesVisible="isSalesModalVisible"
            v-model:isPaymentsVisible="isPaymentsModalVisible"
            v-model:isExpensesVisible="isExpensesModalVisible"
            v-model:isHelpVisible="isHelpModalVisible"
            :detailed-transactions="detailedTransactions"
            :detailed-payments="detailedPayments"
            :detailed-expenses="detailedExpenses"
            :payment-methods="paymentMethods"
            :expenses-by-method="expensesByMethod"
        />
    </AppLayout>
</template>
