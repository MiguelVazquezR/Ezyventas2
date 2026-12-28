import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  VOICE_ROW_ADDED,
  VOICE_ROW_DISMISSED,
  VOICE_ROW_RESOLVED,
  addableVoiceRows,
  buildVoiceReviewRows,
  confirmVoiceRows,
  dismissVoiceRow,
  isVoiceReviewComplete,
  openVoiceRows,
  reopenVoiceRow,
  resolveVoiceRow,
  voiceRowPayload,
} from '../../../resources/js/Support/voice/voiceReview.js';

const product = (id, name) => ({ id, name, price: 18.5, stock: 10 });

const autoResult = {
  texto: 'dos cocas de 600',
  consulta: 'cocas 600',
  cantidad: 2,
  unidad: null,
  status: 'auto',
  confidence: 0.9,
  requires_variant: false,
  product: product(1, 'Coca-Cola 600 ml'),
  options: [],
};

const reviewResult = {
  texto: 'cocas',
  consulta: 'cocas',
  cantidad: 3,
  unidad: null,
  status: 'review',
  confidence: 0.9,
  requires_variant: false,
  product: product(1, 'Coca-Cola 600 ml'),
  options: [
    { confidence: 0.9, product: product(1, 'Coca-Cola 600 ml') },
    { confidence: 0.88, product: product(2, 'Coca-Cola 600 ml zero') },
  ],
};

const missingResult = {
  texto: 'bateria para coche',
  consulta: 'bateria para coche',
  cantidad: 1,
  unidad: null,
  status: 'missing',
  confidence: 0,
  requires_variant: false,
  product: null,
  options: [],
};

describe('voice review rows', () => {
  test('builds one row per server line, keeping the dictation text', () => {
    const rows = buildVoiceReviewRows([autoResult, reviewResult, missingResult]);

    assert.equal(rows.length, 3);
    assert.deepEqual(rows.map((row) => row.key), ['voice-row-0', 'voice-row-1', 'voice-row-2']);
    assert.equal(rows[0].texto, 'dos cocas de 600');
    assert.equal(rows[0].cantidad, 2);
    assert.equal(rows[1].status, 'review');
    assert.equal(rows[1].options.length, 2);
    assert.equal(rows[2].status, 'missing');
    assert.equal(rows[2].product, null);
    assert.equal(rows[0].chosenProduct, null);
  });

  test('never trusts a missing quantity or a product-less line', () => {
    const rows = buildVoiceReviewRows([
      { ...autoResult, cantidad: 0 },
      { ...autoResult, cantidad: 'dos', status: 'auto' },
      { ...autoResult, product: null, status: 'auto' },
    ]);

    assert.equal(rows[0].cantidad, 1);
    assert.equal(rows[1].cantidad, 1);
    // Without a product the line can only be missing, whatever the server said.
    assert.equal(rows[2].status, 'missing');
    assert.equal(voiceRowPayload(rows[2]), null);
  });

  test('tolerates an empty or malformed answer', () => {
    assert.deepEqual(buildVoiceReviewRows(null), []);
    assert.deepEqual(buildVoiceReviewRows(undefined), []);
    assert.deepEqual(buildVoiceReviewRows('nope'), []);
  });

  test('only the automatic lines are ready to be added', () => {
    const rows = buildVoiceReviewRows([autoResult, reviewResult, missingResult]);

    assert.deepEqual(addableVoiceRows(rows).map((row) => row.key), ['voice-row-0']);
    assert.deepEqual(openVoiceRows(rows).map((row) => row.key), ['voice-row-1', 'voice-row-2']);
  });

  test('picking an option makes the row addable with the chosen product and the dicted quantity', () => {
    const rows = buildVoiceReviewRows([reviewResult]);
    const picked = resolveVoiceRow(rows, 'voice-row-0', product(2, 'Coca-Cola 600 ml zero'));

    assert.equal(picked[0].status, VOICE_ROW_RESOLVED);
    assert.equal(picked[0].chosenProduct.id, 2);
    // The matcher guess is kept, only the choice changes.
    assert.equal(picked[0].product.id, 1);
    assert.deepEqual(voiceRowPayload(picked[0]), {
      product: product(2, 'Coca-Cola 600 ml zero'),
      quantity: 3,
    });
    assert.deepEqual(addableVoiceRows(picked).map((row) => row.key), ['voice-row-0']);
    assert.deepEqual(openVoiceRows(picked), []);
  });

  test('resolving an unknown key leaves the rows untouched', () => {
    const rows = buildVoiceReviewRows([reviewResult]);
    const next = resolveVoiceRow(rows, 'not-a-row', product(2, 'Otra'));

    assert.deepEqual(next, rows);
  });

  test('a resolved row can go back to review to pick another option', () => {
    const picked = resolveVoiceRow(
      buildVoiceReviewRows([reviewResult]),
      'voice-row-0',
      product(2, 'Coca-Cola 600 ml zero'),
    );

    const reopened = reopenVoiceRow(picked, 'voice-row-0');

    assert.equal(reopened[0].status, 'review');
    assert.equal(reopened[0].chosenProduct, null);
    assert.deepEqual(addableVoiceRows(reopened), []);
    assert.deepEqual(openVoiceRows(reopened).map((row) => row.key), ['voice-row-0']);

    // An automatic row is never reopened: there was nothing to choose.
    const auto = buildVoiceReviewRows([autoResult]);
    assert.deepEqual(reopenVoiceRow(auto, 'voice-row-0'), auto);
  });

  test('confirming adds every ready row once', () => {
    const rows = resolveVoiceRow(
      buildVoiceReviewRows([autoResult, reviewResult, missingResult]),
      'voice-row-1',
      product(2, 'Coca-Cola 600 ml zero'),
    );

    const first = confirmVoiceRows(rows);

    assert.equal(first.payloads.length, 2);
    assert.deepEqual(first.payloads[0], { product: product(1, 'Coca-Cola 600 ml'), quantity: 2 });
    assert.deepEqual(first.payloads[1], { product: product(2, 'Coca-Cola 600 ml zero'), quantity: 3 });
    assert.equal(first.rows[0].status, VOICE_ROW_ADDED);
    assert.equal(first.rows[1].status, VOICE_ROW_ADDED);
    // The missing line is not touched: it still waits for a decision.
    assert.equal(first.rows[2].status, 'missing');
    assert.equal(isVoiceReviewComplete(first.rows), false);

    // Pressing the button again must not duplicate the cart lines.
    const second = confirmVoiceRows(first.rows);
    assert.deepEqual(second.payloads, []);
  });

  test('dismissing a missing row completes the review', () => {
    const rows = confirmVoiceRows(buildVoiceReviewRows([autoResult, missingResult])).rows;
    const done = dismissVoiceRow(rows, 'voice-row-1');

    assert.equal(done[1].status, VOICE_ROW_DISMISSED);
    assert.equal(isVoiceReviewComplete(done), true);
  });

  test('an empty review is never complete', () => {
    assert.equal(isVoiceReviewComplete([]), false);
    assert.equal(isVoiceReviewComplete(null), false);
  });

  test('converts the dicted unit to the unit the product is sold in', () => {
    const grams = buildVoiceReviewRows([
      { ...autoResult, cantidad: 500, unidad: 'g', product: { ...product(9, 'Jitomate'), measure_unit: 'Kg' } },
    ])[0];

    assert.deepEqual(voiceRowPayload(grams).quantity, 0.5);

    // A product without a weight unit keeps the dicted number untouched.
    const pieces = buildVoiceReviewRows([
      { ...autoResult, cantidad: 250, unidad: 'g', product: product(10, 'Servilletas') },
    ])[0];

    assert.equal(voiceRowPayload(pieces).quantity, 250);
  });
});
