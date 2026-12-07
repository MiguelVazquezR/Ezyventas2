<script setup>
defineProps({
    icon: { type: String, default: 'pi pi-inbox' },
    title: { type: String, default: 'Sin resultados' },
    message: { type: String, default: 'No hay registros que coincidan con la búsqueda actual.' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center text-center gap-1 py-12 px-4">
        <i :class="icon" class="!text-3xl text-gray-400 mb-2"></i>
        <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">{{ title }}</p>
        <p class="text-sm text-gray-500 m-0">{{ message }}</p>
        <div v-if="$slots.actions" class="mt-3">
            <slot name="actions" />
        </div>
    </div>
</template>
