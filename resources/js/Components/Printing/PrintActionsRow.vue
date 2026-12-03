<script setup>
defineProps({
    primaryLabel: { type: String, default: 'Imprimir ticket' },
    primaryIcon: { type: String, default: 'pi pi-print' },
    primaryHint: { type: String, default: 'Enviar a la impresora' },
    primaryLoading: { type: Boolean, default: false },
    primaryDisabled: { type: Boolean, default: false },
    secondaryLabel: { type: String, default: 'Cerrar' },
    secondaryIcon: { type: String, default: 'pi pi-times' },
    secondaryHint: { type: String, default: 'Seguir en esta pantalla' },
    secondaryDisabled: { type: Boolean, default: false },
});

defineEmits(['primary', 'secondary']);
</script>

<template>
    <div class="grid grid-cols-2 gap-2">
        <Button
            severity="contrast"
            :loading="primaryLoading"
            :disabled="primaryDisabled"
            class="w-full"
            :pt="{
                root: { class: '!justify-start !px-3 !py-2.5 !text-left' },
                label: { class: '!w-full' },
                loadingIcon: { class: '!text-xs' },
            }"
            @click="$emit('primary')"
        >
            <span class="flex w-full flex-col items-start gap-0.5">
                <span class="flex items-center gap-1.5 text-xs font-semibold text-white dark:text-gray-900">
                    <i :class="primaryIcon" class="!text-xs" />
                    {{ primaryLabel }}
                </span>
                <span class="text-2xs font-normal leading-tight text-white/60 dark:text-gray-500">
                    {{ primaryHint }}
                </span>
            </span>
        </Button>

        <Button
            severity="secondary"
            outlined
            :disabled="secondaryDisabled"
            class="w-full"
            :pt="{
                root: { class: '!justify-start !px-3 !py-2.5 !text-left' },
                label: { class: '!w-full' },
            }"
            @click="$emit('secondary')"
        >
            <span class="flex w-full flex-col items-start gap-0.5">
                <span class="flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200">
                    <i :class="secondaryIcon" class="!text-xs" />
                    {{ secondaryLabel }}
                </span>
                <span class="text-2xs font-normal leading-tight text-gray-400">
                    {{ secondaryHint }}
                </span>
            </span>
        </Button>
    </div>
</template>
