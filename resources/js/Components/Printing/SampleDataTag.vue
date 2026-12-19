<script setup>
/**
 * Prominent badge that marks a template preview as rendered with sample values.
 *
 * It reuses the accent-orange soft/strong pair of the topbar "Modo prueba" chip so every
 * sample-data surface in the app speaks the same visual language.
 */
defineProps({
    label: { type: String, default: 'Datos de ejemplo' },
});
</script>

<template>
    <Tag
        :value="label"
        icon="pi pi-sparkles"
        :pt="{
            root: {
                class: '!inline-flex shrink-0 items-center !gap-1.5 !rounded-full !border !border-accent-orange-soft !bg-accent-orange-soft !px-3 !py-1 !text-2xs !font-bold !uppercase !tracking-widest !text-accent-orange-strong',
            },
            icon: { class: '!text-3xs !text-accent-orange-strong' },
        }"
    />
</template>
