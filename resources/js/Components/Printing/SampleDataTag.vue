<script setup>
/**
 * Badge of a template preview that still shows sample data.
 *
 * It speaks the same violet as the marks of the sample data inside the paper, so
 * the badge and the blocks that are still an example read as one and the same
 * thing. The editor prints it only when a block falls back to the sample
 * document because the branch has no record for it.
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
                class: '!inline-flex shrink-0 items-center !gap-1.5 !rounded-full !border !border-accent-purple-soft !bg-accent-purple-soft !px-3 !py-1 !text-2xs !font-bold !uppercase !tracking-widest !text-accent-purple-strong',
            },
            icon: { class: '!text-3xs !text-accent-purple-strong' },
        }"
    />
</template>
