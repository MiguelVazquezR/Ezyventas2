// PrimeVue v5 assumes a 16px document root. This app keeps the 14px root, so the
// compat variant keeps every component size identical to the v4 baseline.
import Aura from '@primeuix/themes/aura-compat';
import { definePreset } from '@primeuix/themes';

/**
 * Neutral scale shared with Tailwind.
 *
 * Every value points to the CSS custom property declared in
 * resources/css/app.css, so PrimeVue components and Tailwind utilities always
 * use the exact same gray, and both switch together between light and dark.
 */
const grayToken = (step) => `rgb(var(--ez-gray-${step}))`;

const neutralScale = {
    0: grayToken(0),
    50: grayToken(50),
    100: grayToken(100),
    200: grayToken(200),
    300: grayToken(300),
    400: grayToken(400),
    500: grayToken(500),
    600: grayToken(600),
    700: grayToken(700),
    800: grayToken(800),
    900: grayToken(900),
    950: grayToken(950),
};

/**
 * Danger scale shared with Tailwind.
 *
 * Anchored on the brand danger red (#EC003F at step 500), declared once in
 * resources/css/app.css. Overriding the primitive palette makes every
 * danger/error token resolve to the same red the Tailwind red-* utilities use.
 */
const dangerToken = (step) => `rgb(var(--ez-red-${step}))`;

const dangerScale = {
    50: dangerToken(50),
    100: dangerToken(100),
    200: dangerToken(200),
    300: dangerToken(300),
    400: dangerToken(400),
    500: dangerToken(500),
    600: dangerToken(600),
    700: dangerToken(700),
    800: dangerToken(800),
    900: dangerToken(900),
    950: dangerToken(950),
};

const Ezyventas = definePreset(Aura, {
    primitive: {
        red: dangerScale
    },
    semantic: {
        // Brand orange
        primary: {
            50: '#FFF4EC',
            100: '#FFE4D2',
            200: '#FFC7A6',
            300: '#FFA573',
            400: '#FF8742',
            500: '#FE6A12',
            600: '#E25A08',
            700: '#BC4A06',
            800: '#973C08',
            900: '#7A330A',
            950: '#421A05'
        },
        colorScheme: {
            light: {
                surface: neutralScale,
                primary: {
                    color: '{primary.500}',
                    contrastColor: '#ffffff',
                    hoverColor: '{primary.600}',
                    activeColor: '{primary.700}'
                },
                highlight: {
                    background: '{primary.50}',
                    focusBackground: '{primary.100}',
                    color: '{primary.900}',
                    focusColor: '{primary.950}'
                },
                // Body copy: near black instead of the faint Aura default.
                text: {
                    color: '{surface.900}',
                    hoverColor: '{surface.950}',
                    mutedColor: '{surface.500}',
                    hoverMutedColor: '{surface.600}'
                },
                // Cards, panels and popovers.
                content: {
                    background: '{surface.0}',
                    hoverBackground: '{surface.50}',
                    borderColor: '{surface.200}',
                    color: '{text.color}',
                    hoverColor: '{text.hover.color}'
                },
                // Inputs and selects: the field sits one step below the white
                // panel, so it reads as an inset control instead of a floating box.
                formField: {
                    background: '{surface.50}',
                    disabledBackground: '{surface.100}',
                    filledBackground: '{surface.100}',
                    filledHoverBackground: '{surface.100}',
                    filledFocusBackground: '{surface.50}',
                    // Field outlines stay whisper-soft (gray-200, ~#D1D9E3) so the
                    // input reads by its fill, not by a dark frame. The border only
                    // gains weight on hover (gray-300) and turns brand orange on focus.
                    borderColor: '{surface.200}',
                    hoverBorderColor: '{surface.300}',
                    focusBorderColor: '{primary.color}',
                    color: '{surface.900}',
                    disabledColor: '{surface.400}',
                    placeholderColor: '{surface.400}',
                    floatLabelColor: '{surface.500}',
                    floatLabelFocusColor: '{primary.700}',
                    floatLabelActiveColor: '{surface.500}',
                    iconColor: '{surface.500}'
                },
                list: {
                    option: {
                        focusBackground: '{surface.100}',
                        selectedBackground: '{highlight.background}',
                        selectedFocusBackground: '{highlight.focus.background}',
                        color: '{text.color}',
                        focusColor: '{text.hover.color}',
                        selectedColor: '{highlight.color}',
                        selectedFocusColor: '{highlight.focus.color}',
                        icon: {
                            color: '{surface.500}',
                            focusColor: '{surface.600}'
                        }
                    },
                    optionGroup: {
                        background: 'transparent',
                        color: '{text.muted.color}'
                    }
                }
            },
            dark: {
                surface: neutralScale,
                primary: {
                    color: '{primary.400}',
                    contrastColor: '{surface.950}',
                    hoverColor: '{primary.300}',
                    activeColor: '{primary.200}'
                },
                text: {
                    color: '{surface.0}',
                    hoverColor: '{surface.0}',
                    mutedColor: '{surface.400}',
                    hoverMutedColor: '{surface.300}'
                },
                content: {
                    background: '{surface.900}',
                    hoverBackground: '{surface.800}',
                    borderColor: '{surface.700}',
                    color: '{text.color}',
                    hoverColor: '{text.hover.color}'
                },
                // Inputs and selects: matte #1a1a1a field inside a #232323 panel.
                formField: {
                    background: '{surface.950}',
                    disabledBackground: '{surface.800}',
                    filledBackground: '{surface.900}',
                    filledHoverBackground: '{surface.800}',
                    filledFocusBackground: '{surface.950}',
                    borderColor: '{surface.600}',
                    hoverBorderColor: '{surface.500}',
                    color: '{surface.0}',
                    disabledColor: '{surface.500}',
                    placeholderColor: '{surface.400}',
                    floatLabelColor: '{surface.400}',
                    floatLabelActiveColor: '{surface.400}',
                    iconColor: '{surface.400}'
                },
                // A selected row keeps a warm brand tint instead of the light
                // theme's cream, which would glow inside a dark panel.
                highlight: {
                    background: 'color-mix(in srgb, {primary.400}, transparent 84%)',
                    focusBackground: 'color-mix(in srgb, {primary.400}, transparent 76%)',
                    color: '{primary.100}',
                    focusColor: '{surface.0}'
                },
                // Dropdowns and list rows (Select, AutoComplete, Listbox, table
                // selection). These tokens mirror the light block on purpose:
                // when the dark scheme omits them the light values survive the
                // switch, so every hovered row paints gray-100 — almost white
                // in dark mode — and the option text disappears behind it.
                list: {
                    option: {
                        focusBackground: '{surface.800}',
                        selectedBackground: '{highlight.background}',
                        selectedFocusBackground: '{highlight.focus.background}',
                        color: '{text.color}',
                        focusColor: '{text.hover.color}',
                        selectedColor: '{highlight.color}',
                        selectedFocusColor: '{highlight.focus.color}',
                        icon: {
                            color: '{surface.400}',
                            focusColor: '{surface.300}'
                        }
                    },
                    optionGroup: {
                        background: 'transparent',
                        color: '{text.muted.color}'
                    }
                }
            }
        }
    },
    /**
     * Selectable pills (SelectButton and the standalone toggle) share one look:
     * a low-contrast gray track where only the selected segment's content rises
     * to white — the PrimeVue default, so the group never turns white as a
     * block when an option is picked. Only colors are declared here — radius,
     * padding and typography stay with the component.
     */
    components: {
        togglebutton: {
            colorScheme: {
                light: {
                    root: {
                        background: '{surface.100}',
                        hoverBackground: '{surface.200}',
                        borderColor: '{surface.100}',
                        color: '{surface.500}',
                        hoverColor: '{surface.700}',
                        checkedColor: '{surface.900}',
                        checkedBorderColor: '{surface.100}'
                    },
                    content: {
                        checkedBackground: '{content.background}'
                    },
                    icon: {
                        color: '{surface.500}',
                        hoverColor: '{surface.700}',
                        checkedColor: '{surface.900}'
                    }
                },
                dark: {
                    root: {
                        background: '{surface.950}',
                        hoverBackground: '{surface.900}',
                        borderColor: '{surface.950}',
                        color: '{surface.400}',
                        hoverColor: '{surface.300}',
                        checkedColor: '{surface.0}',
                        checkedBorderColor: '{surface.950}'
                    },
                    content: {
                        checkedBackground: '{surface.800}'
                    },
                    icon: {
                        color: '{surface.400}',
                        hoverColor: '{surface.300}',
                        checkedColor: '{surface.0}'
                    }
                }
            }
        },
        /**
         * Switches are the smallest control of the app shell, so the Aura track
         * leaves the knob cramped at the 14px root. The track and the knob grow
         * together to keep the same air around the knob in both states
         * (gap = (height - knob) / 2), which is what prevents the overlap seen
         * when the switch is squeezed.
         */
        toggleswitch: {
            root: {
                width: '2.75rem',
                height: '1.75rem'
            },
            handle: {
                size: '1.25rem'
            }
        }
    }
});

export default Ezyventas;
