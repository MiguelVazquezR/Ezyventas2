<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, default: 'Impresora' },
    summary: { type: String, default: 'Sin configurar' },
    // idle = still detecting, ready = printer available, warning = needs setup
    status: { type: String, default: 'idle' },
});

defineEmits(['select']);

const LED_CLASS = {
    idle: 'bg-gray-400 animate-pulse',
    ready: 'bg-accent-green',
    warning: 'bg-accent-orange',
};

const ledClass = computed(() => LED_CLASS[props.status] ?? LED_CLASS.idle);
</script>

<template>
    <button
        type="button"
        class="flex w-full items-center gap-3 px-3 py-2.5 text-left transition-colors hover:bg-gray-50 dark:hover:bg-[#1a1a1a]"
        @click="$emit('select')"
    >
        <span
            class="flex size-9 shrink-0 items-center justify-center rounded-2xl bg-gray-100 text-gray-500 dark:bg-[#1a1a1a]"
        >
            <i class="pi pi-print !text-sm" />
        </span>

        <span class="flex min-w-0 flex-col">
            <span class="flex items-center gap-1.5 text-2xs font-bold uppercase tracking-widest text-gray-500">
                {{ title }}
                <span class="size-1.5 rounded-full" :class="ledClass" aria-hidden="true" />
            </span>
            <span class="truncate text-xs font-semibold text-gray-900 dark:text-white">
                {{ summary }}
            </span>
        </span>

        <i class="pi pi-angle-right ml-auto !text-xs text-gray-400" />
    </button>
</template>
