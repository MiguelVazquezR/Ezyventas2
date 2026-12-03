// Tesla UI — PrimeVue Pass-Through configurations shared by the invoice form sections.
//
// Only the size contract lives here:
//   · height 42px (h-11)
//   · full width, flex alignment for the select variants
//
// Background, border, radius, shadow and text colors come from the semantic
// tokens declared in resources/js/presets/ezyventas.js, so every control follows
// the theme in both light and dark mode without per-instance overrides.

const controlBase = 'h-11 w-full min-w-0 !text-sm transition-colors';

export const inputPt = {
    root: { class: controlBase },
};

export const selectPt = {
    root: { class: `${controlBase} flex items-center` },
};

export const inputNumberPt = {
    root: { class: 'w-full' },
    input: { root: { class: controlBase } },
};

export const readonlyPt = {
    root: { class: `${controlBase} !cursor-default` },
};

export const datePickerPt = {
    root: { class: 'w-full' },
    input: { root: { class: controlBase } },
};

export const autoCompleteInputPt = {
    root: { class: 'w-full' },
    input: { root: { class: controlBase } },
};
