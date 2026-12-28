import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  normalizeVoiceText,
  parseVoiceCommand,
  parseVoiceCommandList,
  tokenizeVoiceText,
} from '../../../resources/js/Support/voice/parseVoiceCommand.js';

describe('voice dictation parser', () => {
  test('returns the product of a plain dictation', () => {
    assert.deepEqual(parseVoiceCommand('coca cola'), {
      consulta: 'coca cola',
      texto: 'coca cola',
    });
  });

  test('never returns an amount: the dictation names the product only', () => {
    const line = parseVoiceCommand('dos cocas de 600');

    assert.deepEqual(Object.keys(line).sort(), ['consulta', 'texto']);
    assert.equal(line.consulta, 'cocas 600');
  });

  test('drops a number said in front of the product as noise', () => {
    assert.equal(parseVoiceCommand('una coca cola').consulta, 'coca cola');
    assert.equal(parseVoiceCommand('veintiún bolsas').consulta, 'bolsas');
    assert.equal(parseVoiceCommand('cien vasos').consulta, 'vasos');
    assert.equal(parseVoiceCommand('treinta y cinco refrescos').consulta, 'refrescos');
    assert.equal(parseVoiceCommand('doscientos cincuenta gramos de jamón').consulta, 'jamon');
    assert.equal(parseVoiceCommand('1.5 kilos de tortilla').consulta, 'tortilla');
  });

  test('drops a measure said in front of the product as noise', () => {
    assert.equal(parseVoiceCommand('medio kilo de jitomate').consulta, 'jitomate');
    assert.equal(parseVoiceCommand('un cuarto de kilo de jamon').consulta, 'jamon');
    assert.equal(parseVoiceCommand('tres cuartos de kilo de queso').consulta, 'queso');
    assert.equal(parseVoiceCommand('quinientos gramos de jamón').consulta, 'jamon');
    assert.equal(parseVoiceCommand('2,5 litros de leche').consulta, 'leche');
    assert.equal(parseVoiceCommand('una docena de huevos').consulta, 'huevos');
    assert.equal(parseVoiceCommand('media docena de huevos').consulta, 'huevos');
  });

  test('drops a fraction said after the measure', () => {
    assert.equal(parseVoiceCommand('kilo y medio de manzana').consulta, 'manzana');
    assert.equal(parseVoiceCommand('dos kilos y medio de manzana').consulta, 'manzana');
    assert.equal(parseVoiceCommand('dos y medio kilos de tortilla').consulta, 'tortilla');
  });

  test('keeps the presentation of the product', () => {
    assert.equal(parseVoiceCommand('coca cola 600').consulta, 'coca cola 600');
    assert.equal(parseVoiceCommand('coca cola de 2 litros').consulta, 'coca cola 2 litros');
    assert.equal(parseVoiceCommand('agua de 1 litro').consulta, 'agua 1 litro');
  });

  test('keeps the "de" that belongs to the product name', () => {
    assert.equal(parseVoiceCommand('dos aceite de oliva').consulta, 'aceite de oliva');
    assert.equal(parseVoiceCommand('aceite de oliva').consulta, 'aceite de oliva');
  });

  test('ignores the fillers a cashier says around the product', () => {
    assert.equal(parseVoiceCommand('quiero coca cola por favor').consulta, 'coca cola');
    assert.equal(
      parseVoiceCommand('quiero dos coca cola de 2 litros por favor').consulta,
      'coca cola 2 litros',
    );
    assert.equal(parseVoiceCommand('agrégame una pieza de queso gracias').consulta, 'queso');
  });

  test('returns null when the fragment carries no product', () => {
    assert.equal(parseVoiceCommand(''), null);
    assert.equal(parseVoiceCommand('   '), null);
    assert.equal(parseVoiceCommand('dos'), null);
    assert.equal(parseVoiceCommand('kilo'), null);
    assert.equal(parseVoiceCommand('medio kilo de'), null);
    assert.equal(parseVoiceCommand(null), null);
  });

  test('keeps the text the recognizer heard in every line', () => {
    assert.equal(parseVoiceCommand('  Dos Cocas de 600  ').texto, 'Dos Cocas de 600');
  });

  test('splits a dictation into one line per product', () => {
    const lines = parseVoiceCommandList('dos cocas de 600, un kilo de jitomate también tres pepsi');

    assert.deepEqual(lines.map((line) => line.consulta), ['cocas 600', 'jitomate', 'pepsi']);
  });

  test('splits on "y" only when a number introduces another product', () => {
    const lines = parseVoiceCommandList('coca y dos pepsi');

    assert.deepEqual(lines.map((line) => line.consulta), ['coca', 'pepsi']);

    // The "y" of "treinta y cinco" belongs to the number.
    const compound = parseVoiceCommandList('treinta y cinco refrescos y dos bolsas');

    assert.deepEqual(compound.map((line) => line.consulta), ['refrescos', 'bolsas']);

    // A product name may carry its own "y": it is never split.
    const named = parseVoiceCommandList('café y leche');

    assert.deepEqual(named.map((line) => line.consulta), ['cafe y leche']);
  });

  test('accepts the list of finals of the recognizer', () => {
    const lines = parseVoiceCommandList(['tres harinas', '   ', 'cuatro panes']);

    assert.deepEqual(lines.map((line) => line.consulta), ['harinas', 'panes']);
  });

  test('normalizes accents and punctuation the same way the server does', () => {
    assert.equal(normalizeVoiceText('  Azúcar   ESTÁNDAR, 1 Kg. '), 'azucar estandar 1 kg');
    assert.equal(normalizeVoiceText(null), '');
    assert.deepEqual(tokenizeVoiceText('Coca-Cola 600 ml'), ['coca', 'cola', '600', 'ml']);
  });
});
