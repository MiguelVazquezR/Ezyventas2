import { onMounted, onUnmounted } from 'vue';
import axios from 'axios';

/** How often the open tab refreshes its session on the server. */
const PING_INTERVAL_MS = 5 * 60 * 1000;

/** A tab that comes back to front pings only when the last one is this old. */
const MIN_GAP_MS = 60 * 1000;

/**
 * Keeps the authenticated session fresh while the app stays open.
 *
 * The POS is used for a whole shift and the cashier may leave it idle for
 * hours; an inactivity timeout would sign them out in the middle of a sale.
 * Every request through the web middleware refreshes `last_activity` on the
 * session, so this silent ping is enough to keep it alive. Nothing is rendered
 * and nothing is shown to the user.
 *
 * Background tabs throttle timers, but browsers still fire them about once a
 * minute, so the interval holds even when the window is not in front.
 */
export function useSessionKeepAlive(intervalMs = PING_INTERVAL_MS) {
    let timerId = null;
    let lastPingAt = 0;

    const ping = async () => {
        lastPingAt = Date.now();

        try {
            await axios.get(route('session.keep-alive'), {
                // A session that already expired must not surface as an error:
                // the next user action handles the redirect to the login.
                validateStatus: () => true,
            });
        } catch {
            // Offline: the next ping retries quietly.
        }
    };

    const handleVisibilityChange = () => {
        if (document.visibilityState !== 'visible') return;
        if (Date.now() - lastPingAt < MIN_GAP_MS) return;

        ping();
    };

    onMounted(() => {
        // Mounting the layout came right after a page load, so the session is
        // already fresh; the first ping waits a full interval.
        lastPingAt = Date.now();
        timerId = window.setInterval(ping, intervalMs);
        document.addEventListener('visibilitychange', handleVisibilityChange);
    });

    onUnmounted(() => {
        if (timerId !== null) window.clearInterval(timerId);
        timerId = null;
        document.removeEventListener('visibilitychange', handleVisibilityChange);
    });
}
