<script setup>
import { computed } from 'vue';
import { shortcutDisplay } from '@/Composables/posShortcuts';

/**
 * Microphone button of the POS search bar.
 *
 * It only renders the state of the dictation (`usePosVoice` owns the flow):
 * when the business has not enabled the feature the button still shows, so the
 * merchant can open the panel and turn the dictation on in place.
 */
const props = defineProps({
    // off | idle | listening | resolving
    state: { type: String, default: 'off' },
});

const emit = defineEmits(['toggle']);

const isListening = computed(() => props.state === 'listening');
const isResolving = computed(() => props.state === 'resolving');
const isOff = computed(() => props.state === 'off');

const icon = computed(() => (isResolving.value ? 'pi pi-spin pi-spinner' : 'pi pi-microphone'));

const ariaLabel = computed(() => (isListening.value ? 'Detener el dictado' : 'Dictar productos'));

const tooltip = computed(() => {
    const shortcut = shortcutDisplay('voiceInput');
    const prefix = isListening.value ? 'Detener el dictado' : 'Dictar productos';
    const suffix = isOff.value ? ' (desactivado)' : '';

    return shortcut ? `${prefix} (${shortcut})${suffix}` : `${prefix}${suffix}`;
});
</script>

<template>
    <span class="relative inline-flex shrink-0">
        <!-- Ring that pulses while the microphone is open -->
        <span v-if="isListening" class="absolute inset-0 rounded-full bg-red-500/40 animate-ping"
            aria-hidden="true"></span>

        <Button @click="emit('toggle')" :icon="icon" :severity="isListening ? 'danger' : 'secondary'" rounded
            :aria-label="ariaLabel" :aria-pressed="isListening"
            v-tooltip.bottom="tooltip"
            class="!w-11 !h-11 transition-colors relative" />
    </span>
</template>
