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
 * A dictation session prepends one batch of rows per utterance
 * (`appendVoiceRows`): the newest lines land at the top while the cashier speaks
 * and a single confirm sends every ready row to the cart. A product sold in
 * combinations is resolved in its own row with the variant the cashier picked.
 *
 * The dictation names the product only, so a row is born with a quantity of one
 * and `setVoiceRowQuantity` is the single way the cashier changes it: the amount
 * never comes from the microphone, it is typed (or stepped) in the row.
 *
 * Nothing here talks to Vue, the network or the DOM, so the whole flow can be
 * unit tested with `node --test` (see tests/js/pos/voiceReview.test.mjs).
 */

/** Local states the panel adds once the cashier acts on a row. */
export const VOICE_ROW_RESOLVED = 'resolved';

export const VOICE_ROW_ADDED = 'added';

export const VOICE_ROW_DISMISSED = 'dismissed';

/** States that still need a decision from the cashier. */
const OPEN_STATES = new Set(['review', 'missing']);

/** States whose product would be added by the confirm button. */
const ADDABLE_STATES = new Set(['auto', VOICE_ROW_RESOLVED]);

/** States a row never leaves once reached: the cart already saw them. */
const TERMINAL_STATES = new Set([VOICE_ROW_ADDED, VOICE_ROW_DISMISSED]);

/** Quantity every row is born with: the dictation carries no amount. */
const DEFAULT_QUANTITY = 1;

/** Floors of a quantity: a bulk product goes by weight, the rest by pieces. */
const BULK_MIN_QUANTITY = 0.001;

const WHOLE_MIN_QUANTITY = 1;

/**
 * Positive quantity of a row, or null when the value cannot be sold. The
 * dictation brings none: the cashier sets it in the row by hand, so this keeps a
 * malformed value from ever reaching the cart as zero or NaN.
 */
function positiveQuantity(value) {
  const quantity = Number(value);

  return Number.isFinite(quantity) && quantity > 0 ? quantity : null;
}

/** Rounds a quantity to the three decimals the cart works with. */
function roundQuantity(value) {
  return Math.round(value * 1000) / 1000;
}

/**
 * Turns the `results` array of the resolve endpoint into the rows the panel
 * renders. Every line is kept, even a missing one: the cashier has to see what
 * the microphone heard to know what to repeat. Every row starts with a quantity
 * of one, whatever the answer says: the dictation carries no amount.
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
      cantidad: DEFAULT_QUANTITY,
      status,
      confidence: Number(result?.confidence) || 0,
      requiresVariant: Boolean(result?.requires_variant),
      product,
      chosenProduct: null,
      chosenVariant: null,
      options: Array.isArray(result?.options) ? result.options : [],
    };
  });
}

/**
 * Product of a row that is ready for the cart (automatic match or picked
 * option), or null when the row still needs a decision from the cashier.
 *
 * @param {Record<string, any>} row
 * @returns {Record<string, any>|null}
 */
function readyProductOf(row) {
  if (!row || !ADDABLE_STATES.has(row.status)) {
    return null;
  }

  return row.status === VOICE_ROW_RESOLVED
    ? (row.chosenProduct ?? null)
    : (row.product ?? null);
}

/**
 * Variant picked for a row, or null when the row sells as a plain product.
 *
 * @param {Record<string, any>} row
 * @returns {Record<string, any>|null}
 */
export function rowVariant(row) {
  return row?.chosenVariant ?? null;
}

/**
 * Key that decides whether two rows are the same line of the sale: the product
 * plus, for a product sold in combinations, the variant. A row that still waits
 * for a decision has no key, so it is never merged.
 *
 * @param {Record<string, any>} row
 * @returns {string|null}
 */
function mergeKeyOf(row) {
  const product = readyProductOf(row);

  if (product?.id == null) {
    return null;
  }

  const variant = rowVariant(row);

  return variant?.id == null ? `${product.id}` : `${product.id}-${variant.id}`;
}

/**
 * Joins a repeated product into the row that already carries it: the amounts of
 * both dictations are added and both stay readable.
 *
 * @param {Record<string, any>} existing
 * @param {Record<string, any>} incoming
 * @returns {Record<string, any>}
 */
function mergeRows(existing, incoming) {
  return {
    ...existing,
    cantidad: roundQuantity(
      (positiveQuantity(existing.cantidad) ?? DEFAULT_QUANTITY)
      + (positiveQuantity(incoming.cantidad) ?? DEFAULT_QUANTITY),
    ),
    texto: `${existing.texto} + ${incoming.texto}`,
  };
}

/**
 * Adds the lines of a new dictation to the list of the session.
 *
 * The batch lands at the **top** of the list: the cashier dictates and watches
 * the newest lines, so a long list never hides whether the microphone was heard.
 * A product the cashier repeats is merged into its row instead of showing twice
 * ("dos cocas" and then "tres cocas" is five), and that row jumps to the top as
 * well, since it was the last thing said. Only ready rows merge: an ambiguous or
 * missing line always stays on its own so the cashier sees what the microphone
 * heard. Keys are rebuilt over the whole list, so two dictations never share one.
 *
 * @param {Array<Record<string, any>>} rows
 * @param {Array<Record<string, any>>} incoming
 * @returns {Array<Record<string, any>>}
 */
export function appendVoiceRows(rows, incoming) {
  const list = Array.isArray(rows) ? [...rows] : [];
  const batch = [];

  for (const row of incoming ?? []) {
    const key = mergeKeyOf(row);

    if (key !== null) {
      const inBatch = batch.findIndex((candidate) => mergeKeyOf(candidate) === key);

      if (inBatch !== -1) {
        batch[inBatch] = mergeRows(batch[inBatch], row);

        continue;
      }

      const inList = list.findIndex((candidate) => mergeKeyOf(candidate) === key);

      if (inList !== -1) {
        const [existing] = list.splice(inList, 1);

        batch.push(mergeRows(existing, row));

        continue;
      }
    }

    batch.push(row);
  }

  return [...batch, ...list].map((row, index) => ({ ...row, key: `voice-row-${index}` }));
}

/**
 * Human label of a combination: the values of its attributes, e.g. "M · Rojo".
 *
 * @param {Record<string, any>|null} variant
 * @returns {string}
 */
export function variantLabel(variant) {
  const attributes = variant?.attributes;

  if (!attributes || typeof attributes !== 'object') {
    return '';
  }

  return Object.values(attributes)
    .filter((value) => value !== null && value !== undefined && String(value).trim() !== '')
    .join(' · ');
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
 * cashier already resolved. A row marked `added` or `dismissed` is out, and a
 * product sold in combinations only counts once it carries its variant: a
 * combination without a variant would reach the cart as a product that has none.
 *
 * @param {Array<Record<string, any>>} rows
 * @returns {Array<Record<string, any>>}
 */
export function addableVoiceRows(rows) {
  return (rows ?? []).filter((row) => (
    ADDABLE_STATES.has(row?.status)
        && rowProduct(row) !== null
        && (!row.requiresVariant || rowVariant(row) !== null)
  ));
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
 * Smallest quantity a row accepts: a product sold in bulk goes by weight
 * (`0.001`), the rest of the catalog sells whole pieces (`1`). It is the floor
 * the cart applies when the line reaches it.
 *
 * @param {Record<string, any>} row
 * @returns {number}
 */
export function rowQuantityFloor(row) {
  return rowProduct(row)?.is_bulk ? BULK_MIN_QUANTITY : WHOLE_MIN_QUANTITY;
}

/**
 * Sets how much of a row is sold. The dictation carries no amount, so this is
 * the only way a row leaves its default of one: the cashier types the quantity
 * (or steps it) in the row. A value that cannot be sold — zero, negative, not a
 * number — leaves the row untouched, and so does a row already added or
 * dismissed, since the cart would never see the change.
 *
 * @param {Array<Record<string, any>>} rows
 * @param {string} key
 * @param {number|string|null} value
 * @returns {Array<Record<string, any>>}
 */
export function setVoiceRowQuantity(rows, key, value) {
  const quantity = positiveQuantity(value);

  return (rows ?? []).map((row) => {
    if (row.key !== key || TERMINAL_STATES.has(row.status) || quantity === null) {
      return row;
    }

    return { ...row, cantidad: roundQuantity(Math.max(rowQuantityFloor(row), quantity)) };
  });
}

/**
 * Payload the POS cart expects, identical to the one a product card emits. A
 * row resolved with a variant carries it, so the cart sells the very combination
 * the cashier picked (the entry of the product sheet does the same).
 *
 * @param {Record<string, any>} row
 * @returns {{product: Record<string, any>, variant?: Record<string, any>, quantity: number}|null}
 */
export function voiceRowPayload(row) {
  const product = rowProduct(row);

  if (!product) {
    return null;
  }

  const variant = rowVariant(row);

  return {
    product,
    quantity: positiveQuantity(row.cantidad) ?? DEFAULT_QUANTITY,
    ...(variant ? { variant } : {}),
  };
}

/**
 * Marks the option of a review row as chosen, together with the variant when the
 * product sells in combinations. The cart is not touched here: the add happens
 * once, when the cashier confirms the panel.
 *
 * @param {Array<Record<string, any>>} rows
 * @param {string} key
 * @param {Record<string, any>} product
 * @param {Record<string, any>|null} variant
 * @returns {Array<Record<string, any>>}
 */
export function resolveVoiceRow(rows, key, product, variant = null) {
  return (rows ?? []).map((row) => {
    if (row.key !== key) {
      return row;
    }

    return {
      ...row,
      status: VOICE_ROW_RESOLVED,
      chosenProduct: product ?? null,
      chosenVariant: variant ?? null,
    };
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

    return { ...row, status: 'review', chosenProduct: null, chosenVariant: null };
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
