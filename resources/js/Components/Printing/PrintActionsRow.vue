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
                root: { class: '!justify-start !rounded-2xl !border-0 !bg-gray-900 !px-3 !py-2.5 !text-left dark:!bg-white' },
                label: { class: '!w-full' },
                loadingIcon: { class: '!text-white dark:!text-gray-900 !text-xs' },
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
                root: { class: '!justify-start !rounded-2xl !border-gray-100 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#1a1a1a] !px-3 !py-2.5 !text-left !text-gray-700 dark:!text-gray-200 hover:!border-gray-200 dark:hover:!border-[#4a4a4a]' },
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
