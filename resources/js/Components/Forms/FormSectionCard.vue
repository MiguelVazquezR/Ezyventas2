<script setup>
/**
 * Shell for every card of a merchant facing form: a title with an optional
 * micro-copy, an action slot on the right and an optional footer used by
 * DisclosurePills for the advanced fields.
 */
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
});
</script>

<template>
    <section class="bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-3xl p-5 md:p-6">
        <header class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white m-0">{{ title }}</h2>
                <p v-if="description" class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1">{{ description }}</p>
            </div>
            <div class="shrink-0">
                <slot name="action" />
            </div>
        </header>

        <div class="mt-4">
            <slot />
        </div>

        <slot name="footer" />
    </section>
</template>
