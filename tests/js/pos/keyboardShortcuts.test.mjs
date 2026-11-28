import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  POS_SHORTCUTS,
  groupPosShortcuts,
  resolvePosShortcut,
} from '../../../resources/js/Composables/posShortcuts.js';

const press = (key, modifiers = {}) => resolvePosShortcut({ key, ...modifiers });

describe('POS shortcuts resolution', () => {
  test('maps every sale function key to its action', () => {
    assert.equal(press('F12'), 'collect');
    assert.equal(press('F2'), 'focusSearch');
    assert.equal(press('F3'), 'focusCustomer');
    assert.equal(press('F4'), 'pendingCarts');
    assert.equal(press('F8'), 'holdSale');
    assert.equal(press('F10'), 'clearCart');
  });

  test('escape closes the open overlay', () => {
    assert.equal(press('Escape'), 'closeOverlay');
  });

  test('F11 stays with the browser', () => {
    assert.equal(press('F11'), null);
  });

  test('ignores plain typing so the barcode buffer keeps working', () => {
    for (const key of ['a', 'A', '7', 'Enter', 'Tab', 'Escape2', 'f2', 'escape', '', ' ']) {
      assert.equal(press(key), null, `expected "${key}" to be ignored`);
    }
  });

  test('never hijacks OS and browser combinations', () => {
    assert.equal(press('F2', { ctrlKey: true }), null);
    assert.equal(press('F2', { altKey: true }), null);
    assert.equal(press('F2', { metaKey: true }), null);
    assert.equal(press('F12', { ctrlKey: true }), null);
    assert.equal(press('F12', { metaKey: true }), null);
    // Shift is not a command modifier here, the function keys still work.
    assert.equal(press('F2', { shiftKey: true }), 'focusSearch');
  });

  test('ignores keys produced while an IME is composing', () => {
    assert.equal(press('F2', { isComposing: true }), null);
  });

  test('tolerates missing or malformed events', () => {
    assert.equal(resolvePosShortcut(null), null);
    assert.equal(resolvePosShortcut(undefined), null);
    assert.equal(resolvePosShortcut({}), null);
    assert.equal(resolvePosShortcut({ key: null }), null);
    assert.equal(resolvePosShortcut({ key: 2 }), null);
  });
});

describe('POS shortcuts catalogue', () => {
  test('every catalogue entry resolves to the action it advertises', () => {
    for (const shortcut of POS_SHORTCUTS) {
      assert.equal(
        press(shortcut.key),
        shortcut.action,
        `"${shortcut.display}" should resolve to "${shortcut.action}"`
      );
    }
  });

  test('declares the expected keys without duplicates', () => {
    const keys = POS_SHORTCUTS.map((shortcut) => shortcut.key);

    assert.equal(new Set(keys).size, keys.length);
    assert.deepEqual(
      [...keys].sort(),
      ['Escape', 'F10', 'F11', 'F12', 'F2', 'F3', 'F4', 'F8']
    );
  });

  test('every entry has the data the help modal renders', () => {
    for (const shortcut of POS_SHORTCUTS) {
      assert.ok(['sale', 'system'].includes(shortcut.group), `bad group on ${shortcut.key}`);
      assert.equal(typeof shortcut.display, 'string');
      assert.ok(shortcut.display.length > 0);
      assert.equal(typeof shortcut.label, 'string');
      assert.ok(shortcut.label.length > 0);
    }
  });

  test('groups shortcuts for display, keeping the declared order', () => {
    const groups = groupPosShortcuts();

    assert.deepEqual(Object.keys(groups), ['sale', 'system']);
    assert.deepEqual(
      groups.sale.map((shortcut) => shortcut.display),
      ['F12', 'F2', 'F3', 'F4', 'F8', 'F10']
    );
    assert.deepEqual(
      groups.system.map((shortcut) => shortcut.display),
      ['Esc', 'F11']
    );
    assert.equal(groups.sale.length + groups.system.length, POS_SHORTCUTS.length);
  });
});
