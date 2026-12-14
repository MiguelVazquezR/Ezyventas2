<script setup>
import { computed, ref } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    heatmap: {
        type: Object,
        default: () => ({ days: [], hours: [], values: [], counts: [], max: 0, total: 0 }),
    },
});

defineEmits(['view-detail']);

const days = computed(() => props.heatmap.days || []);
const hours = computed(() => props.heatmap.hours || []);
const values = computed(() => props.heatmap.values || []);
const counts = computed(() => props.heatmap.counts || []);
const max = computed(() => Number(props.heatmap.max) || 0);
const hasData = computed(() => Number(props.heatmap.total) > 0);

const peak = computed(() => {
    let best = { day: 0, hour: 0, value: 0 };

    values.value.forEach((row, dayIndex) => {
        row.forEach((value, hourIndex) => {
            if (Number(value) > best.value) {
                best = { day: dayIndex, hour: hourIndex, value: Number(value) };
            }
        });
    });

    return best;
});

const peakLabel = computed(() => {
    if (!hasData.value || !days.value[peak.value.day] || !hours.value[peak.value.hour]) {
        return '';
    }

    return `${days.value[peak.value.day]} a las ${hours.value[peak.value.hour]} · ${formatCurrency(peak.value.value)}`;
});

const cellColor = (value) => {
    if (max.value <= 0 || Number(value) <= 0) {
        return '';
    }

    const alpha = 0.14 + (Number(value) / max.value) * 0.76;

    return `rgb(var(--ez-accent-orange) / ${alpha.toFixed(2)})`;
};

const cellTitle = (dayIndex, hourIndex) => {
    const value = Number(values.value[dayIndex]?.[hourIndex] ?? 0);
    const count = Number(counts.value[dayIndex]?.[hourIndex] ?? 0);
    const salesLabel = count === 1 ? '1 venta' : `${count} ventas`;

    return `${days.value[dayIndex]} ${hours.value[hourIndex]} · ${formatCurrency(value)} · ${salesLabel}`;
};

// Custom tooltip: the native browser one is too slow and unreadable on the
// dense grid, so the cell positions a styled card under the pointer.
const gridBody = ref(null);
const hoveredCell = ref(null);

const showTooltip = (event, dayIndex, hourIndex) => {
    const container = gridBody.value;
    const cell = event?.currentTarget;

    if (!container || !cell) {
        return;
    }

    const containerRect = container.getBoundingClientRect();
    const cellRect = cell.getBoundingClientRect();
    const centerX = cellRect.left - containerRect.left + cellRect.width / 2;
    const halfTooltip = 90;
    const maxX = Math.max(container.clientWidth - halfTooltip, halfTooltip);
    const count = Number(counts.value[dayIndex]?.[hourIndex] ?? 0);

    hoveredCell.value = {
        day: days.value[dayIndex],
        hour: hours.value[hourIndex],
        value: Number(values.value[dayIndex]?.[hourIndex] ?? 0),
        salesLabel: count === 1 ? '1 venta' : `${count} ventas`,
        x: Math.min(Math.max(centerX, halfTooltip), maxX),
        y: cellRect.bottom - containerRect.top,
    };
};

const hideTooltip = () => {
    hoveredCell.value = null;
};

const legendSteps = [0.18, 0.36, 0.54, 0.72, 0.9];
</script>

<template>
    <FormSectionCard
        title="Cuándo vendes más"
        description="Monto vendido por día y hora del periodo"
        class="h-full xl:col-span-2"
    >
        <template #action>
            <button
                type="button"
                class="inline-flex items-center gap-1 text-sm font-medium text-accent-orange-strong dark:text-accent-orange bg-transparent border-0 p-0 cursor-pointer"
                @click="$emit('view-detail')"
            >
                Ver detalle
                <i class="pi pi-arrow-right !text-2xs"></i>
            </button>
        </template>

        <div v-if="hasData" ref="gridBody" class="relative flex flex-col">
            <div class="overflow-x-auto pb-1">
                <div
                    class="grid gap-1 min-w-[620px]"
                    :style="{ gridTemplateColumns: `2.5rem repeat(${hours.length}, minmax(0, 1fr))` }"
                >
                    <div></div>
                    <div
                        v-for="hour in hours"
                        :key="`hour-${hour}`"
                        class="text-3xs text-gray-500 dark:text-gray-400 text-center whitespace-nowrap pb-1"
                    >
                        {{ hour }}
                    </div>

                    <template v-for="(day, dayIndex) in days" :key="`day-${day}`">
                        <div class="flex items-center text-2xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400">
                            {{ day }}
                        </div>

                        <div
                            v-for="(hour, hourIndex) in hours"
                            :key="`cell-${dayIndex}-${hourIndex}`"
                            class="h-8 rounded-md border border-gray-200/70 dark:border-[#3a3a3a] transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-orange"
                            :class="Number(values[dayIndex]?.[hourIndex] ?? 0) > 0 ? '' : 'bg-gray-100 dark:bg-[#1a1a1a]'"
                            :style="Number(values[dayIndex]?.[hourIndex] ?? 0) > 0
                                ? { backgroundColor: cellColor(values[dayIndex][hourIndex]) }
                                : {}"
                            tabindex="0"
                            :aria-label="cellTitle(dayIndex, hourIndex)"
                            @mouseenter="showTooltip($event, dayIndex, hourIndex)"
                            @mouseleave="hideTooltip"
                            @focus="showTooltip($event, dayIndex, hourIndex)"
                            @blur="hideTooltip"
                        ></div>
                    </template>
                </div>
            </div>

            <div
                v-if="hoveredCell"
                class="pointer-events-none absolute z-20 mt-2 -translate-x-1/2 rounded-2xl bg-[#232323] px-3 py-2 shadow-lg border border-[#3a3a3a]"
                :style="{ left: `${hoveredCell.x}px`, top: `${hoveredCell.y}px` }"
                aria-hidden="true"
            >
                <p class="text-2xs uppercase tracking-widest font-bold text-gray-400 m-0 whitespace-nowrap">
                    {{ hoveredCell.day }} · {{ hoveredCell.hour }}
                </p>
                <p class="text-sm font-medium text-white m-0 mt-0.5 tabular-nums whitespace-nowrap">
                    {{ formatCurrency(hoveredCell.value) }}
                </p>
                <p class="text-2xs text-gray-400 m-0 mt-0.5 whitespace-nowrap">{{ hoveredCell.salesLabel }}</p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 mt-auto pt-4">
                <p class="text-2xs text-gray-500 dark:text-gray-400 m-0">
                    <span class="font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Hora más fuerte:</span>
                    {{ peakLabel }}
                </p>

                <div class="flex items-center gap-2 text-2xs text-gray-500 dark:text-gray-400">
                    <span>Menos</span>
                    <span
                        v-for="(step, index) in legendSteps"
                        :key="`legend-${index}`"
                        class="w-3.5 h-3.5 rounded-sm border border-gray-200/70 dark:border-[#3a3a3a]"
                        :style="{ backgroundColor: cellColor(max * step) }"
                    ></span>
                    <span>Más</span>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            icon="pi pi-calendar"
            title="Aún no hay ventas en este periodo"
            description="Cuando registres ventas verás aquí tus días y horas con más movimiento."
        />
    </FormSectionCard>
</template>
