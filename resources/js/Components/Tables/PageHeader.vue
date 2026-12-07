<script setup>
/**
 * Título del módulo + acciones principales. Sin línea de descripción: el conteo
 * ya se muestra en las pestañas del TableToolbar y en el paginador.
 */
defineProps({
    title: { type: String, required: true },
});
</script>

<template>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl md:text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0 mb-0 truncate">
                {{ title }}
            </h1>
        </div>

        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2 shrink-0">
            <slot name="actions" />
        </div>
    </div>
</template>
