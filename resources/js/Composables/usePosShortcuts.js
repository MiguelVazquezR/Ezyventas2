import { onBeforeUnmount, onMounted } from 'vue';
import { resolvePosShortcut } from './posShortcuts';

/**
 * Actions that must NOT swallow the browser default. `closeOverlay` is only an
 * extra safety net (closing the virtual numpad): Escape still has to reach
 * PrimeVue so dialogs close, and the browser so native fullscreen can exit.
 */
const ACTIONS_WITHOUT_DEFAULT_PREVENTION = new Set(['closeOverlay']);

/**
 * Registers the POS keyboard shortcuts on `window`.
 *
 * The listener runs in the capture phase so it reaches the key before the
 * barcode buffer of `PosLeftPanel` (which ignores F-keys anyway) and before the
 * browser shortcuts, and it is removed when the page unmounts.
 *
 * @param {Record<string, (event: KeyboardEvent) => void>} handlers Action id → callback.
 * @param {{ isBlocked?: () => boolean }} options `isBlocked` returns true while a
 *        modal owns the screen; the shortcuts then stay inert.
 */
export function usePosShortcuts(handlers = {}, { isBlocked = () => false } = {}) {
    const onKeyDown = (event) => {
        const action = resolvePosShortcut(event);

        if (!action) {
            return;
        }

        if (isBlocked()) {
            return;
        }

        const handler = handlers[action];

        if (typeof handler !== 'function') {
            return;
        }

        if (!ACTIONS_WITHOUT_DEFAULT_PREVENTION.has(action)) {
            // Two F-keys are browser reserved (F12 opens the developer tools in
            // most browsers) and `preventDefault` cannot always stop that, but we
            // do stop the event from reaching the rest of the page.
            event.preventDefault();
            event.stopPropagation();
        }

        handler(event);
    };

    onMounted(() => window.addEventListener('keydown', onKeyDown, true));
    onBeforeUnmount(() => window.removeEventListener('keydown', onKeyDown, true));
}
