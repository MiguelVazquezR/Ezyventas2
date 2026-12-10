<script setup>
import { computed } from 'vue';
import { formatCurrency, variantPrice, variantStockSummary, variantTitle } from './variantMatrix';

const props = defineProps({
    variant: { type: Object, required: true },
    imageUrl: { type: String, default: null },
});

const emit = defineEmits(['edit', 'remove']);

const price = computed(() => variantPrice(props.variant));
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
        <div
            class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-dashed border-gray-300 bg-product-image dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
            <img v-if="imageUrl" :src="imageUrl" alt="" class="h-full w-full object-cover" />
            <i v-else class="pi pi-image !text-sm text-gray-400" aria-hidden="true"></i>
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <p class="m-0 truncate text-sm font-medium text-gray-900 dark:text-white">
                {{ variantTitle(variant) }}
            </p>
            <p class="m-0 text-xs text-gray-500 dark:text-gray-400">{{ variantStockSummary(variant) }}</p>
        </div>

        <Tag v-if="price === null" value="Sin precio" severity="secondary" class="shrink-0" />
        <span v-else class="shrink-0 text-sm font-semibold text-gray-900 dark:text-white">
            {{ formatCurrency(price) }}
        </span>

        <Button type="button" label="Más datos" icon="pi pi-pencil" size="small" text class="shrink-0"
            @click="emit('edit')" />
        <Button type="button" icon="pi pi-trash" size="small" text rounded severity="danger"
            aria-label="Eliminar combinación" @click="emit('remove')" />
    </div>
</template>
