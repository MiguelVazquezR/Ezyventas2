/**
 * Handoff between the dashboard tour and the point of sale.
 *
 * The first tour ends on the "Punto de venta" menu entry: the merchant has to
 * click it by hand, so the dashboard leaves a session flag behind and the POS
 * screen picks the tour up when it mounts. The flag lives in sessionStorage on
 * purpose: it belongs to this visit and must not follow the user forever.
 */
export const POS_TOUR_PENDING_KEY = 'ez:pos-tour-pending';

export const markPosTourPending = () => {
    try {
        sessionStorage.setItem(POS_TOUR_PENDING_KEY, '1');
    } catch {
        // Private mode can block storage: the POS simply starts without the tour.
    }
};

/** Reads the flag and clears it, so the tour runs only once. */
export const consumePosTourPending = () => {
    try {
        const pending = sessionStorage.getItem(POS_TOUR_PENDING_KEY);

        if (!pending) return false;

        sessionStorage.removeItem(POS_TOUR_PENDING_KEY);

        return true;
    } catch {
        return false;
    }
};

export const clearPosTourPending = () => {
    try {
        sessionStorage.removeItem(POS_TOUR_PENDING_KEY);
    } catch {
        // Nothing to clean when storage is unavailable.
    }
};
