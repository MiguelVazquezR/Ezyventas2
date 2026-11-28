/**
 * POS keyboard shortcuts (Eleventa style).
 *
 * Single source of truth: the global key handler (`usePosShortcuts`) and the
 * "Atajos de teclado" help modal both read from `POS_SHORTCUTS`, so the help
 * can never drift away from the real behaviour.
 *
 * `action` is the id the POS page implements. It is `null` for keys the browser
 * owns (F11 toggles the native fullscreen), so the help modal can still list
 * them without the app trying to handle them.
 *
 * This module is intentionally framework free (no Vue, no DOM) so it can be
 * unit tested with `node --test`.
 */

export const POS_SHORTCUTS = Object.freeze([
    { group: 'sale', action: 'collect', key: 'F12', display: 'F12', label: 'Cobrar la venta actual' },
    { group: 'sale', action: 'focusSearch', key: 'F2', display: 'F2', label: 'Buscar un producto o escanear un código' },
    { group: 'sale', action: 'focusCustomer', key: 'F3', display: 'F3', label: 'Seleccionar cliente' },
    { group: 'sale', action: 'pendingCarts', key: 'F4', display: 'F4', label: 'Abrir los carritos en espera' },
    { group: 'sale', action: 'holdSale', key: 'F8', display: 'F8', label: 'Poner la venta en espera' },
    { group: 'sale', action: 'clearCart', key: 'F10', display: 'F10', label: 'Limpiar el carrito' },
    { group: 'system', action: 'closeOverlay', key: 'Escape', display: 'Esc', label: 'Cerrar el modal o la ventana abierta' },
    { group: 'system', action: null, key: 'F11', display: 'F11', label: 'Pantalla completa del navegador' },
]);

/** Keys handled by the POS, mapped to the action they trigger. */
const KEY_TO_ACTION = new Map(
    POS_SHORTCUTS
        .filter((shortcut) => Boolean(shortcut.action))
        .map((shortcut) => [shortcut.key, shortcut.action])
);

/**
 * Resolves a `keydown` event (or any `{ key, ctrlKey, altKey, metaKey, isComposing }`
 * shaped object) to a POS action id. Returns `null` when the POS does not own it.
 *
 * Combinations with Ctrl / Alt / Meta are never hijacked: those belong to the
 * operating system and to the browser.
 *
 * @param {{ key?: string, ctrlKey?: boolean, altKey?: boolean, metaKey?: boolean, isComposing?: boolean }|null} event
 * @returns {string|null}
 */
export function resolvePosShortcut(event) {
    if (!event || typeof event.key !== 'string' || event.key === '') {
        return null;
    }

    if (event.ctrlKey || event.altKey || event.metaKey) {
        return null;
    }

    // A key pressed while an IME is composing is text input, not a command.
    if (event.isComposing) {
        return null;
    }

    return KEY_TO_ACTION.get(event.key) ?? null;
}

/**
 * Shortcuts grouped for display. Keeps the declaration order of `POS_SHORTCUTS`.
 *
 * @returns {Record<string, typeof POS_SHORTCUTS>}
 */
export function groupPosShortcuts() {
    return POS_SHORTCUTS.reduce((groups, shortcut) => {
        (groups[shortcut.group] ??= []).push(shortcut);

        return groups;
    }, {});
}
