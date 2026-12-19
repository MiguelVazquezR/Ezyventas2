<script setup>
/**
 * Shared header for the quick view drawers opened from the listing screens.
 * Reuses the accent bubble and typographic hierarchy of the merchant facing
 * forms so every quick view reads as part of the same surface.
 */
defineProps({
    icon: { type: String, required: true },
    title: { type: String, required: true },
});
</script>

<template>
    <div class="flex min-w-0 items-center gap-3">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-blue-soft">
            <i class="pi !text-sm text-accent-blue-strong" :class="icon" aria-hidden="true"></i>
        </div>
        <div class="min-w-0">
            <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                Vista rápida
            </p>
            <h2 class="m-0 truncate text-lg font-semibold leading-tight text-gray-900 dark:text-white">
                {{ title }}
            </h2>
        </div>
    </div>
</template>
