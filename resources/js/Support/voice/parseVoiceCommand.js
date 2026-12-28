/**
 * Pure parser of the Point of Sale voice dictation.
 *
 * Turns the raw text returned by the speech recognizer
 * ("dos cocas de 600 ml y medio kilo de jitomate") into the structured lines the
 * resolve endpoint matches against the catalog:
 *
 *   [
 *     { cantidad: 2, unidad: null, consulta: 'cocas 600', texto: 'dos cocas de 600 ml' },
 *     { cantidad: 0.5, unidad: 'kg', consulta: 'jitomate', texto: 'medio kilo de jitomate' },
 *   ]
 *
 * The parser is framework free and holds no state: every rule lives in the
 * tables below, so the PHP mirror (App\Services\Voice\VoiceTextNormalizer) can
 * apply the very same normalization to the catalog side.
 *
 * The product text (`consulta`) is returned verbatim (singular/plural and
 * presentations are resolved by the matcher), which keeps the parser honest:
 * "dos cocas de 600" means two products called "cocas 600", and it is the
 * matcher who knows that "coca 600 ml" is the same thing.
 */

/** Units understood right after the quantity. */
export const VOICE_UNITS = ['kg', 'g', 'l', 'ml', 'pza', 'paquete', 'caja'];

/**
 * Tokens ignored when comparing names: a presentation unit ("600 ml") never
 * distinguishes one product from another.
 */
export const PRESENTATION_TOKENS = new Set([
  'kg', 'kilo', 'kilos', 'kilogramo', 'kilogramos',
  'g', 'gr', 'grs', 'gramo', 'gramos',
  'l', 'lt', 'lts', 'litro', 'litros',
  'ml', 'mililitro', 'mililitros',
  'pza', 'pzas', 'pieza', 'piezas',
  'paquete', 'paquetes', 'pqte',
  'caja', 'cajas',
]);

const UNIT_ALIASES = {
  kg: 'kg', kgs: 'kg', kilo: 'kg', kilos: 'kg', kilogramo: 'kg', kilogramos: 'kg',
  g: 'g', gr: 'g', grs: 'g', gramo: 'g', gramos: 'g',
  l: 'l', lt: 'l', lts: 'l', litro: 'l', litros: 'l',
  ml: 'ml', mililitro: 'ml', mililitros: 'ml',
  pza: 'pza', pzas: 'pza', pz: 'pza', pieza: 'pza', piezas: 'pza',
  paquete: 'paquete', paquetes: 'paquete', pqte: 'paquete',
  caja: 'caja', cajas: 'caja',
};

/** Conversion factors to the base unit of each magnitude. */
const BASE_FACTORS = {
  kg: { base: 'kg', factor: 1 },
  g: { base: 'kg', factor: 0.001 },
  l: { base: 'l', factor: 1 },
  ml: { base: 'l', factor: 0.001 },
};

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

const TENS_WORDS = {
  treinta: 30, cuarenta: 40, cincuenta: 50, sesenta: 60, setenta: 70, ochenta: 80, noventa: 90,
};

const HUNDRED_WORDS = {
  cien: 100, ciento: 100,
  doscientos: 200, doscientas: 200,
  trescientos: 300, trescientas: 300,
  cuatrocientos: 400, cuatrocientas: 400,
  quinientos: 500, quinientas: 500,
  seiscientos: 600, seiscientas: 600,
  setecientos: 700, setecientas: 700,
  ochocientos: 800, ochocientas: 800,
  novecientos: 900, novecientas: 900,
};

const FRACTION_WORDS = { medio: 0.5, media: 0.5, cuarto: 0.25, cuartos: 0.25 };

const DOZEN_WORDS = new Set(['docena', 'docenas']);
const DOZEN_VALUE = 12;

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
 * Parses one dictation fragment ("dos cocas de 600", "medio kilo de jitomate").
 * Returns null when the fragment carries no product text.
 *
 * @param {string} text
 * @returns {{cantidad: number, unidad: string|null, consulta: string, texto: string}|null}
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
 * Parses a whole dictation: splits the clauses ("dos cocas, un kilo de
 * jitomate"), splits on "y" when it announces a new quantity ("coca y dos
 * pepsi") and parses every piece on its own.
 *
 * @param {string|string[]} input one text or the list of finals of the recognizer
 * @returns {Array<{cantidad: number, unidad: string|null, consulta: string, texto: string}>}
 */
export function parseVoiceCommandList(input) {
  const texts = Array.isArray(input) ? input : [input];
  const lines = [];

  for (const text of texts) {
    for (const clause of splitClauses(text)) {
      const tokens = tokenizeVoiceText(clause);

      for (const group of splitOnQuantityY(tokens)) {
        const parsed = parseTokens(group, clause.trim());

        if (parsed) {
          lines.push(parsed);
        }
      }
    }
  }

  return lines;
}

/**
 * Canonical form of a unit, from either side of the dictation: the unit the
 * cashier said ("gramos") or the free text of `products.measure_unit` ("Kg",
 * "KGS", "Grs"). Returns null when the text names no unit the parser knows.
 *
 * @param {string|null|undefined} unit
 * @returns {string|null}
 */
export function normalizeVoiceUnit(unit) {
  const key = String(unit ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/\./g, '')
    .trim();

  return UNIT_ALIASES[key] ?? null;
}

/**
 * Converts a quantity between two units of the same magnitude ("g" -> "kg").
 * Returns the quantity untouched when the units are not convertible.
 */
export function convertQuantity(cantidad, from, to) {
  if (!from || !to || from === to) {
    return cantidad;
  }

  const source = BASE_FACTORS[from];
  const target = BASE_FACTORS[to];

  if (!source || !target || source.base !== target.base) {
    return cantidad;
  }

  return roundQuantity((cantidad * source.factor) / target.factor);
}

/*
|--------------------------------------------------------------------------
| INTERNALS
|--------------------------------------------------------------------------
*/

function parseTokens(tokens, texto) {
  // The fillers ("quiero", "por favor") go first: they may sit before the
  // quantity and would hide it from the reader.
  const body = trimFillers(tokens);
  let index = 0;
  let cantidad = null;
  let unidad = null;

  const quantity = readQuantity(body, index);
  if (quantity) {
    cantidad = quantity.value;
    index = quantity.consumed;
  }

  const unit = readUnit(body, index);
  if (unit) {
    if (cantidad === null) {
      cantidad = 1;
    }
    unidad = unit.unit;
    index = unit.consumed;
  }

  // "kilo y medio", "dos y medio kilos", "dos kilos y medio"
  const suffix = readFractionSuffix(body, index);
  if (suffix) {
    if (cantidad === null) {
      cantidad = 1;
    }
    cantidad = roundQuantity(cantidad + suffix.value);
    index = suffix.consumed;

    // "dos y medio kilos": the unit arrives after the fraction.
    if (unidad === null) {
      const trailingUnit = readUnit(body, index);
      if (trailingUnit) {
        unidad = trailingUnit.unit;
        index = trailingUnit.consumed;
      }
    }
  }

  const consulta = buildQuery(body.slice(index));

  if (consulta === '') {
    return null;
  }

  return {
    cantidad: roundQuantity(cantidad === null ? 1 : cantidad),
    unidad,
    consulta,
    texto,
  };
}

function readQuantity(tokens, start) {
  const first = tokens[start];
  if (first === undefined) {
    return null;
  }

  if (NUMBER_PATTERN.test(first)) {
    return { value: Number(first), consumed: start + 1 };
  }

  const fraction = FRACTION_WORDS[first];
  if (fraction !== undefined) {
    // "medio kilo", "media docena", "un cuarto de kilo"
    const dozen = readDozen(tokens, start + 1);

    return { value: fraction * dozen.value, consumed: dozen.consumed };
  }

  let value;
  let consumed;

  if (TENS_WORDS[first] !== undefined) {
    value = TENS_WORDS[first];
    consumed = start + 1;

    // "treinta y cinco": that "y" belongs to the number, it is not a separator.
    if (tokens[consumed] === 'y' && CARDINAL_WORDS[tokens[consumed + 1]] !== undefined) {
      value += CARDINAL_WORDS[tokens[consumed + 1]];
      consumed += 2;
    }
  } else if (HUNDRED_WORDS[first] !== undefined) {
    value = HUNDRED_WORDS[first];
    consumed = start + 1;

    // "ciento uno", "doscientos cincuenta", "quinientos treinta y dos"
    if (TENS_WORDS[tokens[consumed]] !== undefined) {
      value += TENS_WORDS[tokens[consumed]];
      consumed += 1;

      if (tokens[consumed] === 'y' && CARDINAL_WORDS[tokens[consumed + 1]] !== undefined) {
        value += CARDINAL_WORDS[tokens[consumed + 1]];
        consumed += 2;
      }
    } else if (
      CARDINAL_WORDS[tokens[consumed]] !== undefined
      && CARDINAL_WORDS[tokens[consumed]] < 10
    ) {
      value += CARDINAL_WORDS[tokens[consumed]];
      consumed += 1;
    }
  } else if (CARDINAL_WORDS[first] !== undefined) {
    value = CARDINAL_WORDS[first];
    consumed = start + 1;
  } else {
    return null;
  }

  // "tres cuartos" (3 * 0.25), "un cuarto" (1 * 0.25)
  const nextFraction = FRACTION_WORDS[tokens[consumed]];
  if (nextFraction !== undefined) {
    value *= nextFraction;
    consumed += 1;
  }

  const dozen = readDozen(tokens, consumed);

  return { value: value * dozen.value, consumed: dozen.consumed };
}

function readDozen(tokens, index) {
  if (DOZEN_WORDS.has(tokens[index])) {
    return { value: DOZEN_VALUE, consumed: index + 1 };
  }

  return { value: 1, consumed: index };
}

function readUnit(tokens, index) {
  let cursor = index;

  // "tres cuartos de kilo": the unit may be announced with "de".
  if (
    (tokens[cursor] === 'de' || tokens[cursor] === 'del')
    && UNIT_ALIASES[tokens[cursor + 1]] !== undefined
  ) {
    cursor += 1;
  }

  const unit = UNIT_ALIASES[tokens[cursor]];

  if (unit === undefined) {
    return null;
  }

  return { unit, consumed: cursor + 1 };
}

function readFractionSuffix(tokens, index) {
  if (tokens[index] !== 'y') {
    return null;
  }

  const fraction = FRACTION_WORDS[tokens[index + 1]];

  if (fraction === undefined) {
    return null;
  }

  return { value: fraction, consumed: index + 2 };
}

/**
 * Drops the fillers of both ends ("quiero ... por favor") and returns the
 * tokens that may carry the quantity, the unit and the product.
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
 * Splits a token list on a "y" that announces a new quantity ("coca y dos
 * pepsi"), never on the "y" of a compound number ("treinta y cinco").
 */
function splitOnQuantityY(tokens) {
  const groups = [];
  let current = [];

  for (let i = 0; i < tokens.length; i += 1) {
    if (tokens[i] === 'y' && announcesQuantity(tokens, i)) {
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

function announcesQuantity(tokens, index) {
  const next = tokens[index + 1];

  if (next === undefined) {
    return false;
  }

  const previous = tokens[index - 1];
  const isCompoundNumber = TENS_WORDS[previous] !== undefined && CARDINAL_WORDS[next] !== undefined;

  if (isCompoundNumber) {
    return false;
  }

  return NUMBER_PATTERN.test(next)
    || CARDINAL_WORDS[next] !== undefined
    || FRACTION_WORDS[next] !== undefined
    || DOZEN_WORDS.has(next);
}

function roundQuantity(value) {
  return Math.round(value * 1000) / 1000;
}
