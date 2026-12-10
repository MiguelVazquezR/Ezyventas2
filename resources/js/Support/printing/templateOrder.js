import { TEMPLATE_TYPE_CATALOG } from './templateTypes.js';

/**
 * Order of the templates of the subscription.
 *
 * The list used to arrive in the order the rows were written, so a merchant
 * with several templates created on the same day saw a list that looked
 * shuffled and had to read every row to find one. The templates are grouped by
 * type instead, following the catalogue (a ticket first, then a label, then the
 * paper documents), and the templates of the same type are ordered by name.
 */

/** Name of the sortable field that holds the place of the type on screen. */
export const TYPE_RANK_FIELD = 'type_rank';

/** Types in the order of the catalogue, the same as the "Nueva plantilla" menu. */
export const TYPE_ORDER = Object.keys(TEMPLATE_TYPE_CATALOG);

/** Place of a type on screen; an unknown type goes last. */
export function typeRank(type) {
    const index = TYPE_ORDER.indexOf(type);

    return index === -1 ? TYPE_ORDER.length : index;
}

/** Two templates of the same type keep always the same order: by name. */
export function compareByName(first, second) {
    return String(first?.name ?? '').localeCompare(String(second?.name ?? ''), 'es', {
        sensitivity: 'base',
    });
}

/**
 * Comparator of the table and of the cards.
 *
 * @param {object} first Template.
 * @param {object} second Template.
 * @param {{ field?: string, order?: number }} [sort] Active column and direction
 *        (1 ascending, -1 descending). Without a column the list is grouped by
 *        type, which is the default of the page.
 */
export function compareTemplates(first, second, sort = {}) {
    const direction = sort.order === -1 ? -1 : 1;
    const field = sort.field ?? TYPE_RANK_FIELD;
    const settle = (difference) => (difference !== 0 ? difference * direction : compareByName(first, second));

    if (field === TYPE_RANK_FIELD) {
        return settle(
            (first?.[TYPE_RANK_FIELD] ?? typeRank(first?.type))
                - (second?.[TYPE_RANK_FIELD] ?? typeRank(second?.type)),
        );
    }

    if (field === 'created_at') {
        return settle(new Date(first?.created_at ?? 0) - new Date(second?.created_at ?? 0));
    }

    if (field === 'is_default') {
        return settle(Number(Boolean(first?.is_default)) - Number(Boolean(second?.is_default)));
    }

    return settle(String(first?.[field] ?? '').localeCompare(String(second?.[field] ?? ''), 'es', {
        sensitivity: 'base',
    }));
}

/** Adds the place of the type so a table can sort by the column "Tipo". */
export function withTypeRank(templates) {
    return templates.map((template) => ({ ...template, [TYPE_RANK_FIELD]: typeRank(template.type) }));
}

/** Ordered copy of the templates. */
export function sortTemplates(templates, sort = {}) {
    return [...templates].sort((first, second) => compareTemplates(first, second, sort));
}
