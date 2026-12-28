import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  POS_SHORTCUTS,
  groupPosShortcuts,
  resolvePosShortcut,
  shortcutDisplay,
} from '../../../resources/js/Composables/posShortcuts.js';

const press = (key, modifiers = {}) => resolvePosShortcut({ key, ...modifiers });
const alt = (key) => press(key, { altKey: true });

describe('POS shortcuts resolution', () => {
  test('maps every sale function key to its action', () => {
    assert.equal(press('F12'), 'collect');
    assert.equal(press('F2'), 'focusSearch');
    assert.equal(press('F3'), 'focusCustomer');
    assert.equal(press('F4'), 'pendingCarts');
    assert.equal(press('F8'), 'holdSale');
    assert.equal(press('F10'), 'clearCart');
  });

  test('maps every toolbar letter to its action', () => {
    assert.equal(alt('l'), 'orders');
    assert.equal(alt('p'), 'createProduct');
    assert.equal(alt('c'), 'sessionSummary');
    assert.equal(alt('s'), 'togglePosMode');
    assert.equal(alt('t'), 'toggleNumpad');
    assert.equal(alt('k'), 'openScale');
    assert.equal(alt('m'), 'voiceInput');
    assert.equal(alt('v'), 'toggleProductView');
    assert.equal(alt('x'), 'closeSession');
  });

  test('toolbar combos ignore the case the browser reports', () => {
    assert.equal(alt('L'), 'orders');
    assert.equal(alt('V'), 'toggleProductView');
    assert.equal(alt('K'), 'openScale');
  });

  test('escape closes the open overlay', () => {
    assert.equal(press('Escape'), 'closeOverlay');
  });

  test('F11 stays with the browser', () => {
    assert.equal(press('F11'), null);
  });

  test('ignores plain typing so the barcode buffer keeps working', () => {
    for (const key of ['a', 'A', '7', 'Enter', 'Tab', 'Escape2', 'f2', 'escape', '', ' ', 'l', 'p', 'c', 's', 't', 'i', 'k', 'v', 'x', 'L', 'V', 'X']) {
      assert.equal(press(key), null, `expected "${key}" to be ignored`);
    }
  });

  test('never hijacks OS and browser combinations', () => {
    assert.equal(press('F2', { ctrlKey: true }), null);
    assert.equal(press('F2', { altKey: true }), null);
    assert.equal(press('F2', { metaKey: true }), null);
    assert.equal(press('F12', { ctrlKey: true }), null);
    assert.equal(press('F12', { metaKey: true }), null);
    // Ctrl and Meta keep their browser meaning, alone or next to Alt.
    assert.equal(press('l', { ctrlKey: true }), null);
    assert.equal(press('l', { metaKey: true }), null);
    assert.equal(press('l', { ctrlKey: true, altKey: true }), null);
    assert.equal(press('l', { metaKey: true, altKey: true }), null);
    // AltGr arrives as Ctrl + Alt: accented characters must keep working.
    assert.equal(press('l', { ctrlKey: true, altKey: true, shiftKey: true }), null);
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
        press(shortcut.key, shortcut.alt ? { altKey: true } : {}),
        shortcut.action,
        `"${shortcut.display}" should resolve to "${shortcut.action}"`
      );
    }
  });

  test('declares the expected keys without duplicates', () => {
    const combos = POS_SHORTCUTS.map((shortcut) => `${shortcut.alt ? 'alt+' : ''}${shortcut.key}`);

    assert.equal(new Set(combos).size, combos.length);
    assert.deepEqual(
      [...combos].sort(),
      [
        'Escape', 'F10', 'F11', 'F12', 'F2', 'F3', 'F4', 'F8',
        'alt+c', 'alt+k', 'alt+l', 'alt+m', 'alt+p', 'alt+s', 'alt+t', 'alt+v', 'alt+x',
      ]
    );
  });

  test('every entry has the data the help modal renders', () => {
    for (const shortcut of POS_SHORTCUTS) {
      assert.ok(['sale', 'toolbar', 'system'].includes(shortcut.group), `bad group on ${shortcut.key}`);
      assert.equal(typeof shortcut.alt, 'boolean');
      assert.equal(typeof shortcut.display, 'string');
      assert.ok(shortcut.display.length > 0);
      assert.equal(typeof shortcut.label, 'string');
      assert.ok(shortcut.label.length > 0);
    }
  });

  test('groups shortcuts for display, keeping the declared order', () => {
    const groups = groupPosShortcuts();

    assert.deepEqual(Object.keys(groups), ['sale', 'toolbar', 'system']);
    assert.deepEqual(
      groups.sale.map((shortcut) => shortcut.display),
      ['F12', 'F2', 'F3', 'F4', 'F8', 'F10']
    );
    assert.deepEqual(
      groups.toolbar.map((shortcut) => shortcut.display),
      ['Alt + L', 'Alt + P', 'Alt + C', 'Alt + S', 'Alt + T', 'Alt + K', 'Alt + M', 'Alt + V', 'Alt + X']
    );
    assert.deepEqual(
      groups.system.map((shortcut) => shortcut.display),
      ['Esc', 'F11']
    );
    assert.equal(
      groups.sale.length + groups.toolbar.length + groups.system.length,
      POS_SHORTCUTS.length
    );
  });

  test('prints the key of an action for tooltips and menu rows', () => {
    assert.equal(shortcutDisplay('collect'), 'F12');
    assert.equal(shortcutDisplay('toggleProductView'), 'Alt + V');
    assert.equal(shortcutDisplay('closeSession'), 'Alt + X');
    assert.equal(shortcutDisplay(null), '');
    assert.equal(shortcutDisplay('not-an-action'), '');
  });
});
