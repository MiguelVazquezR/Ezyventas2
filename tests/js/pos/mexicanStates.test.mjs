import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import { MEXICAN_STATES } from '../../../resources/js/constants/mexicanStates.js';

describe('mexican states', () => {
  test('lists the 32 states without duplicates', () => {
    assert.equal(MEXICAN_STATES.length, 32);
    assert.equal(new Set(MEXICAN_STATES).size, 32);
  });

  test('is frozen so no screen can mutate the shared list', () => {
    assert.equal(Object.isFrozen(MEXICAN_STATES), true);
  });

  test('contains the states the delivery form is used for', () => {
    for (const state of ['Ciudad de México', 'Nuevo León', 'Querétaro', 'Guanajuato', 'Yucatán']) {
      assert.equal(MEXICAN_STATES.includes(state), true, `missing ${state}`);
    }
  });
});
