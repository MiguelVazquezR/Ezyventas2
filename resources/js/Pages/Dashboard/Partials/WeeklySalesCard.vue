<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    trend: { type: Array, default: () => [] },
});

const weekTotal = computed(() => props.trend.reduce((sum, day) => sum + Number(day.total || 0), 0));

const todayTotal = computed(() => {
    const today = props.trend.find((day) => day.is_today);

    return Number(today?.total || 0);
});

const maxSale = computed(() => Math.max(...props.trend.map((day) => Number(day.total || 0)), 0));

// La barra más alta ocupa el 100 % del alto disponible; los días con venta
// reciben un mínimo visible y los días sin venta quedan como una línea base.
const barHeight = (total) => {
    const amount = Number(total || 0);

    if (amount <= 0) {
        return 4;
    }

    if (maxSale.value <= 0) {
        return 0;
    }

    return Math.max((amount / maxSale.value) * 100, 2);
};
</script>

<template>
    <FormSectionCard title="Tendencia de ventas" description="Ventas de la semana en curso, de lunes a domingo.">
        <template #action>
            <div class="text-right">
                <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Total semana</p>
                <p class="m-0 mt-0.5 text-lg font-light tracking-tight text-gray-900 dark:text-white">
                    {{ formatCurrency(weekTotal) }}
                </p>
                <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    Hoy: {{ formatCurrency(todayTotal) }}
                </p>
            </div>
        </template>

        <div v-if="weekTotal > 0" class="flex items-end gap-2 sm:gap-3">
            <div v-for="day in trend" :key="day.date ?? day.day" class="flex w-full flex-col items-center gap-2">
                <div v-tooltip.top="`${day.day}: ${formatCurrency(day.total)}`"
                    class="flex h-36 w-full items-end justify-center">
                    <div class="w-full max-w-10 rounded-t-2xl transition-colors"
                        :class="day.is_today
                            ? 'bg-accent-orange'
                            : Number(day.total) > 0
                                ? 'bg-accent-orange/40 hover:bg-accent-orange/60'
                                : 'bg-gray-100 dark:bg-[#2c2c2c]'"
                        :style="{ height: `${barHeight(day.total)}%` }"></div>
                </div>

                <span class="text-2xs uppercase tracking-widest"
                    :class="day.is_today
                        ? 'rounded-full bg-accent-orange-soft px-2 py-0.5 font-bold text-accent-orange-strong'
                        : Number(day.total) > 0
                            ? 'font-medium text-gray-600 dark:text-gray-400'
                            : 'text-gray-400'">
                    {{ day.day }}
                </span>
            </div>
        </div>

        <p v-else
            class="m-0 rounded-2xl border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
            Aún no hay ventas registradas esta semana.
        </p>
    </FormSectionCard>
</template>
