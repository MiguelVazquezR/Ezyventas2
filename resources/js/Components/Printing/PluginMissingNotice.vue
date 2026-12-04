<script setup>
import { PLUGIN_DOWNLOAD_URL } from '@/constants/printPlugin';

defineProps({
    downloadUrl: { type: String, default: PLUGIN_DOWNLOAD_URL },
    allowBluetooth: { type: Boolean, default: false },
});

defineEmits(['guide', 'use-bluetooth']);
</script>

<template>
    <div class="rounded-2xl bg-accent-orange-soft px-3 py-2.5">
        <div class="flex items-start gap-2.5">
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-2xl bg-accent-orange/15 text-accent-orange-strong"
            >
                <i class="pi pi-download !text-sm" />
            </span>

            <div class="min-w-0 flex-1">
                <p class="m-0 text-xs font-semibold text-accent-orange-strong">
                    El plugin no está activo
                </p>
                <p class="m-0 mt-0.5 text-2xs leading-snug text-accent-orange-strong/80">
                    Ábrelo o instálalo para que podamos detectar tus impresoras.
                </p>

                <div class="mt-2 flex flex-wrap items-center gap-1">
                    <Button
                        as="a"
                        :href="downloadUrl"
                        download
                        label="Descargar"
                        icon="pi pi-download"
                        severity="warn"
                        size="small"
                        :pt="{ root: { class: '!rounded-full' }, label: { class: '!text-2xs' } }"
                    />
                    <Button
                        label="Cómo activarlo"
                        severity="warn"
                        text
                        size="small"
                        :pt="{ root: { class: '!rounded-full' }, label: { class: '!text-2xs' } }"
                        @click="$emit('guide')"
                    />
                    <Button
                        v-if="allowBluetooth"
                        label="Usar Bluetooth"
                        severity="secondary"
                        text
                        size="small"
                        :pt="{ root: { class: '!rounded-full' }, label: { class: '!text-2xs' } }"
                        @click="$emit('use-bluetooth')"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
