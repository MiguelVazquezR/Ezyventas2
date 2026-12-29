/**
 * Artwork of the gift card the point of sale sells.
 *
 * The merchant picks a palette, an ornament and a background in the gift card
 * template editor; the text layout is fixed (amount, title, recipient and
 * expiry). This module is the single catalogue of those choices: the editor,
 * the live preview and the terminal all read the same names, and the defaults
 * are the same ones the API writes when a template arrives incomplete.
 */

/** Type of the print template that stores the design of the card. */
export const GIFT_CARD_DESIGN_TYPE = 'tarjeta_regalo';

/** Colors every card has, written as `#RRGGBB`. */
export const GIFT_CARD_COLOR_KEYS = ['from', 'to', 'accent'];

/** Artwork of a business that has not customized its gift card yet. */
export const DEFAULT_GIFT_CARD_DESIGN = {
    from: '#FE6A12',
    to: '#FBBF24',
    accent: '#FDE68A',
    ornament: 'bow',
    pattern: 'bubbles',
};

/** Ornaments painted on top of the card. */
export const GIFT_CARD_ORNAMENTS = [
    { value: 'bow', label: 'Moño' },
    { value: 'ribbon', label: 'Listón' },
    { value: 'stars', label: 'Estrellas' },
    { value: 'sparkles', label: 'Brillos' },
    { value: 'confetti', label: 'Confeti' },
    { value: 'none', label: 'Sin adorno' },
];

/** Patterns painted behind the text of the card. */
export const GIFT_CARD_PATTERNS = [
    { value: 'bubbles', label: 'Burbujas' },
    { value: 'gift_box', label: 'Cajas de regalo' },
    { value: 'stars', label: 'Estrellas' },
    { value: 'confetti', label: 'Confeti' },
    { value: 'none', label: 'Sin patrón' },
];

/** Ready-made combinations the merchant applies with a single click. */
export const GIFT_CARD_PALETTES = [
    { value: 'sunset', label: 'Atardecer', from: '#FE6A12', to: '#FBBF24', accent: '#FDE68A' },
    { value: 'berry', label: 'Frambuesa', from: '#DB2777', to: '#F472B6', accent: '#FBCFE8' },
    { value: 'ocean', label: 'Océano', from: '#0EA5E9', to: '#6366F1', accent: '#BAE6FD' },
    { value: 'forest', label: 'Bosque', from: '#059669', to: '#84CC16', accent: '#D9F99D' },
    { value: 'night', label: 'Noche', from: '#312E81', to: '#6366F1', accent: '#C7D2FE' },
    { value: 'gold', label: 'Oro', from: '#B45309', to: '#F59E0B', accent: '#FEF08A' },
];

const HEX_COLOR = /^#[0-9a-fA-F]{6}$/;

const values = (options) => options.map((option) => option.value);

/**
 * Complete design for the given template content: a missing or unknown color,
 * ornament or pattern falls back to the default, so the card always paints.
 */
export function normalizeGiftCardDesign(design) {
    const source = design && typeof design === 'object' ? design : {};
    const normalized = { ...DEFAULT_GIFT_CARD_DESIGN };

    GIFT_CARD_COLOR_KEYS.forEach((key) => {
        if (typeof source[key] === 'string' && HEX_COLOR.test(source[key])) {
            normalized[key] = source[key].toUpperCase();
        }
    });

    if (values(GIFT_CARD_ORNAMENTS).includes(source.ornament)) {
        normalized.ornament = source.ornament;
    }

    if (values(GIFT_CARD_PATTERNS).includes(source.pattern)) {
        normalized.pattern = source.pattern;
    }

    return normalized;
}

/** Whether the design still uses the three colors of the given palette. */
export function matchesGiftCardPalette(design, palette) {
    return GIFT_CARD_COLOR_KEYS.every(
        (key) => String(design?.[key] ?? '').toUpperCase() === palette[key].toUpperCase(),
    );
}

/** A design color turned into `rgba()` so shadows and layers can fade it. */
export function withAlpha(hexColor, alpha) {
    const hex = String(hexColor ?? '').replace('#', '');
    const safe = HEX_COLOR.test(`#${hex}`) ? hex : '000000';
    const channels = [0, 2, 4].map((start) => parseInt(safe.slice(start, start + 2), 16));

    return `rgba(${channels.join(', ')}, ${alpha})`;
}
