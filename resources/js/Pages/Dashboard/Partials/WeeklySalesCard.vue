<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    trend: { type: Array, default: () => [] },
});

const weekTotal = computed(() => props.trend.reduce((sum, day) => sum + Number(day.total || 0), 0));

const maxSale = computed(() => Math.max(...props.trend.map((day) => Number(day.total || 0)), 0));

// La barra más alta ocupa el 100 % del alto disponible; un mínimo de 2 % evita
// que un día con venta se vea exactamente igual que uno sin venta.
const barHeight = (total) => {
    if (maxSale.value <= 0) {
        return 0;
    }

    return Math.max((Number(total || 0) / maxSale.value) * 100, 2);
};
</script>

<template>
    <FormSectionCard title="Tendencia de ventas" description="Ventas registradas en la semana en curso.">
        <template #action>
            <div class="text-right">
                <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Total semana</p>
                <p class="m-0 mt-0.5 text-lg font-light tracking-tight text-gray-900 dark:text-white">
                    {{ formatCurrency(weekTotal) }}
                </p>
            </div>
        </template>

        <div v-if="weekTotal > 0" class="flex items-end gap-2 sm:gap-3">
            <div v-for="day in trend" :key="day.day" class="flex w-full flex-col items-center gap-2">
                <div v-tooltip.top="formatCurrency(day.total)" class="flex h-36 w-full items-end justify-center">
                    <div class="w-full max-w-9 rounded-t-xl bg-accent-orange/70 transition-colors hover:bg-accent-orange"
                        :style="{ height: `${barHeight(day.total)}%` }"></div>
                </div>
                <span class="text-2xs uppercase tracking-widest text-gray-500">{{ day.day.slice(0, 3) }}</span>
            </div>
        </div>

        <p v-else
            class="m-0 rounded-2xl border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
            Aún no hay ventas registradas esta semana.
        </p>
    </FormSectionCard>
</template>
