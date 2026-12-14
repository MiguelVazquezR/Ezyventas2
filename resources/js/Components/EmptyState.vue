<script setup>
/**
 * Shared empty state for dashboard cards. Instead of leaving a metric at zero,
 * it names the operational action that feeds the report.
 */
defineProps({
    icon: { type: String, default: 'pi pi-inbox' },
    title: { type: String, required: true },
    description: { type: String, default: '' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center text-center gap-2 py-8 px-4">
        <div class="w-12 h-12 rounded-full bg-gray-100 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-center">
            <i :class="icon" class="!text-base text-gray-400"></i>
        </div>

        <p class="text-sm font-semibold text-gray-700 dark:text-gray-300 m-0">{{ title }}</p>

        <p v-if="description" class="text-sm text-gray-500 dark:text-gray-400 m-0 max-w-[30ch]">{{ description }}</p>

        <slot />
    </div>
</template>
