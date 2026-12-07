<script setup>
import { computed } from 'vue';

/**
 * Filter side panel shared by every listing screen. It only wraps the PrimeVue
 * Drawer, so the shape, border and radius stay exactly as PrimeVue ships them.
 */
const props = defineProps({
    visible: { type: Boolean, default: false },
    title: { type: String, default: 'Filtros' },
    activeCount: { type: Number, default: 0 },
});

const emit = defineEmits(['update:visible', 'clear', 'apply']);

const open = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});
</script>

<template>
    <Drawer v-model:visible="open" position="right" class="w-full sm:!w-[26rem]">
        <template #header>
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-full bg-accent-orange-soft flex items-center justify-center shrink-0">
                    <i class="pi pi-filter text-accent-orange-strong !text-sm"></i>
                </div>
                <span class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">{{ title }}</span>
                <Tag v-if="activeCount > 0" :value="String(activeCount)" severity="warn" class="ml-auto" />
            </div>
        </template>

        <div class="flex flex-col gap-5">
            <slot />
        </div>

        <template #footer>
            <div class="flex items-center gap-2 w-full">
                <Button label="Limpiar filtros" severity="secondary" text class="flex-1" @click="$emit('clear')" />
                <Button label="Aplicar" class="flex-1" @click="$emit('apply')" />
            </div>
        </template>
    </Drawer>
</template>
