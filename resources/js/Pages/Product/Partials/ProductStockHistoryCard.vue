<script setup>
/**
 * Stock movement history for the product detail page.
 *
 * Shows only inventory movements (sales, returns, layaways, manual adjustments)
 * because product edits are captured elsewhere. The card follows the same shell
 * and typography as the "Nuevo producto" form so both pages feel consistent.
 */
import { ref, watch, onMounted } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import {
    formatDateTime,
    formatMovementValue,
    formatQty,
    getMovement,
    getMovementLink,
    getMovementRowIcon,
    getReservationNote,
    getStockRows,
} from '@/Support/stockMovements';

defineProps({
    activities: { type: Array, default: () => [] },
});

const presets = [
    { label: 'Esta semana', value: 'week' },
    { label: 'Este mes', value: 'month' },
    { label: 'Todo', value: 'all' },
];

const isFetching = ref(false);
const preset = ref('week');
const dateRange = ref(null);
let isInitializing = true;

const formatForServer = (date) => {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};

const fetchActivities = (start, end) => {
    isFetching.value = true;
    router.get(window.location.pathname, {
        start_date: formatForServer(start),
        end_date: formatForServer(end),
    }, {
        preserveState: true,
        preserveScroll: true,
        only: ['activities'],
        onFinish: () => { isFetching.value = false; },
    });
};

const fetchAllActivities = () => {
    isFetching.value = true;
    router.get(window.location.pathname, { all_activities: 1 }, {
        preserveState: true,
        preserveScroll: true,
        only: ['activities'],
        onFinish: () => { isFetching.value = false; },
    });
};

const currentWeekRange = () => {
    const today = new Date();
    const day = today.getDay();
    const start = new Date(today);
    start.setDate(today.getDate() - day + (day === 0 ? -6 : 1));
    start.setHours(0, 0, 0, 0);

    const end = new Date(start);
    end.setDate(start.getDate() + 6);
    end.setHours(23, 59, 59, 999);

    return [start, end];
};

const currentMonthRange = () => {
    const today = new Date();
    const start = new Date(today.getFullYear(), today.getMonth(), 1);
    const end = new Date(today.getFullYear(), today.getMonth() + 1, 0);
    end.setHours(23, 59, 59, 999);

    return [start, end];
};

const applyPreset = (value) => {
    preset.value = value;

    if (value === 'all') {
        dateRange.value = null;
        fetchAllActivities();
        return;
    }

    dateRange.value = value === 'month' ? currentMonthRange() : currentWeekRange();
};

// The date picker only emits when the user picks a custom range.
const markCustomRange = () => {
    preset.value = 'custom';
};

watch(dateRange, (range) => {
    if (isInitializing) return;
    if (preset.value === 'all') return;
    if (range && range[0] && range[1]) {
        fetchActivities(range[0], range[1]);
    }
});

onMounted(() => {
    const params = new URLSearchParams(window.location.search);

    if (params.get('start_date') && params.get('end_date')) {
        preset.value = 'custom';
        dateRange.value = [
            new Date(params.get('start_date') + 'T00:00:00'),
            new Date(params.get('end_date') + 'T00:00:00'),
        ];
    } else if (params.get('all_activities')) {
        preset.value = 'all';
        dateRange.value = null;
    } else {
        preset.value = 'week';
        dateRange.value = currentWeekRange();
    }

    setTimeout(() => { isInitializing = false; }, 200);
});

// Tones per movement kind: entry (green), exit (red), reserve (amber), info (blue).
const toneStyles = {
    entry: {
        chip: 'bg-accent-green-soft text-accent-green-strong',
        box: 'border-accent-green-soft bg-accent-green-soft',
        label: 'text-accent-green-strong',
        text: 'text-accent-green-strong',
    },
    exit: {
        chip: 'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400',
        box: 'border-red-100 bg-red-50 dark:border-red-900/40 dark:bg-red-500/10',
        label: 'text-red-600 dark:text-red-400',
        text: 'text-red-600 dark:text-red-400',
    },
    reserve: {
        chip: 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400',
        box: 'border-amber-100 bg-amber-50 dark:border-amber-900/40 dark:bg-amber-500/10',
        label: 'text-amber-700 dark:text-amber-400',
        text: 'text-amber-700 dark:text-amber-400',
    },
    info: {
        chip: 'bg-accent-blue-soft text-accent-blue-strong',
        box: 'border-accent-blue-soft bg-accent-blue-soft',
        label: 'text-accent-blue-strong',
        text: 'text-accent-blue-strong',
    },
};

const activityTone = (activity) => getMovement(activity)?.tone || 'info';

const activityToneStyle = (activity) => toneStyles[activityTone(activity)];

const rowTone = (row) => {
    if (row.kind === 'reserved') return 'reserve';
    return row.change >= 0 ? 'entry' : 'exit';
};
</script>

<template>
    <FormSectionCard title="Historial de movimientos"
        description="Entradas, salidas, apartados y ajustes de stock de este producto.">
    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-1.5">
            <Button v-for="option in presets" :key="option.value" :label="option.label" size="small"
                :severity="preset === option.value ? 'primary' : 'secondary'" :outlined="preset !== option.value"
                class="!rounded-full" @click="applyPreset(option.value)" />
        </div>

        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ activities.length }} {{ activities.length === 1 ? 'movimiento' : 'movimientos' }}
            </span>
            <DatePicker v-model="dateRange" selectionMode="range" placeholder="Rango personalizado"
                :manualInput="false" showIcon dateFormat="dd/mm/yy" class="w-full sm:w-64"
                @update:modelValue="markCustomRange" />
        </div>
    </div>

    <div v-if="isFetching" class="mb-3 flex items-center justify-center gap-2 text-xs text-gray-500 dark:text-gray-400">
        <i class="pi pi-spin pi-spinner !text-xs" /> Actualizando historial...
    </div>

    <div v-if="activities.length > 0" class="max-h-[32rem] overflow-y-auto pr-1"
        :class="{ 'opacity-60': isFetching }">
        <ul class="m-0 list-none divide-y divide-gray-100 p-0 dark:divide-[#3a3a3a]">
            <li v-for="activity in activities" :key="activity.id"
                class="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                        :class="activityToneStyle(activity).chip">
                        <i class="pi !text-sm" :class="getMovement(activity)?.toneStyle.icon || 'pi-box'"></i>
                    </span>

                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ getMovement(activity)?.label || 'Movimiento de stock' }}
                            </span>
                            <Link v-if="getMovement(activity)?.folio && getMovementLink(activity)"
                                :href="getMovementLink(activity).href"
                                class="inline-flex items-center gap-1 rounded-full border border-gray-200 px-2 py-0.5 font-mono text-2xs text-gray-600 transition-colors hover:border-gray-300 hover:text-gray-900 dark:border-[#3a3a3a] dark:text-gray-400 dark:hover:border-gray-600 dark:hover:text-white"
                                :title="getMovementLink(activity).tooltip">
                                {{ getMovement(activity).folio }} <i class="pi pi-external-link !text-3xs" />
                            </Link>
                            <span v-else-if="getMovement(activity)?.folio"
                                class="rounded-full border border-gray-200 px-2 py-0.5 font-mono text-2xs text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
                                {{ getMovement(activity).folio }}
                            </span>
                        </div>

                        <p class="m-0 mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span class="inline-flex items-center gap-1">
                                <i class="pi pi-clock !text-2xs" />
                                {{ formatDateTime(activity.created_at || activity.timestamp) }}
                            </span>
                            <span class="text-gray-400 dark:text-gray-500">·</span>
                            <span class="inline-flex items-center gap-1">
                                <i class="pi pi-user !text-2xs" /> Por {{ activity.causer }}
                            </span>
                        </p>

                        <p v-if="getMovement(activity)?.detail" class="m-0 mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ getMovement(activity).detail }}
                        </p>

                        <p v-if="getReservationNote(activity)"
                            class="m-0 mt-1 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                            <i class="pi pi-info-circle !text-2xs" /> {{ getReservationNote(activity) }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-2 pl-12 sm:shrink-0 sm:items-end sm:pl-0">
                    <div v-for="(row, index) in getStockRows(activity)" :key="index" class="flex w-full flex-col gap-1 sm:w-auto">
                        <span v-if="row.label" class="text-2xs font-bold uppercase tracking-widest text-gray-500">
                            {{ row.label }}
                        </span>
                        <div class="grid grid-cols-3 gap-1.5">
                            <div class="rounded-xl border border-gray-200 bg-gray-50 px-2 py-1.5 text-center dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                                <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Anterior</p>
                                <p class="m-0 mt-0.5 font-mono text-sm tabular-nums text-gray-700 dark:text-gray-300">
                                    {{ formatQty(row.before) }}
                                </p>
                            </div>

                            <div class="rounded-xl border px-2 py-1.5 text-center" :class="toneStyles[rowTone(row)].box">
                                <p class="m-0 text-2xs font-bold uppercase tracking-widest" :class="toneStyles[rowTone(row)].label">
                                    Cambio
                                </p>
                                <p class="m-0 mt-0.5 inline-flex items-center gap-1 font-mono text-sm font-semibold tabular-nums"
                                    :class="toneStyles[rowTone(row)].text">
                                    <i :class="getMovementRowIcon(row)" class="!text-2xs" />{{ formatMovementValue(row) }}
                                </p>
                            </div>

                            <div class="rounded-xl border border-gray-200 bg-gray-50 px-2 py-1.5 text-center dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                                <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Actual</p>
                                <p class="m-0 mt-0.5 font-mono text-sm font-semibold tabular-nums text-gray-900 dark:text-white">
                                    {{ formatQty(row.after) }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Legacy records without before/after: only the movement is shown -->
                    <div v-if="getStockRows(activity).length === 0 && activity.properties?.quantity_changed !== undefined"
                        class="rounded-xl border px-3 py-1.5 text-center"
                        :class="activity.properties.quantity_changed > 0 ? toneStyles.entry.box : toneStyles.exit.box">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest"
                            :class="activity.properties.quantity_changed > 0 ? toneStyles.entry.label : toneStyles.exit.label">
                            Cambio
                        </p>
                        <p class="m-0 mt-0.5 font-mono text-sm font-semibold tabular-nums"
                            :class="activity.properties.quantity_changed > 0 ? toneStyles.entry.text : toneStyles.exit.text">
                            {{ activity.properties.quantity_changed > 0 ? '+' : '' }}{{ activity.properties.quantity_changed }}
                        </p>
                    </div>
                </div>

            </li>
        </ul>
    </div>

    <div v-else class="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-gray-200 px-6 py-10 text-center dark:border-[#3a3a3a]">
        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 dark:bg-[#1a1a1a]">
            <i class="pi pi-history !text-xl text-gray-400 dark:text-gray-500" />
        </span>
        <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">Sin movimientos de stock</p>
        <p class="m-0 max-w-sm text-sm text-gray-500 dark:text-gray-400">
            {{ dateRange
                ? 'No hay movimientos en el rango seleccionado. Prueba con otro periodo o consulta todo el historial.'
                : 'Este producto todavía no registra entradas, salidas ni ajustes de inventario.' }}
        </p>
        <Button v-if="dateRange" label="Ver todo" icon="pi pi-list" size="small" severity="secondary" outlined
            class="!rounded-full" @click="applyPreset('all')" />
    </div>

</FormSectionCard>

</template>
