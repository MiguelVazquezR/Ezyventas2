import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
    TYPE_RANK_FIELD,
    compareTemplates,
    sortTemplates,
    typeRank,
    withTypeRank,
} from '../../../resources/js/Support/printing/templateOrder.js';

/** Template of the list, with the fields the page receives. */
const template = (id, type, name, extra = {}) => ({
    id,
    type,
    name,
    is_default: false,
    created_at: '2026-01-01T10:00:00Z',
    ...extra,
});

const names = (templates) => templates.map((item) => item.name);

describe('order of the printing templates', () => {
    test('the types follow the catalogue, not the alphabetical order', () => {
        // cotizacion < etiqueta alphabetically, but the label goes second on screen.
        assert.ok(typeRank('ticket_venta') < typeRank('etiqueta'));
        assert.ok(typeRank('etiqueta') < typeRank('cotizacion'));
        assert.ok(typeRank('cotizacion') < typeRank('recibo_servicio'));
    });

    test('the gift card closes the catalogue of the list', () => {
        // The card is the newest document the merchant designs, so it goes after
        // the paper documents instead of jumping to the top of the list.
        assert.ok(typeRank('recibo_servicio') < typeRank('tarjeta_regalo'));
        assert.ok(typeRank('tarjeta_regalo') < typeRank('documento_raro'));
    });

    test('a type outside the catalogue goes last', () => {
        const sorted = sortTemplates([
            template(1, 'documento_raro', 'Zeta'),
            template(2, 'etiqueta', 'Góndola'),
        ]);

        assert.deepEqual(names(sorted), ['Góndola', 'Zeta']);
    });

    test('groups the templates by type without sorting anything else', () => {
        const sorted = sortTemplates([
            template(1, 'cotizacion', 'Cotización mostrador'),
            template(2, 'etiqueta', 'Etiqueta grande'),
            template(3, 'ticket_venta', 'Ticket mostrador'),
            template(4, 'etiqueta', 'Etiqueta chica'),
            template(5, 'ticket_venta', 'Ticket cocina'),
        ]);

        assert.deepEqual(names(sorted), [
            'Ticket cocina',
            'Ticket mostrador',
            'Etiqueta chica',
            'Etiqueta grande',
            'Cotización mostrador',
        ]);
    });

    test('the templates created on the same second no longer look shuffled', () => {
        // The list arrived ordered by date; six templates of a seeded account
        // share the creation second, so ordering by date alone left them in an
        // arbitrary order. The name settles the tie.
        const sameSecond = [
            template(1, 'ticket_venta', 'Ticket sucursal norte'),
            template(2, 'ticket_venta', 'Ticket cocina'),
            template(3, 'ticket_venta', 'Ticket caja 2'),
        ];

        assert.deepEqual(names(sortTemplates(sameSecond, { field: 'created_at', order: -1 })), [
            'Ticket caja 2',
            'Ticket cocina',
            'Ticket sucursal norte',
        ]);
    });

    test('ignores the case and the accents of the names', () => {
        const sorted = sortTemplates([
            template(1, 'etiqueta', 'óptica'),
            template(2, 'etiqueta', 'Banco'),
            template(3, 'etiqueta', 'abarrotes'),
        ]);

        assert.deepEqual(names(sorted), ['abarrotes', 'Banco', 'óptica']);
    });

    test('the table receives the place of the type as a field', () => {
        const [ranked] = withTypeRank([template(1, 'etiqueta', 'Etiqueta chica')]);

        assert.equal(ranked[TYPE_RANK_FIELD], typeRank('etiqueta'));
        assert.equal(ranked.name, 'Etiqueta chica');
    });

    test('the original list is never modified', () => {
        const templates = [template(1, 'cotizacion', 'Cotización'), template(2, 'ticket_venta', 'Ticket')];

        sortTemplates(templates);
        withTypeRank(templates);

        assert.deepEqual(templates.map((item) => item.id), [1, 2]);
        assert.equal(templates.some((item) => TYPE_RANK_FIELD in item), false);
    });

    test('the direction inverts the order of a column', () => {
        const templates = [template(1, 'etiqueta', 'Alfa'), template(2, 'etiqueta', 'Beta')];

        assert.deepEqual(names(sortTemplates(templates, { field: 'name', order: 1 })), ['Alfa', 'Beta']);
        assert.deepEqual(names(sortTemplates(templates, { field: 'name', order: -1 })), ['Beta', 'Alfa']);
    });

    test('without an active column the list stays grouped by type', () => {
        // The toolbar can remove the sorting of a column; the list must keep the
        // order it shows by default instead of the order of the payload.
        const sorted = sortTemplates([
            template(1, 'recibo_servicio', 'Recibo'),
            template(2, 'ticket_venta', 'Ticket'),
        ], { field: null, order: null });

        assert.deepEqual(names(sorted), ['Ticket', 'Recibo']);
    });

    test('autoselección primero keeps the name as a tie-breaker', () => {
        const sorted = sortTemplates([
            template(1, 'ticket_venta', 'Ticket cocina', { is_default: true }),
            template(2, 'ticket_venta', 'Ticket caja', { is_default: true }),
            template(3, 'ticket_venta', 'Ticket mostrador'),
        ], { field: 'is_default', order: -1 });

        assert.deepEqual(names(sorted), ['Ticket caja', 'Ticket cocina', 'Ticket mostrador']);
    });

    test('a template without a name does not break the comparison', () => {
        const sorted = [template(1, 'etiqueta', null), template(2, 'etiqueta', 'Etiqueta')];

        assert.equal(compareTemplates(sorted[0], sorted[1]) < 0, true);
    });
});
