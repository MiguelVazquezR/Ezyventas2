import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    DETAIL_ATTRIBUTE,
    buildCombinations,
    formatCurrency,
    hasVariantCombinations,
    isManualVariant,
    valuesWithEmptyTail,
    variantImageKey,
    variantPrice,
    variantSignature,
    variantStockSummary,
    variantTitle,
} from '../../../resources/js/Pages/Product/Partials/Create/variantMatrix.js';

describe('variant matrix helpers', () => {
    test('builds the cartesian product of every selected value', () => {
        const combinations = buildCombinations([
            ['Talla', ['Chica', 'Grande']],
            ['Color', ['Rojo', 'Azul']],
        ]);

        assert.equal(combinations.length, 4);
        assert.deepEqual(combinations, [
            { Talla: 'Chica', Color: 'Rojo' },
            { Talla: 'Chica', Color: 'Azul' },
            { Talla: 'Grande', Color: 'Rojo' },
            { Talla: 'Grande', Color: 'Azul' },
        ]);
    });

    test('keeps one combination when a single attribute is selected', () => {
        assert.deepEqual(buildCombinations([['Talla', ['Chica']]]), [{ Talla: 'Chica' }]);
    });

    test('signature ignores the attribute order so data survives regeneration', () => {
        const first = variantSignature({ Talla: 'Chica', Color: 'Rojo' });
        const second = variantSignature({ Color: 'Rojo', Talla: 'Chica' });

        assert.equal(first, second);
        assert.notEqual(first, variantSignature({ Talla: 'Chica', Color: 'Azul' }));
    });

    test('reads combinations with a middle dot, never with commas', () => {
        assert.equal(variantTitle({ attributes: { Talla: 'Chica', Color: 'Rojo' } }), 'Chica · Rojo');
    });

    test('recognizes a manual variant by its single detail attribute', () => {
        assert.equal(isManualVariant({ attributes: { [DETAIL_ATTRIBUTE]: 'Playera roja' } }), true);
        assert.equal(isManualVariant({ attributes: { Talla: 'Chica' } }), false);
        assert.equal(isManualVariant({ attributes: { Detalle: 'x', Talla: 'Chica' } }), false);
    });

    test('turns the variant mode on only when a real combination exists', () => {
        assert.equal(hasVariantCombinations([{ attributes: { Talla: 'Chica' } }]), true);
        assert.equal(hasVariantCombinations([{ attributes: { [DETAIL_ATTRIBUTE]: 'Playera roja' } }]), false);
        assert.equal(hasVariantCombinations([]), false);
        assert.equal(hasVariantCombinations(undefined), false);
    });

    test('titles a manual variant with its typed name', () => {
        assert.equal(variantTitle({ attributes: { [DETAIL_ATTRIBUTE]: 'Playera roja' } }), 'Playera roja');
        assert.equal(variantTitle({ attributes: { [DETAIL_ATTRIBUTE]: '   ' } }), 'Variante sin nombre');
    });

    test('treats a missing or zero price as unpriced', () => {
        assert.equal(variantPrice({ final_price: 150 }), 150);
        assert.equal(variantPrice({ final_price: 0 }), null);
        assert.equal(variantPrice({ final_price: null }), null);
        assert.equal(variantPrice({}), null);
    });

    test('summarizes stock and sku for the compact row', () => {
        assert.equal(variantStockSummary({ current_stock: 5, sku: 'PLAY-ROJA-M' }), '5 en existencia · SKU PLAY-ROJA-M');
        assert.equal(variantStockSummary({ current_stock: 0 }), 'Sin existencias');
        assert.equal(variantStockSummary({}), 'Sin existencias');
    });

    test('formats amounts as mexican pesos', () => {
        assert.equal(formatCurrency(1250.5).replace(/\u00a0/g, ' '), '$1,250.50');
        assert.equal(formatCurrency(null).replace(/\u00a0/g, ' '), '$0.00');
    });

    test('keys a variant image by its values so it survives a reorder', () => {
        const first = variantImageKey({ attributes: { Talla: 'Chica', Color: 'Rojo' } });
        const second = variantImageKey({ attributes: { Color: 'Rojo', Talla: 'Chica' } });

        assert.equal(first, 'color-rojo--talla-chica');
        assert.equal(first, second);
        assert.notEqual(first, variantImageKey({ attributes: { Color: 'Azul', Talla: 'Chica' } }));
    });

    test('slugifies accents and spaces so the key can travel as a field name', () => {
        assert.equal(variantImageKey({ attributes: { 'Talla Niña': 'Mediana (M)' } }), 'talla-nina-mediana-m');
        assert.equal(variantImageKey({}), '');
    });

    test('appends a fresh row as soon as the last value gets typed', () => {
        assert.deepEqual(valuesWithEmptyTail([''], 0, 'Chica'), ['Chica', '']);
        assert.deepEqual(valuesWithEmptyTail(['Chica', ''], 1, 'Grande'), ['Chica', 'Grande', '']);
    });

    test('keeps the row list unchanged while editing an earlier value', () => {
        assert.deepEqual(valuesWithEmptyTail(['Chica', 'Grande', ''], 0, 'Mediana'), ['Mediana', 'Grande', '']);
    });

    test('does not append a row when the last value is blank', () => {
        assert.deepEqual(valuesWithEmptyTail(['Chica', ''], 1, '   '), ['Chica', '   ']);
        assert.deepEqual(valuesWithEmptyTail(['Chica', ''], 1, ''), ['Chica', '']);
    });

    test('never mutates the values it receives', () => {
        const values = ['', ''];

        valuesWithEmptyTail(values, 1, 'Rojo');

        assert.deepEqual(values, ['', '']);
    });
});
