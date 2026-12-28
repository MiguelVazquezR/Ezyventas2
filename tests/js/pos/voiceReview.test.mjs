import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  VOICE_ROW_ADDED,
  VOICE_ROW_DISMISSED,
  VOICE_ROW_RESOLVED,
  addableVoiceRows,
  appendVoiceRows,
  buildVoiceReviewRows,
  confirmVoiceRows,
  dismissVoiceRow,
  isVoiceReviewComplete,
  openVoiceRows,
  reopenVoiceRow,
  resolveVoiceRow,
  rowQuantityFloor,
  rowVariant,
  setVoiceRowQuantity,
  variantLabel,
  voiceRowPayload,
} from '../../../resources/js/Support/voice/voiceReview.js';

const product = (id, name) => ({ id, name, price: 18.5, stock: 10 });

const autoResult = {
  texto: 'coca cola 600',
  consulta: 'coca cola 600',
  status: 'auto',
  confidence: 0.9,
  requires_variant: false,
  product: product(1, 'Coca-Cola 600 ml'),
  options: [],
};

const reviewResult = {
  texto: 'cocas',
  consulta: 'cocas',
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
    assert.equal(rows[0].texto, 'coca cola 600');
    assert.equal(rows[1].status, 'review');
    assert.equal(rows[1].options.length, 2);
    assert.equal(rows[2].status, 'missing');
    assert.equal(rows[2].product, null);
    assert.equal(rows[0].chosenProduct, null);
  });

  test('starts every row at one, whatever amount the answer carries', () => {
    const rows = buildVoiceReviewRows([
      { ...autoResult, cantidad: 2 },
      { ...autoResult, cantidad: 0 },
      { ...autoResult, cantidad: 'dos' },
    ]);

    assert.deepEqual(rows.map((row) => row.cantidad), [1, 1, 1]);
    // The row carries no unit either: the amount is set in the row itself.
    assert.equal('unidad' in rows[0], false);
  });

  test('never trusts a product-less line', () => {
    const rows = buildVoiceReviewRows([{ ...autoResult, product: null, status: 'auto' }]);

    // Without a product the line can only be missing, whatever the server said.
    assert.equal(rows[0].status, 'missing');
    assert.equal(voiceRowPayload(rows[0]), null);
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

  test('picking an option makes the row addable with the chosen product and a single piece', () => {
    const rows = buildVoiceReviewRows([reviewResult]);
    const picked = resolveVoiceRow(rows, 'voice-row-0', product(2, 'Coca-Cola 600 ml zero'));

    assert.equal(picked[0].status, VOICE_ROW_RESOLVED);
    assert.equal(picked[0].chosenProduct.id, 2);
    // The matcher guess is kept, only the choice changes.
    assert.equal(picked[0].product.id, 1);
    assert.deepEqual(voiceRowPayload(picked[0]), {
      product: product(2, 'Coca-Cola 600 ml zero'),
      quantity: 1,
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
    assert.deepEqual(first.payloads[0], { product: product(1, 'Coca-Cola 600 ml'), quantity: 1 });
    assert.deepEqual(first.payloads[1], { product: product(2, 'Coca-Cola 600 ml zero'), quantity: 1 });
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

  test('puts the newest dictation at the top of the list with fresh keys', () => {
    const first = appendVoiceRows([], buildVoiceReviewRows([autoResult]));
    const second = appendVoiceRows(first, buildVoiceReviewRows([missingResult]));

    assert.deepEqual(second.map((row) => row.key), ['voice-row-0', 'voice-row-1']);
    // The last thing the cashier said is the first line on screen.
    assert.equal(second[0].status, 'missing');
    assert.equal(second[1].texto, 'coca cola 600');
  });

  test('keeps the spoken order inside a single dictation', () => {
    const rows = appendVoiceRows([], buildVoiceReviewRows([
      autoResult,
      { ...autoResult, texto: 'coca cola zero', product: product(2, 'Coca-Cola 600 ml zero') },
    ]));

    assert.deepEqual(rows.map((row) => row.product.id), [1, 2]);
  });

  test('moves a repeated product to the top when it is merged', () => {
    const base = appendVoiceRows([], buildVoiceReviewRows([autoResult]));
    const withZero = appendVoiceRows(base, buildVoiceReviewRows([
      { ...autoResult, texto: 'coca cola zero', product: product(2, 'Coca-Cola 600 ml zero') },
    ]));

    const repeated = appendVoiceRows(withZero, buildVoiceReviewRows([
      { ...autoResult, texto: 'coca cola 600' },
    ]));

    assert.deepEqual(repeated.map((row) => row.product.id), [1, 2]);
    assert.equal(repeated[0].cantidad, 2);
    assert.equal(repeated[0].texto, 'coca cola 600 + coca cola 600');
  });

  test('merges a product the cashier repeats into a single row', () => {
    const rows = appendVoiceRows(
      appendVoiceRows([], buildVoiceReviewRows([autoResult])),
      buildVoiceReviewRows([{ ...autoResult, texto: 'otra coca cola 600' }]),
    );

    assert.equal(rows.length, 1);
    assert.equal(rows[0].cantidad, 2);
    assert.equal(rows[0].texto, 'coca cola 600 + otra coca cola 600');
    assert.deepEqual(voiceRowPayload(rows[0]), {
      product: product(1, 'Coca-Cola 600 ml'),
      quantity: 2,
    });
  });

  test('merges into the row the cashier already resolved', () => {
    const picked = resolveVoiceRow(
      buildVoiceReviewRows([reviewResult]),
      'voice-row-0',
      product(2, 'Coca-Cola 600 ml zero'),
    );
    const zero = { ...autoResult, texto: 'coca cola zero', product: product(2, 'Coca-Cola 600 ml zero') };

    const rows = appendVoiceRows(picked, buildVoiceReviewRows([zero]));

    assert.equal(rows.length, 1);
    assert.equal(rows[0].status, VOICE_ROW_RESOLVED);
    assert.equal(rows[0].chosenProduct.id, 2);
    assert.deepEqual(voiceRowPayload(rows[0]), {
      product: product(2, 'Coca-Cola 600 ml zero'),
      quantity: 2,
    });
  });

  test('keeps ambiguous and missing lines on their own', () => {
    const rows = appendVoiceRows(
      appendVoiceRows([], buildVoiceReviewRows([reviewResult, missingResult])),
      buildVoiceReviewRows([reviewResult, missingResult]),
    );

    assert.equal(rows.length, 4);
    assert.deepEqual(rows.map((row) => row.key), [
      'voice-row-0',
      'voice-row-1',
      'voice-row-2',
      'voice-row-3',
    ]);
  });

  test('tolerates an empty dictation or an empty list', () => {
    assert.deepEqual(appendVoiceRows(null, buildVoiceReviewRows([autoResult])).length, 1);
    assert.deepEqual(appendVoiceRows(buildVoiceReviewRows([autoResult]), null).length, 1);
    assert.deepEqual(appendVoiceRows(null, null), []);
  });

});

describe('voice quantity', () => {
  const bulkResult = {
    ...autoResult,
    product: { ...product(9, 'Jitomate'), is_bulk: true, measure_unit: 'Kg' },
  };

  test('the cashier sets the amount of a row by hand', () => {
    const rows = setVoiceRowQuantity(buildVoiceReviewRows([autoResult]), 'voice-row-0', 4);

    assert.equal(rows[0].cantidad, 4);
    assert.deepEqual(voiceRowPayload(rows[0]), {
      product: product(1, 'Coca-Cola 600 ml'),
      quantity: 4,
    });
  });

  test('accepts fractions of a product sold in bulk', () => {
    const rows = setVoiceRowQuantity(buildVoiceReviewRows([bulkResult]), 'voice-row-0', 0.25);

    assert.equal(rowQuantityFloor(buildVoiceReviewRows([bulkResult])[0]), 0.001);
    assert.equal(rows[0].cantidad, 0.25);
    assert.equal(voiceRowPayload(rows[0]).quantity, 0.25);
  });

  test('never goes below one piece of a product sold by piece', () => {
    const rows = buildVoiceReviewRows([autoResult]);

    assert.equal(rowQuantityFloor(rows[0]), 1);
    assert.equal(setVoiceRowQuantity(rows, 'voice-row-0', 0.5)[0].cantidad, 1);
  });

  test('ignores an amount that cannot be sold', () => {
    const rows = buildVoiceReviewRows([autoResult]);

    for (const value of [0, -3, 'dos', null, undefined, Number.NaN]) {
      assert.equal(setVoiceRowQuantity(rows, 'voice-row-0', value)[0].cantidad, 1);
    }
  });

  test('rounds the amount to the three decimals of the cart', () => {
    const rows = setVoiceRowQuantity(buildVoiceReviewRows([bulkResult]), 'voice-row-0', 0.12345);

    assert.equal(rows[0].cantidad, 0.123);
  });

  test('never changes a row already added or dismissed', () => {
    const added = confirmVoiceRows(buildVoiceReviewRows([autoResult])).rows;
    const dismissed = dismissVoiceRow(buildVoiceReviewRows([missingResult]), 'voice-row-0');

    assert.equal(setVoiceRowQuantity(added, 'voice-row-0', 5)[0].cantidad, 1);
    assert.equal(setVoiceRowQuantity(dismissed, 'voice-row-0', 5)[0].cantidad, 1);
  });

  test('keeps the amount when the cashier picks the option of the row', () => {
    let rows = setVoiceRowQuantity(buildVoiceReviewRows([reviewResult]), 'voice-row-0', 3);
    rows = resolveVoiceRow(rows, 'voice-row-0', product(2, 'Coca-Cola 600 ml zero'));

    assert.deepEqual(voiceRowPayload(rows[0]), {
      product: product(2, 'Coca-Cola 600 ml zero'),
      quantity: 3,
    });
  });

  test('adds the amount a repeated product already had', () => {
    const rows = setVoiceRowQuantity(buildVoiceReviewRows([autoResult]), 'voice-row-0', 4);
    const merged = appendVoiceRows(rows, buildVoiceReviewRows([autoResult]));

    assert.equal(merged.length, 1);
    assert.equal(merged[0].cantidad, 5);
  });

  test('leaves the rows untouched for an unknown key', () => {
    const rows = buildVoiceReviewRows([autoResult]);

    assert.deepEqual(setVoiceRowQuantity(rows, 'not-a-row', 3), rows);
  });
});

const variantProduct = {
  id: 5,
  name: 'Camisa',
  price: 200,
  sku: 'CAM',
  stock: 4,
  variant_combinations: [
    {
      id: 11,
      attributes: { Talla: 'M', Color: 'Rojo' },
      price_modifier: 0,
      price: 200,
      stock: 3,
      sku_suffix: 'M-ROJO',
      image_url: 'rojo.jpg',
    },
    {
      id: 12,
      attributes: { Talla: 'G', Color: 'Azul' },
      price_modifier: 20,
      price: 220,
      stock: 1,
      sku_suffix: 'G-AZUL',
      image_url: null,
    },
  ],
};

const variantResult = {
  texto: 'camisa',
  consulta: 'camisa',
  status: 'review',
  confidence: 0.95,
  requires_variant: true,
  product: variantProduct,
  options: [{ confidence: 0.95, product: variantProduct }],
};

describe('voice variants', () => {
  test('a product sold in combinations is never addable before a variant is picked', () => {
    const rows = buildVoiceReviewRows([variantResult]);

    assert.deepEqual(addableVoiceRows(rows), []);
    assert.deepEqual(openVoiceRows(rows).map((row) => row.key), ['voice-row-0']);

    // A combination without a variant would reach the cart as a product with none.
    const productOnly = resolveVoiceRow(rows, 'voice-row-0', variantProduct);

    assert.equal(productOnly[0].status, VOICE_ROW_RESOLVED);
    assert.deepEqual(addableVoiceRows(productOnly), []);
  });

  test('picking a variant keeps the row in the list and sends the combination to the cart', () => {
    const [variant] = variantProduct.variant_combinations;
    const picked = resolveVoiceRow(buildVoiceReviewRows([variantResult]), 'voice-row-0', variantProduct, variant);

    assert.equal(picked[0].status, VOICE_ROW_RESOLVED);
    assert.deepEqual(rowVariant(picked[0]), variant);
    assert.deepEqual(voiceRowPayload(picked[0]), {
      product: variantProduct,
      variant,
      quantity: 1,
    });
    assert.deepEqual(addableVoiceRows(picked).map((row) => row.key), ['voice-row-0']);
    assert.deepEqual(openVoiceRows(picked), []);
  });

  test('confirming sends every combination with the amount of its own row', () => {
    const [red, blue] = variantProduct.variant_combinations;
    let rows = buildVoiceReviewRows([variantResult, { ...variantResult, texto: 'otra camisa' }]);
    rows = resolveVoiceRow(rows, 'voice-row-0', variantProduct, red);
    rows = resolveVoiceRow(rows, 'voice-row-1', variantProduct, blue);
    rows = setVoiceRowQuantity(rows, 'voice-row-1', 2);

    const { payloads } = confirmVoiceRows(rows);

    assert.equal(payloads.length, 2);
    assert.deepEqual(payloads[0], { product: variantProduct, variant: red, quantity: 1 });
    assert.deepEqual(payloads[1], { product: variantProduct, variant: blue, quantity: 2 });
  });

  test('reopening a variant row drops the combination', () => {
    const [variant] = variantProduct.variant_combinations;
    const picked = resolveVoiceRow(buildVoiceReviewRows([variantResult]), 'voice-row-0', variantProduct, variant);
    const reopened = reopenVoiceRow(picked, 'voice-row-0');

    assert.equal(reopened[0].status, 'review');
    assert.equal(reopened[0].chosenVariant, null);
    assert.equal(rowVariant(reopened[0]), null);
    assert.deepEqual(addableVoiceRows(reopened), []);
  });

  test('two variants of the same product never merge into one row', () => {
    const [red, blue] = variantProduct.variant_combinations;
    let rows = resolveVoiceRow(buildVoiceReviewRows([variantResult]), 'voice-row-0', variantProduct, red);
    rows = resolveVoiceRow(
      appendVoiceRows(rows, buildVoiceReviewRows([{ ...variantResult, texto: 'otra camisa' }])),
      'voice-row-0',
      variantProduct,
      blue,
    );

    assert.equal(rows.length, 2);
    assert.deepEqual(rows.map((row) => rowVariant(row).id), [12, 11]);
  });

  test('labels a combination with the values of its attributes', () => {
    assert.equal(variantLabel({ attributes: { Talla: 'M', Color: 'Rojo' } }), 'M · Rojo');
    assert.equal(variantLabel({ attributes: { Color: 'Azul' } }), 'Azul');
    assert.equal(variantLabel({ attributes: { Talla: ' ', Color: null } }), '');
    assert.equal(variantLabel(null), '');
  });
});
