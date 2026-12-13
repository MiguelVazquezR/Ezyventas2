/**
 * First-visit flag for the inventory count mini tour.
 *
 * The tour explains the screen in four steps and is walked by hand, so it runs
 * once per browser and the merchant can replay it from the help button. The
 * flag lives in localStorage on purpose: no request, no schema and no server
 * state are needed to remember that this merchant already saw the walk.
 */
export const INVENTORY_COUNT_TOUR_KEY = 'ez:inventory-count-tour-seen';

/** Storage handle, or null when the browser blocks it (private mode). */
const storage = () => {
    try {
        return globalThis.localStorage ?? null;
    } catch {
        return null;
    }
};

/** Has this browser already walked through the count screen? */
export const hasSeenInventoryCountTour = () => {
    try {
        return storage()?.getItem(INVENTORY_COUNT_TOUR_KEY) === '1';
    } catch {
        // A storage that throws on read is treated as a first visit.
        return false;
    }
};

/** Remembers the walk, so it only opens by itself on the first visit. */
export const markInventoryCountTourSeen = () => {
    try {
        storage()?.setItem(INVENTORY_COUNT_TOUR_KEY, '1');
    } catch {
        // Nothing to remember when storage is unavailable.
    }
};
