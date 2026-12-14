<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    value: { type: Number, default: 0 },
    format: { type: String, default: 'currency' },
    delta: { type: Number, default: null },
    comparisonValue: { type: Number, default: 0 },
    comparisonLabel: { type: String, default: 'el periodo anterior' },
    labels: { type: Array, default: () => [] },
    series: { type: Array, default: () => [] },
    color: { type: String, default: '#FE6A12' },
    emptyMessage: { type: String, default: 'Sin datos en este periodo' },
    emptyDescription: { type: String, default: '' },
});

const hasData = computed(() => {
    return Number(props.value) !== 0 || props.series.some((item) => Number(item) !== 0);
});

const formattedValue = computed(() => {
    if (props.format === 'number') {
        return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(props.value);
    }

    return formatCurrency(props.value);
});

const formattedComparison = computed(() => {
    return props.format === 'number'
        ? new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(props.comparisonValue)
        : formatCurrency(props.comparisonValue);
});

const deltaStyles = computed(() => {
    if (props.delta === null || props.delta === undefined) {
        return 'bg-gray-100 text-gray-500 dark:bg-[#2a2a2a] dark:text-gray-400';
    }

    return props.delta >= 0
        ? 'bg-accent-green-soft text-accent-green-strong'
        : 'bg-red-50 text-red-600';
});

const deltaLabel = computed(() => {
    if (props.delta === null || props.delta === undefined) {
        return '';
    }

    return `${Math.abs(props.delta).toLocaleString('es-MX', { maximumFractionDigits: 2 })} %`;
});

const compactNumber = (value) => {
    return new Intl.NumberFormat('es-MX', {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(Number(value) || 0);
};

/**
 * Canvas charts cannot read Tailwind classes, so the axis colors are resolved
 * from the same design tokens the rest of the UI uses.
 */
const tokenColor = (token, alpha = 1) => {
    if (typeof window === 'undefined') {
        return `rgba(148, 163, 184, ${alpha})`;
    }

    const triple = getComputedStyle(document.documentElement)
        .getPropertyValue(`--ez-${token}`)
        .trim();

    return triple ? `rgb(${triple} / ${alpha})` : `rgba(148, 163, 184, ${alpha})`;
};

const chartData = computed(() => ({
    labels: props.labels,
    datasets: [
        {
            data: props.series,
            borderColor: props.color,
            backgroundColor: `${props.color}1f`,
            fill: true,
            tension: 0.38,
            borderWidth: 2,
            pointRadius: 0,
            pointHoverRadius: 3,
            pointHoverBackgroundColor: props.color,
        },
    ],
}));

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { display: false },
        tooltip: {
            displayColors: false,
            callbacks: {
                label: (context) => {
                    const value = context.parsed.y;

                    return props.format === 'number'
                        ? new Intl.NumberFormat('es-MX', { maximumFractionDigits: 3 }).format(value)
                        : formatCurrency(value);
                },
            },
        },
    },
    scales: {
        x: {
            border: { display: false },
            grid: { display: false },
            ticks: { color: tokenColor('gray-500'), font: { size: 10 }, maxTicksLimit: 6, maxRotation: 0 },
        },
        y: {
            beginAtZero: true,
            border: { display: false },
            grid: { color: tokenColor('gray-300', 0.35), borderDash: [4, 4] },
            ticks: {
                color: tokenColor('gray-500'),
                font: { size: 10 },
                maxTicksLimit: 4,
                callback: (value) => compactNumber(value),
            },
        },
    },
}));
</script>

<template>
    <FormSectionCard :title="title" :description="description" class="h-full flex flex-col">
        <template #action>
            <slot name="action" />
        </template>

        <div class="flex flex-col gap-3">
            <p class="text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums">
                {{ formattedValue }}
            </p>

            <div class="flex flex-wrap items-center gap-2">
                <span
                    v-if="delta !== null && delta !== undefined"
                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-2xs font-bold uppercase tracking-widest"
                    :class="deltaStyles"
                >
                    <i :class="delta >= 0 ? 'pi pi-arrow-up-right' : 'pi pi-arrow-down-right'" class="!text-3xs"></i>
                    {{ deltaLabel }}
                </span>

                <span class="text-2xs text-gray-500 dark:text-gray-400">
                    vs {{ formattedComparison }} de {{ comparisonLabel }}
                </span>
            </div>

            <div v-if="hasData" class="mt-auto h-28">
                <Chart type="line" :data="chartData" :options="chartOptions" class="h-full" />
            </div>

            <EmptyState
                v-else
                icon="pi pi-chart-line"
                :title="emptyMessage"
                :description="emptyDescription"
                class="mt-auto"
            />
        </div>
    </FormSectionCard>
</template>
