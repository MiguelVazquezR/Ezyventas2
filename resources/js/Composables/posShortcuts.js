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
 * `alt` marks the combos that need the Alt key (the toolbar actions); everything
 * else is a plain key. `display` is the exact text the UI prints, so tooltips,
 * menu rows and the help modal are always rendered from the same label.
 *
 * This module is intentionally framework free (no Vue, no DOM) so it can be
 * unit tested with `node --test`.
 */

export const POS_SHORTCUTS = Object.freeze([
    { group: 'sale', action: 'collect', key: 'F12', alt: false, display: 'F12', label: 'Cobrar la venta actual' },
    { group: 'sale', action: 'focusSearch', key: 'F2', alt: false, display: 'F2', label: 'Buscar un producto o escanear un código' },
    { group: 'sale', action: 'focusCustomer', key: 'F3', alt: false, display: 'F3', label: 'Seleccionar cliente' },
    { group: 'sale', action: 'pendingCarts', key: 'F4', alt: false, display: 'F4', label: 'Abrir los carritos en espera' },
    { group: 'sale', action: 'holdSale', key: 'F8', alt: false, display: 'F8', label: 'Poner la venta en espera' },
    { group: 'sale', action: 'clearCart', key: 'F10', alt: false, display: 'F10', label: 'Limpiar el carrito' },
    // The toolbar actions use Alt + letter so they never collide with the
    // barcode buffer, which only listens to plain keys.
    { group: 'toolbar', action: 'orders', key: 'l', alt: true, display: 'Alt + L', label: 'Abrir los pedidos (mostrador y tienda en línea)' },
    { group: 'toolbar', action: 'createProduct', key: 'p', alt: true, display: 'Alt + P', label: 'Agregar un producto al catálogo' },
    { group: 'toolbar', action: 'sessionSummary', key: 'c', alt: true, display: 'Alt + C', label: 'Abrir el resumen de la sesión' },
    { group: 'toolbar', action: 'togglePosMode', key: 's', alt: true, display: 'Alt + S', label: 'Cambiar entre retail y comandas' },
    { group: 'toolbar', action: 'toggleNumpad', key: 't', alt: true, display: 'Alt + T', label: 'Activar o desactivar el teclado virtual' },
    { group: 'toolbar', action: 'openScale', key: 'k', alt: true, display: 'Alt + K', label: 'Abrir los productos a granel' },
    { group: 'toolbar', action: 'voiceInput', key: 'm', alt: true, display: 'Alt + M', label: 'Dictar productos con la voz' },
    { group: 'toolbar', action: 'toggleProductView', key: 'v', alt: true, display: 'Alt + V', label: 'Cambiar entre cuadrícula y lista' },
    { group: 'toolbar', action: 'closeSession', key: 'x', alt: true, display: 'Alt + X', label: 'Cerrar la caja y hacer el corte de turno' },
    { group: 'system', action: 'closeOverlay', key: 'Escape', alt: false, display: 'Esc', label: 'Cerrar el modal o la ventana abierta' },
    { group: 'system', action: null, key: 'F11', alt: false, display: 'F11', label: 'Pantalla completa del navegador' },
]);

/** Plain keys (no modifier) handled by the POS, mapped to the action they trigger. */
const KEY_TO_ACTION = new Map(
    POS_SHORTCUTS
        .filter((shortcut) => Boolean(shortcut.action) && !shortcut.alt)
        .map((shortcut) => [shortcut.key, shortcut.action])
);

/**
 * Alt combinations, keyed by the lower-case letter: the browser reports the
 * character, not the position, and it keeps the match case-insensitive.
 */
const ALT_KEY_TO_ACTION = new Map(
    POS_SHORTCUTS
        .filter((shortcut) => Boolean(shortcut.action) && shortcut.alt)
        .map((shortcut) => [shortcut.key.toLowerCase(), shortcut.action])
);

/** Action id → catalogue entry, so the UI never hard-codes a key label. */
const ACTION_TO_SHORTCUT = new Map(
    POS_SHORTCUTS
        .filter((shortcut) => Boolean(shortcut.action))
        .map((shortcut) => [shortcut.action, shortcut])
);

/**
 * Resolves a `keydown` event (or any `{ key, ctrlKey, altKey, metaKey, isComposing }`
 * shaped object) to a POS action id. Returns `null` when the POS does not own it.
 *
 * Ctrl and Meta are never hijacked: those belong to the operating system and to
 * the browser. Alt only resolves the combos that the catalogue declares, so
 * Alt + F2 keeps reaching the operating system. AltGr arrives as Ctrl + Alt and
 * is therefore ignored too, which keeps accented characters working.
 *
 * @param {{ key?: string, ctrlKey?: boolean, altKey?: boolean, metaKey?: boolean, isComposing?: boolean }|null} event
 * @returns {string|null}
 */
export function resolvePosShortcut(event) {
    if (!event || typeof event.key !== 'string' || event.key === '') {
        return null;
    }

    if (event.ctrlKey || event.metaKey) {
        return null;
    }

    // A key pressed while an IME is composing is text input, not a command.
    if (event.isComposing) {
        return null;
    }

    if (event.altKey) {
        return ALT_KEY_TO_ACTION.get(event.key.toLowerCase()) ?? null;
    }

    return KEY_TO_ACTION.get(event.key) ?? null;
}

/**
 * Label of the key that runs an action, ready to be printed in a tooltip or a
 * menu row ("Alt + V", "F12"...). Returns an empty string for unknown actions.
 *
 * @param {string|null} action
 * @returns {string}
 */
export function shortcutDisplay(action) {
    return ACTION_TO_SHORTCUT.get(action)?.display ?? '';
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
