import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Live feed of the online store orders for the POS terminal.
 *
 * The business broadcasts on a private channel every time a customer places an
 * order or a cashier moves one out of "pendiente", so the terminal announces the
 * work as it arrives and the badge of the orders button stays true to the
 * database without reloading the page.
 *
 * Echo is imported on demand once the app mounts (see bootstrap.js), so the
 * subscription retries until the client exists instead of failing silently.
 *
 * @param {object} options
 * @param {string|null} options.channel Private channel of the business; null without the online store module.
 * @param {Function} [options.onPlaced] Called with the payload of a new order.
 * @param {Function} [options.onStatusChanged] Called when an order changes status.
 * @param {Function} [options.onRemoved] Called when the store discards an unpaid order.
 */
export function useOnlineOrderNotifications({ channel, onPlaced, onStatusChanged, onRemoved }) {
    const isListening = ref(false);

    // Echo lands a moment after the first render: poll for it a few seconds.
    const RETRY_DELAY = 500;
    const MAX_ATTEMPTS = 20;

    let retryTimer = null;
    let attempts = 0;

    const subscribe = () => {
        if (!channel) return;

        if (!window.Echo) {
            if (attempts >= MAX_ATTEMPTS) return;

            attempts += 1;
            retryTimer = window.setTimeout(subscribe, RETRY_DELAY);

            return;
        }

        window.Echo.private(channel)
            // The leading dot keeps the broadcast name as it was sent.
            .listen('.online-order.placed', (event) => onPlaced?.(event))
            .listen('.online-order.status-changed', (event) => onStatusChanged?.(event))
            .listen('.online-order.removed', (event) => onRemoved?.(event));

        isListening.value = true;
    };

    const unsubscribe = () => {
        if (retryTimer) window.clearTimeout(retryTimer);

        retryTimer = null;
        attempts = 0;
        isListening.value = false;

        if (channel && window.Echo) window.Echo.leave(channel);
    };

    onMounted(subscribe);
    onBeforeUnmount(unsubscribe);

    return { isListening };
}
