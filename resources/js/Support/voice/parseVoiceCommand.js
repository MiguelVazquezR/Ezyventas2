/**
 * Pure parser of the Point of Sale voice dictation.
 *
 * Turns the raw text returned by the speech recognizer ("coca cola 600",
 * "jitomate") into the lines the resolve endpoint matches against the catalog:
 *
 *   [
 *     { consulta: 'coca cola 600', texto: 'coca cola 600' },
 *     { consulta: 'jitomate', texto: 'un kilo de jitomate' },
 *   ]
 *
 * The dictation names the product and nothing else: the cashier sets how much
 * to sell in the review list, so the parser never reads a quantity. A number or
 * a measure said in front of the product ("dos cocas", "medio kilo de jitomate")
 * is noise — it is dropped from the query and its value is discarded — which
 * keeps the catalog search clean without letting the dictation decide the
 * amount.
 *
 * The parser is framework free and holds no state: every rule lives in the
 * tables below, so the PHP mirror (App\Services\Voice\VoiceTextNormalizer) can
 * apply the very same normalization to the catalog side.
 *
 * The product text (`consulta`) is returned verbatim (singular/plural and
 * presentations are resolved by the matcher), which keeps the parser honest:
 * "coca cola 600" means a product called "coca cola 600", and it is the matcher
 * who knows that "coca 600 ml" is the same thing.
 */

/** Measures a cashier may say in front of the product: noise, never data. */
const UNIT_WORDS = new Set([
  'kg', 'kgs', 'kilo', 'kilos', 'kilogramo', 'kilogramos',
  'g', 'gr', 'grs', 'gramo', 'gramos',
  'l', 'lt', 'lts', 'litro', 'litros',
  'ml', 'mililitro', 'mililitros',
  'pza', 'pzas', 'pz', 'pieza', 'piezas',
  'paquete', 'paquetes', 'pqte',
  'caja', 'cajas',
]);

/**
 * Number words. They are only used to skip what the cashier says in front of
 * the product and to split a dictation that announces another product: the
 * parser never turns them into a quantity. The value of a cardinal is read to
 * tell "ciento uno" from "ciento treinta", nothing else.
 */
const CARDINAL_WORDS = {
  cero: 0,
  un: 1, uno: 1, una: 1,
  dos: 2, tres: 3, cuatro: 4, cinco: 5, seis: 6, siete: 7, ocho: 8, nueve: 9,
  diez: 10, once: 11, doce: 12, trece: 13, catorce: 14, quince: 15,
  dieciseis: 16, diecisiete: 17, dieciocho: 18, diecinueve: 19,
  veinte: 20, veintiun: 21, veintiuna: 21, veintiuno: 21,
  veintidos: 22, veintitres: 23, veinticuatro: 24, veinticinco: 25,
  veintiseis: 26, veintisiete: 27, veintiocho: 28, veintinueve: 29,
};

const TENS_WORDS = new Set([
  'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa',
]);

const HUNDRED_WORDS = new Set([
  'cien', 'ciento',
  'doscientos', 'doscientas',
  'trescientos', 'trescientas',
  'cuatrocientos', 'cuatrocientas',
  'quinientos', 'quinientas',
  'seiscientos', 'seiscientas',
  'setecientos', 'setecientas',
  'ochocientos', 'ochocientas',
  'novecientos', 'novecientas',
]);

const FRACTION_WORDS = new Set(['medio', 'media', 'cuarto', 'cuartos']);

const DOZEN_WORDS = new Set(['docena', 'docenas']);

/** Fillers a cashier says before the product ("quiero", "dame", "agrega"...). */
const LEADING_FILLERS = new Set([
  'quiero', 'quiereme', 'dame', 'damelo', 'deme', 'denme', 'da', 'das', 'me',
  'agrega', 'agregame', 'agregale', 'anade', 'anademe', 'anadele',
  'pon', 'ponme', 'ponle', 'mete', 'meteme', 'registra', 'registrame',
  'cobra', 'cobrame', 'vende', 'vendeme', 'pasame', 'pasa', 'necesito', 'ocupo',
]);

/** Noise a cashier says after the product ("por favor", "gracias"). */
const TRAILING_FILLERS = new Set(['por', 'favor', 'porfa', 'porfavor', 'gracias']);

/** Words that announce another product inside the same dictation (accents optional). */
const CLAUSE_PATTERNS = ['tambi[eé]n', 'adem[aá]s', 'luego', 'despu[eé]s', 'm[aá]s', 'aparte'];

/** Placeholder that protects the decimal separator while punctuation is stripped. */
const DECIMAL_MARK = '\u0000';

const NUMBER_PATTERN = /^\d+(?:\.\d+)?$/;

/**
 * Normalizes a dictation text the same way the PHP matcher normalizes the
 * catalog: lowercase, no accents, decimal comma turned into a dot and every
 * punctuation mark replaced by a space.
 */
export function normalizeVoiceText(text) {
  return String(text ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/(\d)\s*[.,]\s*(\d)/g, `$1${DECIMAL_MARK}$2`)
    .replace(/[^a-z0-9\u0000]+/g, ' ')
    .replace(new RegExp(DECIMAL_MARK, 'g'), '.')
    .replace(/\s+/g, ' ')
    .trim();
}

/** Normalized text split into tokens. */
export function tokenizeVoiceText(text) {
  const normalized = normalizeVoiceText(text);

  return normalized === '' ? [] : normalized.split(' ');
}

/**
 * Parses one dictation fragment ("coca cola 600", "un kilo de jitomate").
 * Returns null when the fragment carries no product text.
 *
 * @param {string} text
 * @returns {{consulta: string, texto: string}|null}
 */
export function parseVoiceCommand(text) {
  const texto = String(text ?? '').trim();
  const tokens = tokenizeVoiceText(texto);

  if (tokens.length === 0) {
    return null;
  }

  return parseTokens(tokens, texto);
}

/**
 * Parses a whole dictation: splits the clauses ("coca cola, un kilo de
 * jitomate"), splits on "y" when a number introduces another product ("coca y
 * dos pepsi") and parses every piece on its own.
 *
 * @param {string|string[]} input one text or the list of finals of the recognizer
 * @returns {Array<{consulta: string, texto: string}>}
 */
export function parseVoiceCommandList(input) {
  const texts = Array.isArray(input) ? input : [input];
  const lines = [];

  for (const text of texts) {
    for (const clause of splitClauses(text)) {
      const tokens = tokenizeVoiceText(clause);

      for (const group of splitOnNumberY(tokens)) {
        const parsed = parseTokens(group, clause.trim());

        if (parsed) {
          lines.push(parsed);
        }
      }
    }
  }

  return lines;
}

/*
|--------------------------------------------------------------------------
| INTERNALS
|--------------------------------------------------------------------------
*/

function parseTokens(tokens, texto) {
  // The fillers ("quiero", "por favor") go first: they may sit before the
  // number, and the number in turn before the product.
  const body = trimFillers(tokens);
  const consulta = buildQuery(body.slice(skipNoise(body)));

  if (consulta === '') {
    return null;
  }

  return { consulta, texto };
}

/**
 * Index of the product inside the tokens of a fragment: everything the cashier
 * said before it ("dos", "medio kilo de") is noise, so it never reaches the
 * search.
 */
function skipNoise(tokens) {
  let index = skipNumber(tokens, 0);

  index = skipUnit(tokens, index);

  // "kilo y medio", "dos y medio kilos", "dos kilos y medio"
  const fraction = skipFractionSuffix(tokens, index);

  if (fraction === index) {
    return index;
  }

  // "dos y medio kilos": the measure arrives after the fraction.
  return skipUnit(tokens, fraction);
}

/**
 * Skips a number said in front of the product ("dos", "treinta y cinco",
 * "medio", "tres cuartos", "una docena") and returns the index after it. When
 * there is none the index comes back untouched.
 */
function skipNumber(tokens, start) {
  const first = tokens[start];

  if (first === undefined) {
    return start;
  }

  if (NUMBER_PATTERN.test(first)) {
    return start + 1;
  }

  if (FRACTION_WORDS.has(first)) {
    // "medio kilo", "media docena", "un cuarto de kilo"
    return skipDozen(tokens, start + 1);
  }

  if (TENS_WORDS.has(first)) {
    // "treinta y cinco": that "y" belongs to the number, it is not a separator.
    const compound = start + 1;

    if (tokens[compound] === 'y' && CARDINAL_WORDS[tokens[compound + 1]] !== undefined) {
      return compound + 2;
    }

    return compound;
  }

  if (HUNDRED_WORDS.has(first)) {
    // "ciento uno", "doscientos cincuenta", "quinientos treinta y dos"
    const tens = start + 1;

    if (TENS_WORDS.has(tokens[tens])) {
      const compound = tens + 1;

      if (tokens[compound] === 'y' && CARDINAL_WORDS[tokens[compound + 1]] !== undefined) {
        return compound + 2;
      }

      return compound;
    }

    if (CARDINAL_WORDS[tokens[tens]] !== undefined && CARDINAL_WORDS[tokens[tens]] < 10) {
      return tens + 1;
    }

    return tens;
  }

  if (CARDINAL_WORDS[first] === undefined) {
    return start;
  }

  let index = start + 1;

  // "tres cuartos" (3 * 0.25), "un cuarto" (1 * 0.25)
  if (FRACTION_WORDS.has(tokens[index])) {
    index += 1;
  }

  return skipDozen(tokens, index);
}

function skipDozen(tokens, index) {
  return DOZEN_WORDS.has(tokens[index]) ? index + 1 : index;
}

/**
 * Skips a measure said in front of the product ("kilo de", "gramos de") and
 * returns the index after it. When there is none the index comes back untouched.
 */
function skipUnit(tokens, index) {
  let cursor = index;

  // "tres cuartos de kilo": the measure may be announced with "de".
  if (
    (tokens[cursor] === 'de' || tokens[cursor] === 'del')
    && UNIT_WORDS.has(tokens[cursor + 1])
  ) {
    cursor += 1;
  }

  return UNIT_WORDS.has(tokens[cursor]) ? cursor + 1 : index;
}

/**
 * Skips the "y medio" of "kilo y medio", "dos y medio kilos", "dos kilos y
 * medio". Returns the index untouched when the fragment carries no fraction.
 */
function skipFractionSuffix(tokens, index) {
  if (tokens[index] !== 'y' || !FRACTION_WORDS.has(tokens[index + 1])) {
    return index;
  }

  return index + 2;
}

/**
 * Drops the fillers of both ends ("quiero ... por favor") and returns the
 * tokens that may carry the noise and the product.
 */
function trimFillers(tokens) {
  let start = 0;
  while (start < tokens.length && LEADING_FILLERS.has(tokens[start])) {
    start += 1;
  }

  let end = tokens.length;
  while (end > start && TRAILING_FILLERS.has(tokens[end - 1])) {
    end -= 1;
  }

  return tokens.slice(start, end);
}

function buildQuery(tokens) {
  const kept = [];

  for (let i = 0; i < tokens.length; i += 1) {
    const token = tokens[i];
    const next = tokens[i + 1];

    // "coca de 600" -> "coca 600": the preposition before the presentation is
    // noise, while "aceite de oliva" keeps its "de".
    if ((token === 'de' || token === 'del') && (i === 0 || NUMBER_PATTERN.test(next ?? ''))) {
      continue;
    }

    kept.push(token);
  }

  return kept.join(' ');
}

function splitClauses(text) {
  const pattern = new RegExp(`[,;\\n]+|\\s+(?:${CLAUSE_PATTERNS.join('|')})\\s+`, 'i');

  return String(text ?? '')
    .split(pattern)
    .map((clause) => clause.trim())
    .filter((clause) => clause !== '');
}

/**
 * Splits a token list on a "y" that introduces another product ("coca y dos
 * pepsi"), never on the "y" of a compound number ("treinta y cinco") nor on the
 * "y" of a product name ("café y leche").
 */
function splitOnNumberY(tokens) {
  const groups = [];
  let current = [];

  for (let i = 0; i < tokens.length; i += 1) {
    if (tokens[i] === 'y' && announcesNumber(tokens, i)) {
      if (current.length > 0) {
        groups.push(current);
      }
      current = [];
      continue;
    }

    current.push(tokens[i]);
  }

  if (current.length > 0) {
    groups.push(current);
  }

  return groups;
}

function announcesNumber(tokens, index) {
  const next = tokens[index + 1];

  if (next === undefined) {
    return false;
  }

  const previous = tokens[index - 1];
  const isCompoundNumber = TENS_WORDS.has(previous) && CARDINAL_WORDS[next] !== undefined;

  if (isCompoundNumber) {
    return false;
  }

  return NUMBER_PATTERN.test(next)
    || CARDINAL_WORDS[next] !== undefined
    || FRACTION_WORDS.has(next)
    || DOZEN_WORDS.has(next);
}
