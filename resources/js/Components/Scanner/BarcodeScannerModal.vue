<script setup>
import { nextTick, ref, watch } from 'vue';
import { useCameraBarcodeScanner } from '@/Composables/useCameraBarcodeScanner.js';

const props = defineProps({
    visible: { type: Boolean, default: false },
});

const emit = defineEmits(['update:visible', 'detected']);

const videoElement = ref(null);

const { isScanning, error, start, stop } = useCameraBarcodeScanner({
    // The camera stops itself after the first read, so the modal only reports it.
    onDetected: (code, format) => emit('detected', code, format),
});

/**
 * The preview element only exists once the dialog is on screen, so the stream is
 * requested after a tick (the click that opened the modal is still the gesture).
 */
const openCamera = async () => {
    await nextTick();
    await start(videoElement.value);
};

watch(
    () => props.visible,
    (isVisible) => {
        if (!isVisible) {
            stop();
            return;
        }

        void openCamera();
    },
    { immediate: true },
);

const close = () => emit('update:visible', false);
</script>

<template>
    <Dialog :visible="visible" modal dismissable-mask :show-header="false" :draggable="false" @update:visible="emit('update:visible', $event)"
        :style="{ width: '100%', maxWidth: '32rem' }"
        :pt="{
            root: { class: 'border-none shadow-2xl rounded-3xl overflow-hidden dark:bg-[#232323]' },
            content: { class: 'p-0 dark:bg-[#232323]' }
        }">

        <div class="flex flex-col bg-white dark:bg-[#232323]">
            <!-- Vista de la cámara -->
            <div class="relative aspect-[4/3] overflow-hidden bg-[#1a1a1a] sm:aspect-video">
                <video ref="videoElement" class="absolute inset-0 h-full w-full object-cover transition-opacity duration-300"
                    :class="isScanning ? 'opacity-100' : 'opacity-0'" playsinline muted autoplay
                    aria-label="Vista de la cámara"></video>

                <!-- Retícula de escaneo -->
                <div v-if="isScanning" class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <div class="relative h-2/5 w-4/5 rounded-2xl border border-white/40">
                        <span
                            class="absolute inset-x-6 top-1/2 h-0.5 -translate-y-1/2 animate-pulse rounded-full bg-primary-500 shadow-[0_0_12px_rgba(59,130,246,0.9)]"></span>
                        <span class="absolute -left-px -top-px h-6 w-6 rounded-tl-2xl border-l-2 border-t-2 border-primary-500"></span>
                        <span class="absolute -right-px -top-px h-6 w-6 rounded-tr-2xl border-r-2 border-t-2 border-primary-500"></span>
                        <span class="absolute -bottom-px -left-px h-6 w-6 rounded-bl-2xl border-b-2 border-l-2 border-primary-500"></span>
                        <span class="absolute -bottom-px -right-px h-6 w-6 rounded-br-2xl border-b-2 border-r-2 border-primary-500"></span>
                    </div>
                </div>

                <!-- Iniciando -->
                <div v-if="!isScanning && !error"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-[#1a1a1a]">
                    <i class="pi pi-spin pi-spinner !text-3xl text-primary-500"></i>
                    <p class="m-0 text-[10px] font-bold uppercase tracking-widest text-gray-400">Iniciando cámara</p>
                </div>

                <!-- Sin cámara o permiso denegado -->
                <div v-else-if="error"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-[#1a1a1a] px-8 text-center">
                    <div class="flex h-14 w-14 items-center justify-center rounded-full border border-gray-700">
                        <i class="pi pi-camera !text-xl text-gray-400"></i>
                    </div>
                    <p class="m-0 text-sm leading-relaxed text-gray-300">{{ error }}</p>
                    <Button label="Reintentar" icon="pi pi-refresh" size="small" @click="openCamera"
                        class="!rounded-full !text-[10px] !font-bold !uppercase !tracking-widest" />
                </div>

                <button type="button" @click="close" aria-label="Cerrar escáner"
                    class="absolute right-3 top-3 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-black/50 text-white backdrop-blur-sm transition-colors hover:bg-black/70">
                    <i class="pi pi-times !text-xs font-bold"></i>
                </button>
            </div>

            <!-- Indicaciones y salida -->
            <div class="flex items-center justify-between gap-3 border-t border-gray-100 px-5 py-4 dark:border-[#3a3a3a]">
                <p class="m-0 text-[10px] font-bold uppercase tracking-widest text-gray-500">
                    Apunta al código de barras o QR
                </p>
                <Button label="Cancelar" size="small" text severity="secondary" @click="close"
                    class="!rounded-full !text-[10px] !font-bold !uppercase !tracking-widest" />
            </div>
        </div>
    </Dialog>
</template>
