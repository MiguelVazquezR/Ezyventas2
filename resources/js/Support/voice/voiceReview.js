/**
 * Pure state transitions of the voice review panel.
 *
 *
 * The server answers one line per dicted product with a decision:
 *
 *  - `auto`    the matcher is sure: the line is ready to be added
 *  - `review`  the cashier has to pick between the offered options
 *  - `missing` nothing in the catalog is close enough
 *
 * The panel adds a second layer of states on top of those three, all local:
 *
 *  - `resolved` the cashier picked an option, still waiting for the cart add
 *  - `added`    the line is already in the cart
 *  - `dismissed` the cashier discarded the line
 *
 * Nothing here talks to Vue, the network or the DOM, so the whole flow can be
 * unit tested with `node --test` (see tests/js/pos/voiceReview.test.mjs).
 */
import { convertQuantity, normalizeVoiceUnit } from './parseVoiceCommand.js';

/** Local states the panel adds once the cashier acts on a row. */
export const VOICE_ROW_RESOLVED = 'resolved';

export const VOICE_ROW_ADDED = 'added';

export const VOICE_ROW_DISMISSED = 'dismissed';

/** States that still need a decision from the cashier. */
const OPEN_STATES = new Set(['review', 'missing']);

/** States whose product would be added by the confirm button. */
const ADDABLE_STATES = new Set(['auto', VOICE_ROW_RESOLVED]);

/**
 * Positive quantity of a dicted line. The server already validates it; this keeps
 * a malformed answer from ever reaching the cart as zero or NaN.
 */
function rowQuantity(value) {
  const quantity = Number(value);

  return Number.isFinite(quantity) && quantity > 0 ? quantity : 1;
}

/**
 * Turns the `results` array of the resolve endpoint into the rows the panel
 * renders. Every line is kept, even a missing one: the cashier has to see what
 * the microphone heard to know what to repeat.
 *
 * @param {Array<Record<string, any>>} results
 * @returns {Array<Record<string, any>>}
 */
export function buildVoiceReviewRows(results) {
  if (!Array.isArray(results)) {
    return [];
  }

  return results.map((result, index) => {
    const product = result?.product ?? null;
    const status = product === null ? 'missing' : (result?.status ?? 'missing');

    return {
      key: `voice-row-${index}`,
      texto: result?.texto ?? result?.consulta ?? '',
      consulta: result?.consulta ?? '',
      cantidad: rowQuantity(result?.cantidad),
      unidad: result?.unidad ?? null,
      status,
      confidence: Number(result?.confidence) || 0,
      requiresVariant: Boolean(result?.requires_variant),
      product,
      chosenProduct: null,
      options: Array.isArray(result?.options) ? result.options : [],
    };
  });
}

/**
 * Rows that still need a decision: an ambiguous match or nothing found.
 *
 * @param {Array<Record<string, any>>} rows
 * @returns {Array<Record<string, any>>}
 */
export function openVoiceRows(rows) {
  return (rows ?? []).filter((row) => OPEN_STATES.has(row.status));
}

/**
 * Rows the confirm button would add: the automatic ones plus the ones the
 * cashier already resolved. A row marked `added` or `dismissed` is out.
 *
 * @param {Array<Record<string, any>>} rows
 * @returns {Array<Record<string, any>>}
 */
export function addableVoiceRows(rows) {
  return (rows ?? []).filter((row) => ADDABLE_STATES.has(row.status) && rowProduct(row) !== null);
}

/**
 * Product a row would add: the one the cashier picked or the one the matcher
 * chose on its own.
 *
 * @param {Record<string, any>} row
 * @returns {Record<string, any>|null}
 */
export function rowProduct(row) {
  if (!row) {
    return null;
  }

  if (row.status === VOICE_ROW_RESOLVED) {
    return row.chosenProduct ?? null;
  }

  return row.product ?? null;
}

/**
 * Quantity the cart must receive: the dicted one, converted when the cashier
 * spoke in a unit of the same magnitude as the product ("500 gramos" of a
 * product sold per kilo is 0.5). Unknown or incompatible units leave the number
 * untouched, which is the same rule the parser follows.
 *
 * @param {Record<string, any>} row
 * @param {Record<string, any>|null} product
 * @returns {number}
 */
export function rowCartQuantity(row, product) {
  const quantity = rowQuantity(row?.cantidad);
  const from = normalizeVoiceUnit(row?.unidad);
  const to = normalizeVoiceUnit(product?.measure_unit);

  if (!from || !to || from === to) {
    return quantity;
  }

  return convertQuantity(quantity, from, to);
}

/**
 * Payload the POS cart expects, identical to the one a product card emits.
 *
 * @param {Record<string, any>} row
 * @returns {{product: Record<string, any>, quantity: number}|null}
 */
export function voiceRowPayload(row) {
  const product = rowProduct(row);

  return product ? { product, quantity: rowCartQuantity(row, product) } : null;
}

/**
 * Marks the option of a review row as chosen. The cart is not touched here: the
 * add happens once, when the cashier confirms the panel.
 *
 * @param {Array<Record<string, any>>} rows
 * @param {string} key
 * @param {Record<string, any>} product
 * @returns {Array<Record<string, any>>}
 */
export function resolveVoiceRow(rows, key, product) {
  return (rows ?? []).map((row) => {
    if (row.key !== key) {
      return row;
    }

    return { ...row, status: VOICE_ROW_RESOLVED, chosenProduct: product ?? null };
  });
}

/**
 * Sends a resolved row back to `review` so the cashier can pick another option.
 *
 * @param {Array<Record<string, any>>} rows
 * @param {string} key
 * @returns {Array<Record<string, any>>}
 */
export function reopenVoiceRow(rows, key) {
  return (rows ?? []).map((row) => {
    if (row.key !== key || row.status !== VOICE_ROW_RESOLVED) {
      return row;
    }

    return { ...row, status: 'review', chosenProduct: null };
  });
}

/**
 * Discards a row (a missing product the cashier does not want to add by hand).
 *
 * @param {Array<Record<string, any>>} rows
 * @param {string} key
 * @returns {Array<Record<string, any>>}
 */
export function dismissVoiceRow(rows, key) {
  return (rows ?? []).map((row) => (
    row.key === key ? { ...row, status: VOICE_ROW_DISMISSED } : row
  ));
}

/**
 * Marks every addable row as added to the cart and returns the new rows next to
 * the payloads that were added, so the caller adds them in one pass.
 *
 * @param {Array<Record<string, any>>} rows
 * @returns {{rows: Array<Record<string, any>>, payloads: Array<{product: Record<string, any>, quantity: number}>}}
 */
export function confirmVoiceRows(rows) {
  const addable = new Set(addableVoiceRows(rows).map((row) => row.key));
  const payloads = [];

  const nextRows = (rows ?? []).map((row) => {
    if (!addable.has(row.key)) {
      return row;
    }

    const payload = voiceRowPayload(row);

    if (payload) {
      payloads.push(payload);
    }

    return { ...row, status: VOICE_ROW_ADDED };
  });

  return { rows: nextRows, payloads };
}

/**
 * Whether every row already reached a terminal state (`added` or `dismissed`),
 * i.e. there is nothing left for the cashier to decide. An empty list is not a
 * finished review: it means the dictation produced nothing to review.
 *
 * @param {Array<Record<string, any>>} rows
 * @returns {boolean}
 */
export function isVoiceReviewComplete(rows) {
  if (!Array.isArray(rows) || rows.length === 0) {
    return false;
  }

  return rows.every((row) => (
    row.status === VOICE_ROW_ADDED || row.status === VOICE_ROW_DISMISSED
  ));
}
