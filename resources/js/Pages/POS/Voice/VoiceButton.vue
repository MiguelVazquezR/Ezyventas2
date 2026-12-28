<script setup>
import { computed } from 'vue';
import { shortcutDisplay } from '@/Composables/posShortcuts';

/**
 * Microphone button of the POS search bar.
 *
 * It only renders the state of the dictation (`usePosVoice` owns the flow). The
 * dictation is always available, so the button is always live.
 */
const props = defineProps({
    // idle | listening | resolving
    state: { type: String, default: 'idle' },
});

const emit = defineEmits(['toggle']);

const isListening = computed(() => props.state === 'listening');
const isResolving = computed(() => props.state === 'resolving');

const icon = computed(() => (isResolving.value ? 'pi pi-spin pi-spinner' : 'pi pi-microphone'));

const ariaLabel = computed(() => (isListening.value ? 'Pausar el dictado' : 'Dictar productos'));

const tooltip = computed(() => {
    const shortcut = shortcutDisplay('voiceInput');
    const prefix = isListening.value ? 'Pausar el dictado' : 'Dictar productos';

    return shortcut ? `${prefix} (${shortcut})` : prefix;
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
