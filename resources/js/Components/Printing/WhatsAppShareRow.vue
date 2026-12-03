<script setup>
defineProps({
    hint: { type: String, default: 'Se pedirá el número del cliente si no está guardado.' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});

defineEmits(['send']);
</script>

<template>
    <Button
        severity="success"
        outlined
        class="w-full"
        :loading="loading"
        :disabled="disabled || loading"
        :pt="{
            root: { class: '!justify-start !rounded-2xl !border-emerald-100 !bg-emerald-50 !px-3 !py-2.5 !text-emerald-700 hover:!bg-emerald-100 dark:!border-emerald-900/50 dark:!bg-emerald-950/30 dark:!text-emerald-300' },
            label: { class: '!w-full' },
            loadingIcon: { class: '!text-emerald-600 dark:!text-emerald-300 !text-xs' },
        }"
        @click="$emit('send')"
    >
        <span class="flex w-full items-center gap-3">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white">
                <i class="pi pi-whatsapp !text-sm" />
            </span>
            <span class="flex min-w-0 flex-col items-start">
                <span class="text-xs font-semibold">Enviar por WhatsApp</span>
                <span class="truncate text-2xs font-normal opacity-70">{{ hint }}</span>
            </span>
            <i class="pi pi-angle-right ml-auto !text-xs opacity-50" />
        </span>
    </Button>
</template>
