/**
 * One-off codemod: removes the cosmetic pass-through overrides (radius,
 * backgrounds, borders, shadows and text colors) that used to replace
 * PrimeVue's own styling, so every component falls back to the theme tokens
 * declared in resources/js/presets/ezyventas.js.
 *
 * It only edits class strings that belong to a PrimeVue component:
 *   - `class` / `inputClass` attributes on PrimeVue tags
 *   - `class` keys inside `:pt` objects and inside `*Pt` constants
 *
 * Sizes (padding, width, font-size) and layout utilities are preserved.
 *
 * Usage: node standardize-primevue-ui.mjs [--dry]
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join, extname } from 'node:path';

const ROOT = fileURLToPath(new URL('./resources/js/', import.meta.url));
const DRY = process.argv.includes('--dry');

/* -------------------------------------------------------------------------
 * 1. Cosmetic token filter
 * ---------------------------------------------------------------------- */

const COLOR_TEXT_UTIL =
    /^text-(?:\[.*\]|(?:white|black|transparent|current|inherit)(?:\/\S+)?|(?:primary|secondary|surface|accent|ink|danger|success|warn|warning|info|muted|panel|page)(?:-\S+)?|(?:slate|gray|grey|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-(?:\S+))$/;

/**
 * A token is cosmetic when the theme already owns that decision: shape,
 * surface, border, shadow, focus ring and text color.
 */
function isCosmeticToken(token) {
    const util = token.replace(/!/g, '').split(':').pop();

    if (!util) {
        return false;
    }

    if (/^(rounded|border|bg|shadow|ring|outline|divide)(-|$)/.test(util)) {
        return true;
    }

    return COLOR_TEXT_UTIL.test(util);
}

function stripCosmeticClasses(classValue) {
    return classValue
        .split(/\s+/)
        .filter((token) => token && !isCosmeticToken(token))
        .join(' ');
}

/**
 * `join(' ')` and `split(' ')` use their literal as a separator, never as a
 * class list, so stripping it would corrupt the expression.
 */
function isJoinSeparator(text, index) {
    let cursor = index - 1;

    while (cursor >= 0 && (text[cursor] === ' ' || text[cursor] === '\t')) {
        cursor -= 1;
    }

    if (text[cursor] !== '(') {
        return false;
    }

    cursor -= 1;

    while (cursor >= 0 && (text[cursor] === ' ' || text[cursor] === '\t')) {
        cursor -= 1;
    }

    const end = cursor + 1;

    while (cursor >= 0 && /[\w$]/.test(text[cursor])) {
        cursor -= 1;
    }

    return text.slice(cursor + 1, end) === 'join';
}

/**
 * Rebuilds a class string after removing the cosmetic tokens of every quoted
 * literal it contains. Interpolated templates are left untouched.
 */
function cleanClassLiterals(value) {
    let output = '';
    let cursor = 0;

    while (cursor < value.length) {
        const char = value[cursor];

        if (char === "'" || char === '"' || char === '`') {
            const end = skipString(value, cursor);
            const literal = value.slice(cursor, end);
            const inner = literal.slice(1, -1);

            if (inner.includes('${') || isJoinSeparator(value, cursor)) {
                output += literal;
            } else {
                output += char + stripCosmeticClasses(inner) + char;
            }

            cursor = end;
            continue;
        }

        output += char;
        cursor += 1;
    }

    return output;
}

/**
 * Drops `class: ''` keys left behind by cleanClassLiterals so the object stays
 * valid and free of empty entries.
 */
function cleanInlineClassKeys(value) {
    return value
        .replace(/\{\s*['"]?(?:class|inputClass|styleClass)['"]?\s*:\s*(['"])\1\s*\}/g, '{}')
        .replace(/['"]?(?:class|inputClass|styleClass)['"]?\s*:\s*(['"])\1\s*,\s*/g, '')
        .replace(/,\s*['"]?(?:class|inputClass|styleClass)['"]?\s*:\s*(['"])\1/g, '');
}

/**
 * Tells whether a cleaned expression no longer carries any class at all, so the
 * key or attribute that holds it can be dropped instead of kept as `''`.
 */
function isEmptyExpression(value) {
    const trimmed = value.trim();

    return !trimmed || /^(['"])\1$/.test(trimmed) || /^\[\s*\]$/.test(trimmed) || /^\{\s*\}$/.test(trimmed);
}

/**
 * Replaces every literal with an empty one so only the code structure is left:
 * `({ context }) => ({ class: '' })` becomes `({ context }) => ({  })`.
 */
function stripClassLiterals(value) {
    let output = '';
    let cursor = 0;

    while (cursor < value.length) {
        const char = value[cursor];

        if (char === "'" || char === '"' || char === '`') {
            const end = skipString(value, cursor);

            if (!isJoinSeparator(value, cursor)) {
                output += "''";
            }

            cursor = end;
            continue;
        }

        output += char;
        cursor += 1;
    }

    return output;
}

/**
 * Tells whether any literal still carries a class after the cleanup, so a value
 * like `'!h-1'` is never mistaken for an inert expression.
 */
function classLiteralsHaveContent(value) {
    let cursor = 0;

    while (cursor < value.length) {
        const char = value[cursor];

        if (char === "'" || char === '"' || char === '`') {
            const end = skipString(value, cursor);
            const inner = value.slice(cursor + 1, end - 1);

            if (inner.includes('${')) {
                return true;
            }

            if (!isJoinSeparator(value, cursor) && inner.trim()) {
                return true;
            }

            cursor = end;
            continue;
        }

        cursor += 1;
    }

    return false;
}

/**
 * An expression that only wires empty literals together (an arrow returning
 * `{ class: '' }`, a ternary with both branches empty) decides nothing and can
 * be removed as a whole. Identifiers are respected: `someVar || ''` still keeps
 * the variable that may hold real classes.
 */
function isInertClassExpression(value) {
    if (classLiteralsHaveContent(value)) {
        return false;
    }

    const skeleton = stripClassLiterals(value)
        .replace(/(?:class|inputClass|styleClass)\s*:/g, '')
        .replace(/''/g, ' ');
    const arrow = skeleton.lastIndexOf('=>');
    const guard = (arrow === -1 ? skeleton : skeleton.slice(arrow + 2)).replace(/\bBoolean\b/g, '');

    return !/[A-Za-z_$][\w$]*/.test(guard);
}

/**
 * Tightens the expressions left behind by the cleanup: a ternary whose two
 * branches were purely cosmetic no longer decides anything, and a class array
 * that lost all its entries collapses back to a plain string.
 */
function normalizeClassExpression(value) {
    let output = value;
    let previous;

    do {
        previous = output;
        output = output
            .replace(/([\w$.!]+)\s*\?\s*(['"])['"]\s*:\s*(['"])['"]/g, '$2$2')
            .replace(/(['"])([^'"`]*)\1(?:\.filter\(\s*Boolean\s*\))?(?:\.join\(\s*[^)]*\))/g, '$1$2$1')
            .replace(/\[\s*(['"])([^'"`]*)\1\s*\](?:\.filter\(\s*Boolean\s*\))?\.join\([^)]*\)/g, '$1$2$1')
            .replace(/,\s*(['"])['"]\s*(?=[,\]])/g, '')
            .replace(/(['"])['"]\s*,\s*/g, '')
            .replace(
                /\[\s*(['"])([^'"`]*)\1\s*\](?:\.filter\(\s*Boolean\s*\))?(?:\.join\([^)]*\))?/g,
                '$1$2$1',
            );
    } while (output !== previous);

    return output;
}

/**
 * Removes the `class` keys that lost every token, so no inert entry survives
 * inside a pass-through object.
 */
function pruneEmptyClassKeys(text) {
    return text
        .replace(/^[ \t]*(['"]?)(?:class|inputClass|styleClass)\1\s*:\s*(['"])\2\s*,?[ \t]*\r?\n/gm, '')
        .replace(
            /\{[ \t]*(['"]?)(?:class|inputClass|styleClass)\1\s*:\s*(['"])\2\s*,?[ \t]*\}/g,
            '{}',
        );
}

/** Pushes one edit per class literal found between `from` and `to`. */
function cleanStringLiteralsInRegion(text, from, to, edits) {
    let cursor = from;

    while (cursor < to) {
        const char = text[cursor];

        if (char === "'" || char === '"' || char === '`') {
            const end = skipString(text, cursor);
            const inner = text.slice(cursor + 1, end - 1);

            if (!inner.includes('${') && !isJoinSeparator(text, cursor)) {
                const cleaned = stripCosmeticClasses(inner);

                if (cleaned !== inner) {
                    edits.push({ start: cursor + 1, end: end - 1, text: cleaned });
                }
            }

            cursor = end;
            continue;
        }

        cursor += 1;
    }
}


/* -------------------------------------------------------------------------
 * 2. Tiny scanner for object literals inside `:pt` and `*Pt` constants
 * ---------------------------------------------------------------------- */

const CLASS_KEYS = new Set(['class', 'inputClass', 'styleClass']);

function skipString(text, index) {
    const quote = text[index];
    let cursor = index + 1;

    while (cursor < text.length) {
        const char = text[cursor];

        if (char === '\\') {
            cursor += 2;
            continue;
        }

        if (char === quote) {
            return cursor + 1;
        }

        cursor += 1;
    }

    return text.length;
}

function splitProperty(text, from, to) {
    let depthBrace = 0;
    let depthParen = 0;
    let depthBracket = 0;
    let cursor = from;

    while (cursor < to) {
        const char = text[cursor];

        if (char === '"' || char === "'" || char === '`') {
            cursor = skipString(text, cursor);
            continue;
        }

        if (char === '{') depthBrace += 1;
        else if (char === '}') depthBrace -= 1;
        else if (char === '(') depthParen += 1;
        else if (char === ')') depthParen -= 1;
        else if (char === '[') depthBracket += 1;
        else if (char === ']') depthBracket -= 1;
        else if (char === ':' && depthBrace === 0 && depthParen === 0 && depthBracket === 0) {
            return { colon: cursor };
        }

        cursor += 1;
    }

    return null;
}

function describeProperty(text, from, to, commaBefore, commaAfter) {
    const raw = text.slice(from, to);
    const leading = raw.search(/\S/);

    if (leading === -1) {
        return null;
    }

    const start = from + leading;
    const end = from + raw.replace(/\s+$/, '').length;
    const split = splitProperty(text, start, end);

    if (!split) {
        return null;
    }

    const rawKey = text.slice(start, split.colon).trim();
    const key = rawKey.replace(/^['"`]|['"`]$/g, '');
    let valueStart = split.colon + 1;

    while (valueStart < end && /\s/.test(text[valueStart])) {
        valueStart += 1;
    }

    const valueText = text.slice(valueStart, end).replace(/\s+$/, '');
    const valueEnd = valueStart + valueText.length;
    const quote = text[valueStart];
    const isStringLiteral =
        (quote === "'" || quote === '"' || quote === '`') && text[valueEnd - 1] === quote;

    return {
        key,
        start,
        end,
        valueStart,
        valueEnd,
        commaBefore,
        commaAfter,
        kind: text[valueStart] === '{' ? 'object' : isStringLiteral ? 'string' : 'other',
        quote,
        stringValue: isStringLiteral ? text.slice(valueStart + 1, valueEnd - 1) : null,
    };
}

function pushProperty(text, properties, from, to, commaBefore, commaAfter) {
    const property = describeProperty(text, from, to, commaBefore, commaAfter);

    if (property) {
        properties.push(property);
    }
}

function scanObject(text, openBrace) {
    const properties = [];
    let cursor = openBrace + 1;
    let depthBrace = 0;
    let depthParen = 0;
    let depthBracket = 0;
    let propStart = cursor;
    let lastComma = -1;

    while (cursor < text.length) {
        const char = text[cursor];

        if (char === '"' || char === "'" || char === '`') {
            cursor = skipString(text, cursor);
            continue;
        }

        if (char === '{') depthBrace += 1;
        else if (char === '[') depthBracket += 1;
        else if (char === '(') depthParen += 1;
        else if (char === ']') depthBracket -= 1;
        else if (char === ')') depthParen -= 1;
        else if (char === '}') {
            if (depthBrace === 0 && depthParen === 0 && depthBracket === 0) {
                pushProperty(text, properties, propStart, cursor, lastComma, -1);
                return { end: cursor, properties };
            }

            depthBrace -= 1;
        } else if (char === ',' && depthBrace === 0 && depthParen === 0 && depthBracket === 0) {
            pushProperty(text, properties, propStart, cursor, lastComma, cursor);
            lastComma = cursor;
            propStart = cursor + 1;
        }

        cursor += 1;
    }

    return { end: text.length, properties };
}

function deletionSpan(property) {
    if (property.commaAfter >= 0) {
        return { start: property.start, end: property.commaAfter + 1 };
    }

    if (property.commaBefore >= 0) {
        return { start: property.commaBefore, end: property.end };
    }

    return { start: property.start, end: property.end };
}

/**
 * A key that owned its whole line must take the line with it, otherwise every
 * deletion leaves an indented blank line behind.
 */
function extendOverLine(text, span) {
    let cursor = span.end;

    while (cursor < text.length && (text[cursor] === ' ' || text[cursor] === '\t')) {
        cursor += 1;
    }

    let lineBreak = 0;

    if (text[cursor] === '\r') {
        lineBreak = text[cursor + 1] === '\n' ? 2 : 1;
    } else if (text[cursor] === '\n') {
        lineBreak = 1;
    }

    // Something else still lives on that line, so the span is left untouched.
    if (!lineBreak) {
        return span;
    }

    let start = span.start;

    while (start > 0 && (text[start - 1] === ' ' || text[start - 1] === '\t')) {
        start -= 1;
    }

    const ownsLine = start === 0 || text[start - 1] === '\n' || text[start - 1] === '\r';

    // When another key shares the line, the break belongs to that key: only the
    // span is removed, never the line break.
    return ownsLine
        ? { start, end: cursor + lineBreak }
        : { start: span.start, end: span.end };
}

/**
 * Walks an object literal, strips cosmetic classes and removes the keys that
 * end up without any class. Returns the edits plus how many keys survive.
 */
function processObject(text, openBrace, deep = false) {
    const { properties } = scanObject(text, openBrace);
    const edits = [];
    let survivors = 0;

    for (const property of properties) {
        if (CLASS_KEYS.has(property.key) && property.kind === 'string') {
            const cleaned = stripCosmeticClasses(property.stringValue);

            if (cleaned === property.stringValue) {
                survivors += 1;
                continue;
            }

            if (cleaned) {
                edits.push({
                    start: property.valueStart,
                    end: property.valueEnd,
                    text: `${property.quote}${cleaned}${property.quote}`,
                });
                survivors += 1;
                continue;
            }

            const span = extendOverLine(text, deletionSpan(property));
            edits.push({ ...span, text: '' });
            continue;
        }

        if (property.kind === 'object') {
            const child = processObject(text, property.valueStart, deep);

            if (child.survivors === 0) {
                const span = extendOverLine(text, deletionSpan(property));
                edits.push({ ...span, text: '' });
                continue;
            }

            edits.push(...child.edits);
            survivors += 1;
            continue;
        }

        // Pass-through values that are expressions (ternaries, arrow functions
        // returning objects) still carry class strings; only their literals can
        // be cleaned safely, since the code itself must stay intact.
        if (deep && property.kind === 'other') {
            const raw = text.slice(property.valueStart, property.valueEnd);
            const cleaned = normalizeClassExpression(cleanClassLiterals(raw));

            if (isEmptyExpression(cleaned) || isInertClassExpression(cleaned)) {
                const span = extendOverLine(text, deletionSpan(property));
                edits.push({ ...span, text: '' });
                continue;
            }

            if (cleaned !== raw) {
                edits.push({ start: property.valueStart, end: property.valueEnd, text: cleaned });
            }

            survivors += 1;
            continue;
        }

        survivors += 1;
    }

    return { edits, survivors };
}

function applyEdits(text, edits) {
    const unique = new Map();

    for (const edit of edits) {
        unique.set(`${edit.start}:${edit.end}`, edit);
    }

    const ordered = [...unique.values()].sort((a, b) => a.start - b.start || b.end - a.end);
    const kept = [];
    let coveredUntil = -1;

    // An edit swallowed by a wider one (a key that gets deleted as a whole)
    // would be applied against shifted offsets, so it is dropped.
    for (const edit of ordered) {
        if (edit.start < coveredUntil) {
            continue;
        }

        kept.push(edit);
        coveredUntil = Math.max(coveredUntil, edit.end);
    }

    let output = text;

    for (const edit of kept.reverse()) {
        if (process.env.PV_DEBUG) {
            const preview = text
                .slice(Math.max(0, edit.start - 24), edit.end + 24)
                .replace(/\r/g, '<CR>')
                .replace(/\n/g, '<LF>');

            console.log(`  edit ${edit.start}..${edit.end} -> ${JSON.stringify(edit.text)}\n    ${preview}`);
        }

        output = output.slice(0, edit.start) + edit.text + output.slice(edit.end);
    }

    return output;
}

/* -------------------------------------------------------------------------
 * 3. Attribute helpers for the template section
 * ---------------------------------------------------------------------- */

function readAttributeValue(text, quoteIndex) {
    const quote = text[quoteIndex];
    let cursor = quoteIndex + 1;

    while (cursor < text.length) {
        const char = text[cursor];

        if (char === '\\') {
            cursor += 2;
            continue;
        }

        if (char === quote) {
            return { end: cursor, value: text.slice(quoteIndex + 1, cursor) };
        }

        if (quote === '"' && char === "'") {
            cursor = skipString(text, cursor);
            continue;
        }

        cursor += 1;
    }

    return { end: text.length - 1, value: text.slice(quoteIndex + 1) };
}

/**
 * Removes a template attribute without leaving a hole behind: an attribute that
 * owned its line takes the whole line with it, an attribute that shared the line
 * takes its neighbouring spacing so the remaining attributes stay aligned.
 */
function removeTagAttribute(text, attributeStart, attributeEnd) {
    let start = attributeStart;

    while (start > 0 && (text[start - 1] === ' ' || text[start - 1] === '\t')) {
        start -= 1;
    }

    let tokenStart = start;

    while (tokenStart < attributeEnd && (text[tokenStart] === ' ' || text[tokenStart] === '\t')) {
        tokenStart += 1;
    }

    const ownsLine = start === 0 || text[start - 1] === '\n' || text[start - 1] === '\r';

    let after = attributeEnd;

    while (after < text.length && (text[after] === ' ' || text[after] === '\t')) {
        after += 1;
    }

    const lineBreak = text[after] === '\r'
        ? (text[after + 1] === '\n' ? 2 : 1)
        : (text[after] === '\n' ? 1 : 0);

    if (ownsLine && lineBreak) {
        return { start, end: after + lineBreak, text: '' };
    }

    if (ownsLine) {
        return { start: tokenStart, end: after, text: '' };
    }

    if (after > attributeEnd) {
        return { start: tokenStart, end: after, text: '' };
    }

    return { start, end: attributeEnd, text: '' };
}

function removeAttribute(text, attributeStart, attributeEnd) {
    return removeTagAttribute(text, attributeStart, attributeEnd);
}

/**
 * Removes every `:pt` attribute that ended up empty and inlines the cleaned
 * version of the ones that still carry functional settings.
 */
function processTemplate(text, emptyConstants) {
    const edits = [];
    const pattern = /:pt=(["'])/g;
    let match = pattern.exec(text);

    while (match) {
        const quoteIndex = match.index + match[0].length - 1;
        const { end, value } = readAttributeValue(text, quoteIndex);
        const trimmed = value.trim();
        let attributeStart = match.index;

        while (attributeStart > 0 && /[ \t]/.test(text[attributeStart - 1])) {
            attributeStart -= 1;
        }

        if (/^[A-Za-z_$][\w$]*$/.test(trimmed)) {
            if (emptyConstants.has(trimmed)) {
                edits.push(removeAttribute(text, attributeStart, end + 1));
            }

            match = pattern.exec(text);
            continue;
        }
        if (trimmed.startsWith('{')) {
            const objectStart = text.indexOf('{', quoteIndex);
            const result = processObject(text, objectStart);

            if (result.survivors === 0) {
                edits.push(removeAttribute(text, attributeStart, end + 1));
            } else {
                edits.push(...result.edits);
            }
        }

        match = pattern.exec(text);
    }

    return edits;
}

/* -------------------------------------------------------------------------
 * 4. PrimeVue tags: `class` / `inputClass` attributes
 * ---------------------------------------------------------------------- */

const PRIMEVUE_TAGS = new Set([
    'Accordion', 'AccordionContent', 'AccordionHeader', 'AccordionPanel', 'AnimateOnScroll',
    'AutoComplete', 'Avatar', 'AvatarGroup', 'Badge', 'BlockUI', 'Breadcrumb', 'Button', 'ButtonGroup',
    'Card', 'Carousel', 'CascadeSelect', 'Chart', 'Checkbox', 'Chip', 'Chips', 'ColorPicker',
    'Column', 'ColumnGroup', 'ConfirmDialog', 'ConfirmPopup', 'ContextMenu', 'DataTable', 'DataView',
    'DatePicker', 'DeferredContent', 'Dialog', 'Divider', 'Dock', 'Drawer', 'Editor', 'Fieldset',
    'FileUpload', 'FloatLabel', 'Fluid', 'Galleria', 'Gallery', 'IconField', 'IftaLabel', 'Image',
    'ImageCompare', 'Inplace', 'InputColor', 'InputGroup', 'InputGroupAddon', 'InputIcon', 'InputMask',
    'InputNumber', 'InputOtp', 'InputPassword', 'InputTags', 'InputText', 'InputTextarea', 'Knob',
    'Listbox', 'Mask', 'MegaMenu', 'Menu', 'Menubar', 'Message', 'MeterGroup', 'MultiSelect',
    'OrderList', 'OrganizationChart', 'OverlayBadge', 'OverlayPanel', 'Paginator', 'Panel', 'PanelMenu',
    'Password', 'PickList', 'Popover', 'ProgressBar', 'ProgressSpinner', 'RadioButton',
    'RadioButtonGroup', 'Rating', 'ScrollArea', 'ScrollPanel', 'ScrollTop', 'Select', 'SelectButton',
    'Sidebar', 'Skeleton', 'Slider', 'SpeedDial', 'SplitButton', 'Splitter', 'SplitterPanel', 'Step',
    'StepItem', 'StepList', 'StepPanel', 'StepPanels', 'Stepper', 'StepperPanel', 'Steps', 'Tab',
    'TabList', 'TabPanel', 'TabPanels', 'Tabs', 'TabView', 'Tag', 'Terminal', 'Textarea', 'TieredMenu',
    'Timeline', 'Toast', 'ToggleButton', 'ToggleSwitch', 'Toolbar', 'Tooltip', 'Tree', 'TreeSelect',
    'TreeTable', 'TriStateCheckbox', 'VirtualScroller',
]);

function findClosingBracket(text, openBracket) {
    let depth = 0;
    let cursor = openBracket;

    while (cursor < text.length) {
        const char = text[cursor];

        if (char === "'" || char === '"' || char === '`') {
            cursor = skipString(text, cursor);
            continue;
        }

        if (char === '[') {
            depth += 1;
        } else if (char === ']') {
            depth -= 1;

            if (depth === 0) {
                return cursor;
            }
        }

        cursor += 1;
    }

    return text.length;
}

function findTagEnd(text, from) {
    let index = from;

    while (index < text.length) {
        const char = text[index];

        if (char === '"' || char === "'") {
            index = skipString(text, index);
            continue;
        }

        if (char === '>') {
            return index;
        }

        index += 1;
    }

    return text.length;
}

function isClassAttributeName(name) {
    const bare = name.replace(/^(?::|v-bind:)/, '');

    return /^(class|inputClass|styleClass|pt|[A-Za-z_$][\w$]*Class|[A-Za-z_$][\w$]*Pt)$/.test(bare);
}

function processComponentAttributes(text) {
    const edits = [];
    const tagPattern = /<([A-Z][A-Za-z0-9]*)/g;
    let match = tagPattern.exec(text);

    while (match) {
        if (!PRIMEVUE_TAGS.has(match[1])) {
            match = tagPattern.exec(text);
            continue;
        }

        const cursor = match.index + match[0].length;
        const tagEnd = findTagEnd(text, cursor);
        const tagText = text.slice(cursor, tagEnd);
        const attributePattern = /(^|\s)([:@]?[\w.-]+)\s*=\s*(["'])/g;
        let attribute = attributePattern.exec(tagText);

        while (attribute) {
            const quoteIndex = cursor + attribute.index + attribute[0].length - 1;
            const { end, value } = readAttributeValue(text, quoteIndex);
            const attributeStart = cursor + attribute.index;
            const isBound = attribute[2].startsWith(':') || attribute[2].startsWith('@') || attribute[2].startsWith('v-bind:');

            attributePattern.lastIndex = end - cursor;

            if (!isClassAttributeName(attribute[2])) {
                attribute = attributePattern.exec(tagText);
                continue;
            }

            if (!isBound) {
                const cleaned = stripCosmeticClasses(value);

                if (cleaned !== value) {
                    if (cleaned) {
                        edits.push({ start: quoteIndex, end: end + 1, text: `${attribute[3]}${cleaned}${attribute[3]}` });
                    } else {
                        edits.push(removeAttribute(text, attributeStart, end + 1));
                    }
                }

                attribute = attributePattern.exec(tagText);
                continue;
            }

            const trimmed = value.trim();

            // A literal object is the pass-through config itself: keys can be
            // deleted instead of just emptied.
            if (trimmed.startsWith('{') && trimmed.endsWith('}')) {
                const objectStart = text.indexOf('{', quoteIndex);
                const result = processObject(text, objectStart, true);

                if (process.env.PV_DEBUG) {
                    console.log(`  pt-object ${JSON.stringify(attribute[2])} survivors=${result.survivors} edits=${result.edits.length}`);
                }

                if (result.survivors === 0) {
                    edits.push(removeAttribute(text, attributeStart, end + 1));
                } else {
                    edits.push(...result.edits);
                }

                attribute = attributePattern.exec(tagText);
                continue;
            }

            const cleaned = normalizeClassExpression(cleanInlineClassKeys(cleanClassLiterals(value)));

            if (cleaned !== value) {
                if (isEmptyExpression(cleaned)) {
                    edits.push(removeAttribute(text, attributeStart, end + 1));
                } else {
                    edits.push({ start: quoteIndex + 1, end, text: cleaned });
                }
            }

            attribute = attributePattern.exec(tagText);
        }

        tagPattern.lastIndex = tagEnd;
        match = tagPattern.exec(text);
    }

    return edits;
}

/* -------------------------------------------------------------------------
 * 5. File processing
 * ---------------------------------------------------------------------- */

function collectVueFiles(directory, files = []) {
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
        const fullPath = join(directory, entry.name);

        if (entry.isDirectory()) {
            collectVueFiles(fullPath, files);
            continue;
        }

        if (extname(entry.name) === '.vue') {
            files.push(fullPath);
        }
    }

    return files;
}

function isPtConstant(name) {
    return /Pt$/.test(name) || name === 'pt' || name === 'dpt';
}

/**
 * String and array constants that hold class lists (`const rowClass = '...'`,
 * `const buttonClasses = ['...']`) keep the overrides as well.
 */
function processClassConstants(text) {
    const edits = [];
    const pattern = /const\s+([A-Za-z_$][\w$]*)\s*=\s*(['"`]|\[)/g;
    let match = pattern.exec(text);

    while (match) {
        const name = match[1];

        if (isPtConstant(name) || !/(Class|Classes)$/.test(name)) {
            match = pattern.exec(text);
            continue;
        }

        const valueStart = match.index + match[0].length - 1;

        if (match[2] === '[') {
            let regionEnd = findClosingBracket(text, valueStart);

            // `[...].filter(Boolean).join(' ')` belongs to the region, otherwise
            // the collapsed array would keep a dangling call.
            const tail = /^(?:\.filter\(\s*Boolean\s*\))?\.join\([^)]*\)/.exec(
                text.slice(regionEnd + 1),
            );

            if (tail) {
                regionEnd += tail[0].length;
            }

            const raw = text.slice(valueStart, regionEnd + 1);

            if (!raw.includes('${')) {
                const cleaned = normalizeClassExpression(cleanClassLiterals(raw));

                if (cleaned !== raw) {
                    edits.push({ start: valueStart, end: regionEnd + 1, text: cleaned });
                }
            }
        } else {
            const end = skipString(text, valueStart);
            const inner = text.slice(valueStart + 1, end - 1);

            if (!inner.includes('${')) {
                const cleaned = stripCosmeticClasses(inner);

                if (cleaned !== inner) {
                    edits.push({ start: valueStart + 1, end: end - 1, text: cleaned });
                }
            }
        }

        match = pattern.exec(text);
    }

    return edits;
}

/**
 * Collects every `*Pt` object declaration, including the ones wrapped in
 * `computed()` so the object can still be walked node by node.
 */
function collectPtDeclarations(text) {
    const patterns = [
        /const\s+([A-Za-z_$][\w$]*)\s*=\s*\{/g,
        /const\s+([A-Za-z_$][\w$]*)\s*=\s*computed\(\s*\(\s*\)\s*=>\s*\(?\s*\{/g,
    ];
    const declarations = [];

    for (const pattern of patterns) {
        let match = pattern.exec(text);

        while (match) {
            declarations.push({
                name: match[1],
                statementStart: match.index,
                openBrace: match.index + match[0].length - 1,
            });

            match = pattern.exec(text);
        }
    }

    return declarations.sort((a, b) => a.openBrace - b.openBrace);
}

/**
 * One cleaning snapshot: every edit is computed against the same text, so two
 * deletions that share a line can swallow each other. The caller repeats the
 * snapshot until it settles.
 */
function transformOnce(text) {
    const edits = [];
    const emptyConstants = new Set();

    for (const declaration of collectPtDeclarations(text)) {
        if (!isPtConstant(declaration.name)) {
            continue;
        }

        const { openBrace } = declaration;
        const result = processObject(text, openBrace, true);

        if (result.survivors > 0) {
            edits.push(...result.edits);
            continue;
        }

        emptyConstants.add(declaration.name);

        const { end } = scanObject(text, openBrace);
        let declarationEnd = text.indexOf(';', end);

        if (declarationEnd === -1) {
            declarationEnd = end + 1;
        }

        let start = declaration.statementStart;

        while (start > 0 && /[ \t]/.test(text[start - 1])) {
            start -= 1;
        }

        let finish = declarationEnd + 1;

        // The declaration owns its line plus, at most, one blank line that would
        // otherwise stay orphaned where the constant used to be.
        for (let pass = 0; pass < 2; pass += 1) {
            let cursor = finish;

            while (cursor < text.length && /[ \t]/.test(text[cursor])) {
                cursor += 1;
            }

            if (text[cursor] !== '\r' && text[cursor] !== '\n') {
                break;
            }

            finish = cursor + (text[cursor] === '\r' && text[cursor + 1] === '\n' ? 2 : 1);
        }

        edits.push({ start, end: finish, text: '' });
    }

    edits.push(...processTemplate(text, emptyConstants));
    edits.push(...processComponentAttributes(text));
    edits.push(...processClassConstants(text));

    return { text: pruneEmptyClassKeys(applyEdits(text, edits)), edits: edits.length };
}

function processFile(file) {
    const original = readFileSync(file, 'utf8');
    let current = original;
    let edits = 0;

    for (let pass = 0; pass < 5; pass += 1) {
        const result = transformOnce(current);
        edits += result.edits;

        if (result.text === current) {
            break;
        }

        current = result.text;
    }

    // A removed attribute or key can leave a line ending in spaces; files that are
    // rewritten anyway get the trailing whitespace trimmed to keep the diff clean.
    const output = current === original ? original : current.replace(/[ \t]+(?=\r?\n)/g, '');

    if (!DRY && output !== original) {
        writeFileSync(file, output, 'utf8');
    }

    return { file, changed: output !== original, edits };
}

const files = process.env.PV_FILE ? [process.env.PV_FILE] : collectVueFiles(ROOT);
let touched = 0;
let totalEdits = 0;

for (const file of files) {
    const result = processFile(file);

    if (result.changed) {
        touched += 1;
        totalEdits += result.edits;
        console.log(`${DRY ? '[dry] ' : ''}${file.replace(ROOT, '')} (${result.edits})`);
    }
}

console.log(`\n${touched} files updated, ${totalEdits} edits.`);
