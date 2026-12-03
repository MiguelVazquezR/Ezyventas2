import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import { normalizeMexicanPhone } from '../../../resources/js/Composables/useWhatsAppTicket.js';

describe('whatsapp phone normalization', () => {
  test('keeps a plain ten digit number untouched', () => {
    assert.equal(normalizeMexicanPhone('5512345678'), '5512345678');
  });

  test('strips spaces, dashes and parentheses', () => {
    assert.equal(normalizeMexicanPhone('55 1234 5678'), '5512345678');
    assert.equal(normalizeMexicanPhone('(55) 1234-5678'), '5512345678');
  });

  test('drops the country code with the plus sign', () => {
    assert.equal(normalizeMexicanPhone('+52 55 1234 5678'), '5512345678');
    assert.equal(normalizeMexicanPhone('+525512345678'), '5512345678');
  });

  test('drops the country code without the plus sign', () => {
    assert.equal(normalizeMexicanPhone('525512345678'), '5512345678');
  });

  test('drops the legacy mobile prefix', () => {
    assert.equal(normalizeMexicanPhone('5215512345678'), '5512345678');
    assert.equal(normalizeMexicanPhone('044 55 1234 5678'), '5512345678');
    assert.equal(normalizeMexicanPhone('0455512345678'), '5512345678');
  });

  test('keeps short numbers as typed so the modal can flag them', () => {
    assert.equal(normalizeMexicanPhone('551234567'), '551234567');
  });

  test('returns an empty string when there is nothing usable', () => {
    assert.equal(normalizeMexicanPhone(''), '');
    assert.equal(normalizeMexicanPhone(null), '');
    assert.equal(normalizeMexicanPhone(undefined), '');
    assert.equal(normalizeMexicanPhone('sin número'), '');
  });
});
