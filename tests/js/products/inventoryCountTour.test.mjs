import test, { afterEach, describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    INVENTORY_COUNT_TOUR_KEY,
    hasSeenInventoryCountTour,
    markInventoryCountTourSeen,
} from '../../../resources/js/Composables/inventoryCountTour.js';

/** In-memory storage with the same interface the tour flag uses. */
const memoryStorage = () => {
    const data = new Map();

    return {
        getItem: (key) => (data.has(key) ? data.get(key) : null),
        setItem: (key, value) => { data.set(key, String(value)); },
    };
};

describe('inventory count tour flag', () => {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage');

    afterEach(() => {
        if (original) Object.defineProperty(globalThis, 'localStorage', original);
        else delete globalThis.localStorage;
    });

    test('a fresh browser has not seen the tour', () => {
        globalThis.localStorage = memoryStorage();

        assert.equal(hasSeenInventoryCountTour(), false);
    });

    test('marking the tour keeps it from opening again', () => {
        const storage = memoryStorage();

        globalThis.localStorage = storage;
        markInventoryCountTourSeen();

        assert.equal(storage.getItem(INVENTORY_COUNT_TOUR_KEY), '1');
        assert.equal(hasSeenInventoryCountTour(), true);
    });

    test('storage that throws never breaks the screen', () => {
        globalThis.localStorage = {
            getItem: () => { throw new Error('blocked'); },
            setItem: () => { throw new Error('blocked'); },
        };

        assert.equal(hasSeenInventoryCountTour(), false);
        assert.doesNotThrow(() => markInventoryCountTourSeen());
    });

    test('a missing storage reads as a first visit', () => {
        delete globalThis.localStorage;

        assert.equal(hasSeenInventoryCountTour(), false);
        assert.doesNotThrow(() => markInventoryCountTourSeen());
    });
});
