import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  convertQuantity,
  normalizeVoiceText,
  parseVoiceCommand,
  parseVoiceCommandList,
  tokenizeVoiceText,
} from '../../../resources/js/Support/voice/parseVoiceCommand.js';

describe('voice dictation parser', () => {
  test('reads a spelled quantity and keeps the presentation of the product', () => {
    const line = parseVoiceCommand('dos cocas de 600');

    assert.deepEqual(line, {
      cantidad: 2,
      unidad: null,
      consulta: 'cocas 600',
      texto: 'dos cocas de 600',
    });
  });

  test('reads a fraction of a weight unit', () => {
    const line = parseVoiceCommand('medio kilo de jitomate');

    assert.equal(line.cantidad, 0.5);
    assert.equal(line.unidad, 'kg');
    assert.equal(line.consulta, 'jitomate');
  });

  test('reads a unit followed by "y medio"', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('kilo y medio de manzana')),
      { cantidad: 1.5, unidad: 'kg', consulta: 'manzana' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('dos kilos y medio de manzana')),
      { cantidad: 2.5, unidad: 'kg', consulta: 'manzana' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('dos y medio kilos de tortilla')),
      { cantidad: 2.5, unidad: 'kg', consulta: 'tortilla' },
    );
  });

  test('reads three quarters of a kilo', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('tres cuartos de kilo de queso')),
      { cantidad: 0.75, unidad: 'kg', consulta: 'queso' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('un cuarto de kilo de jamon')),
      { cantidad: 0.25, unidad: 'kg', consulta: 'jamon' },
    );
  });

  test('reads grams, digits and decimals without losing the unit', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('quinientos gramos de jamón')),
      { cantidad: 500, unidad: 'g', consulta: 'jamon' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('1.5 kilos de tortilla')),
      { cantidad: 1.5, unidad: 'kg', consulta: 'tortilla' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('2,5 litros de leche')),
      { cantidad: 2.5, unidad: 'l', consulta: 'leche' },
    );
  });

  test('reads a dozen and half a dozen as a quantity', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('una docena de huevos')),
      { cantidad: 12, unidad: null, consulta: 'huevos' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('media docena de huevos')),
      { cantidad: 6, unidad: null, consulta: 'huevos' },
    );
  });

  test('reads hundreds and compound numbers', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('treinta y cinco refrescos')),
      { cantidad: 35, unidad: null, consulta: 'refrescos' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('veintiún bolsas')),
      { cantidad: 21, unidad: null, consulta: 'bolsas' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('cien vasos')),
      { cantidad: 100, unidad: null, consulta: 'vasos' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('doscientos cincuenta gramos de jamón')),
      { cantidad: 250, unidad: 'g', consulta: 'jamon' },
    );
  });

  test('ignores the fillers a cashier says around the product', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('quiero dos coca cola de 2 litros por favor')),
      { cantidad: 2, unidad: null, consulta: 'coca cola 2 litros' },
    );

    assert.deepEqual(
      pick(parseVoiceCommand('agrégame una pieza de queso gracias')),
      { cantidad: 1, unidad: 'pza', consulta: 'queso' },
    );
  });

  test('keeps the "de" that belongs to the product name', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('dos aceite de oliva')),
      { cantidad: 2, unidad: null, consulta: 'aceite de oliva' },
    );
  });

  test('defaults to one piece when no quantity is dictated', () => {
    assert.deepEqual(
      pick(parseVoiceCommand('coca cola')),
      { cantidad: 1, unidad: null, consulta: 'coca cola' },
    );
  });

  test('returns null when the fragment carries no product', () => {
    assert.equal(parseVoiceCommand(''), null);
    assert.equal(parseVoiceCommand('   '), null);
    assert.equal(parseVoiceCommand('dos'), null);
    assert.equal(parseVoiceCommand('kilo'), null);
    assert.equal(parseVoiceCommand(null), null);
  });

  test('splits a dictation into one line per product', () => {
    const lines = parseVoiceCommandList('dos cocas de 600, un kilo de jitomate también tres pepsi');

    assert.deepEqual(lines.map(pick), [
      { cantidad: 2, unidad: null, consulta: 'cocas 600' },
      { cantidad: 1, unidad: 'kg', consulta: 'jitomate' },
      { cantidad: 3, unidad: null, consulta: 'pepsi' },
    ]);
  });

  test('splits on "y" only when a new quantity is announced', () => {
    const lines = parseVoiceCommandList('coca y dos pepsi');

    assert.deepEqual(lines.map(pick), [
      { cantidad: 1, unidad: null, consulta: 'coca' },
      { cantidad: 2, unidad: null, consulta: 'pepsi' },
    ]);

    // The "y" of "treinta y cinco" belongs to the number.
    const compound = parseVoiceCommandList('treinta y cinco refrescos y dos bolsas');

    assert.deepEqual(compound.map(pick), [
      { cantidad: 35, unidad: null, consulta: 'refrescos' },
      { cantidad: 2, unidad: null, consulta: 'bolsas' },
    ]);
  });

  test('accepts the list of finals of the recognizer', () => {
    const lines = parseVoiceCommandList(['tres harinas', '   ', 'cuatro panes']);

    assert.deepEqual(lines.map(pick), [
      { cantidad: 3, unidad: null, consulta: 'harinas' },
      { cantidad: 4, unidad: null, consulta: 'panes' },
    ]);
  });

  test('normalizes accents and punctuation the same way the server does', () => {
    assert.equal(normalizeVoiceText('  Azúcar   ESTÁNDAR, 1 Kg. '), 'azucar estandar 1 kg');
    assert.equal(normalizeVoiceText(null), '');
    assert.deepEqual(tokenizeVoiceText('Coca-Cola 600 ml'), ['coca', 'cola', '600', 'ml']);
  });

  test('converts quantities between units of the same magnitude', () => {
    assert.equal(convertQuantity(500, 'g', 'kg'), 0.5);
    assert.equal(convertQuantity(1.5, 'kg', 'g'), 1500);
    assert.equal(convertQuantity(2, 'l', 'ml'), 2000);
    // Different magnitudes and unknown units stay untouched.
    assert.equal(convertQuantity(2, 'kg', 'l'), 2);
    assert.equal(convertQuantity(2, 'pza', 'kg'), 2);
    assert.equal(convertQuantity(2, null, 'kg'), 2);
  });
});

function pick(line) {
  return { cantidad: line.cantidad, unidad: line.unidad, consulta: line.consulta };
}
