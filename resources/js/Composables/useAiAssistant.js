import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Assistant drawer state.
 *
 * The drawer is mounted once in AppLayout, but it is opened from the topbar
 * field and from the Ctrl + K shortcut, which can fire on any screen. A module
 * level ref keeps every consumer reading the same instance.
 */
const visible = ref(false);

// Prompt que llega desde un acceso directo (por ejemplo la barra de Inicio).
// El drawer lo consume al abrirse y lo envía como primer mensaje.
const pendingPrompt = ref(null);

export function openAiAssistant(prompt = null) {
    pendingPrompt.value = prompt || null;
    visible.value = true;
}

export function consumeAiAssistantPrompt() {
    const prompt = pendingPrompt.value;
    pendingPrompt.value = null;

    return prompt;
}

export function closeAiAssistant() {
    visible.value = false;
}

export function toggleAiAssistant() {
    visible.value = !visible.value;
}

export function useAiAssistant() {
    return {
        visible,
        pendingPrompt,
        open: openAiAssistant,
        close: closeAiAssistant,
        toggle: toggleAiAssistant,
        consumePrompt: consumeAiAssistantPrompt,
    };
}

/** The assistant combo: Ctrl + K on Windows and Linux, Cmd + K on macOS. */
function isAssistantShortcut(event) {
    return (
        (event.key === 'k' || event.key === 'K')
        && (event.ctrlKey || event.metaKey)
        && !event.altKey
        && !event.shiftKey
    );
}

/**
 * Registers the global Ctrl + K shortcut.
 *
 * Runs in the capture phase so the browser never steals the combo (Chrome uses
 * it for the address bar) and so the POS barcode buffer, which listens on
 * `window` during the bubble phase, never sees the key.
 */
export function useAiAssistantShortcut() {
    const onKeyDown = (event) => {
        if (!isAssistantShortcut(event)) return;

        event.preventDefault();
        event.stopPropagation();
        toggleAiAssistant();
    };

    onMounted(() => window.addEventListener('keydown', onKeyDown, true));
    onBeforeUnmount(() => window.removeEventListener('keydown', onKeyDown, true));
}
