<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

/**
 * Compact telemetry card used by the dashboard KPIs. It renders a link when
 * `href` is set, a button when the card opens a panel, and a plain container
 * otherwise, so every KPI shares the same shell and hover behaviour.
 */
const props = defineProps({
    label: { type: String, required: true },
    value: { type: String, required: true },
    icon: { type: String, required: true },
    tone: { type: String, default: 'orange' },
    href: { type: String, default: null },
    clickable: { type: Boolean, default: false },
});

const emit = defineEmits(['select']);

const toneClasses = {
    orange: 'bg-accent-orange-soft text-accent-orange-strong',
    blue: 'bg-accent-blue-soft text-accent-blue-strong',
    green: 'bg-accent-green-soft text-accent-green-strong',
    purple: 'bg-accent-purple-soft text-accent-purple-strong',
};

const isInteractive = computed(() => Boolean(props.href) || props.clickable);

const tag = computed(() => {
    if (props.href) {
        return Link;
    }

    return props.clickable ? 'button' : 'div';
});
</script>

<template>
    <component :is="tag" :href="href ?? undefined" :type="tag === 'button' ? 'button' : undefined"
        class="flex flex-col justify-between gap-4 rounded-3xl border border-gray-200 bg-white p-5 text-left transition-colors hover:border-gray-300 dark:border-[#3a3a3a] dark:bg-[#232323] dark:hover:border-gray-600"
        :class="isInteractive ? 'cursor-pointer' : ''"
        @click="clickable ? emit('select') : undefined">
        <div class="flex items-start justify-between gap-3">
            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">{{ label }}</p>
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" :class="toneClasses[tone]">
                <i :class="icon" class="!text-sm" aria-hidden="true"></i>
            </span>
        </div>

        <div>
            <p class="m-0 text-3xl font-light tracking-tight text-gray-900 dark:text-white">{{ value }}</p>
            <slot name="footer" />
        </div>
    </component>
</template>
