import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  ADDRESS_FIELDS,
  createEmptyAddress,
  formatAddress,
  isAddressComplete,
  isAddressEmpty,
  normalizeAddress,
  toCustomerAddress,
} from '../../../resources/js/Composables/orderAddress.js';

describe('order delivery address', () => {
  test('starts empty with every editable field', () => {
    const address = createEmptyAddress();

    assert.deepEqual(Object.keys(address), [
      'street',
      'exterior_number',
      'interior_number',
      'neighborhood',
      'city',
      'state',
      'zip_code',
      'notes',
    ]);
    assert.equal(isAddressEmpty(address), true);
    assert.equal(isAddressComplete(address), false);
  });

  test('normalizes a customer JSON address into the wizard fields', () => {
    const address = normalizeAddress({
      street: ' Av. Hidalgo ',
      exterior_number: '120',
      neighborhood: 'Centro',
      city: 'León',
      zip_code: 37000,
    });

    assert.equal(address.street, 'Av. Hidalgo');
    assert.equal(address.exterior_number, '120');
    assert.equal(address.city, 'León');
    assert.equal(address.zip_code, '37000');
    assert.equal(address.interior_number, '');
    assert.equal(address.notes, '');
  });

  test('accepts legacy shapes: plain string and { text }', () => {
    assert.equal(normalizeAddress('Av. Hidalgo 120, León').street, 'Av. Hidalgo 120, León');
    assert.equal(normalizeAddress({ text: 'Calle 5 de Mayo' }).street, 'Calle 5 de Mayo');
    assert.equal(isAddressEmpty(normalizeAddress(null)), true);
    assert.equal(isAddressEmpty(normalizeAddress(undefined)), true);
  });

  test('ignores unknown customer keys', () => {
    const address = normalizeAddress({ street: 'Reforma', cross_streets: 'Juárez y Allende' });

    assert.equal(address.cross_streets, undefined);
    assert.equal(isAddressEmpty(address), false);
  });

  test('requires street, colonia and city to be complete', () => {
    const address = normalizeAddress({ street: 'Reforma', neighborhood: 'Centro' });

    assert.equal(isAddressComplete(address), false);
    assert.equal(isAddressComplete({ ...address, city: 'León' }), true);
    assert.equal(isAddressComplete({ ...address, city: 'L' }), false);
  });

  test('composes the shipping line the order stores', () => {
    assert.equal(
      formatAddress({
        street: 'Av. Hidalgo',
        exterior_number: '120',
        interior_number: '3',
        neighborhood: 'Centro',
        city: 'León',
        state: 'Gto.',
        zip_code: '37000',
      }),
      'Av. Hidalgo, #120, Int. 3, Col. Centro, León, Gto., C.P. 37000'
    );
  });

  test('composed line skips empty parts and appends references', () => {
    assert.equal(formatAddress(null), '');
    assert.equal(formatAddress(createEmptyAddress()), '');
    assert.equal(
      formatAddress({ street: 'Reforma', city: 'León', notes: 'Portón negro' }),
      'Reforma, León, Portón negro'
    );
  });

  test('builds the payload stored back in the customer profile', () => {
    const payload = toCustomerAddress({
      street: '  Av. Hidalgo ',
      exterior_number: '120',
      neighborhood: 'Centro',
      city: 'León',
      state: 'Guanajuato',
      zip_code: 37000,
      cross_streets: 'Juárez y Allende',
    });

    assert.deepEqual(Object.keys(payload), [...ADDRESS_FIELDS]);
    assert.equal(payload.street, 'Av. Hidalgo');
    assert.equal(payload.zip_code, '37000');
    assert.equal(payload.interior_number, '');
    assert.equal(payload.cross_streets, undefined);
  });

  test('the customer payload of an empty address keeps every field empty', () => {
    assert.deepEqual(toCustomerAddress(null), createEmptyAddress());
    assert.equal(isAddressEmpty(toCustomerAddress(undefined)), true);
  });
});
