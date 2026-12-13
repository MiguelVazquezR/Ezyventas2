import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';
import PrimeUI from 'tailwindcss-primeui';

/**
 * Builds a token driven color while keeping Tailwind opacity modifiers working
 * (e.g. bg-gray-900/60). The RGB triples live in resources/css/app.css and are
 * swapped automatically between the light and dark themes.
 */
const tokenColor = (name) => `rgb(var(--ez-${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: ['selector', '[class*="app-dark"]'],
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './vendor/laravel/jetstream/**/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './resources/js/**/*.js'
    ],
    theme: {
        screens: {
            sm: '576px',
            md: '768px',
            lg: '992px',
            xl: '1200px',
            '3xl': '1400px',
            '2xl': '1920px'
        },
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            /**
             * Readable type scale. The root font size is 14px, so the default
             * Tailwind scale rendered way too small for a POS used all day.
             * Never go below 3xs (10.5px); prefer 2xs (11.5px) for micro copy.
             */
            fontSize: {
                '3xs': ['10.5px', { lineHeight: '14px' }],
                '2xs': ['11.5px', { lineHeight: '16px' }],
                xs: ['13px', { lineHeight: '18px' }],
                sm: ['14px', { lineHeight: '20px' }],
                base: ['15px', { lineHeight: '22px' }],
                lg: ['16.5px', { lineHeight: '23px' }],
                xl: ['18px', { lineHeight: '25px' }],
                '2xl': ['22px', { lineHeight: '29px' }],
                '3xl': ['26px', { lineHeight: '33px' }],
                '4xl': ['32px', { lineHeight: '39px' }],
                '5xl': ['40px', { lineHeight: '48px' }],
            },
            colors: {
                primary: '#FE6A12',
                primarylight: '#FFE4D2',
                secondary: '#E9A527',
                secondarylight: '#F8E2BA',
                redDanger: tokenColor('red-500'),
                grayD9: '#D9D9D9',
                gray99: '#999999',
                gray9A: '#9A9A9A',
                grayF2: '#F2F2F2',
                gray66: '#666666',
                gray77: '#777777',
                gray37: '#373737',
                black1: '#1A1A1A',
                black2: '#0D0D0D',

                /**
                 * High contrast neutral scale (light and dark aware).
                 * On white: text-gray-400 ~ 4.5:1, text-gray-500 ~ 7:1.
                 * gray-200 is the minimum border tone that reads on white.
                 */
                gray: {
                    0: tokenColor('gray-0'),
                    50: tokenColor('gray-50'),
                    100: tokenColor('gray-100'),
                    200: tokenColor('gray-200'),
                    300: tokenColor('gray-300'),
                    400: tokenColor('gray-400'),
                    500: tokenColor('gray-500'),
                    600: tokenColor('gray-600'),
                    700: tokenColor('gray-700'),
                    800: tokenColor('gray-800'),
                    900: tokenColor('gray-900'),
                    950: tokenColor('gray-950'),
                },

                /**
                 * Danger scale. Overrides Tailwind's default red so every
                 * destructive action (errors, delete buttons, warnings) paints
                 * the brand danger red (#EC003F at red-500) in both themes.
                 */
                red: {
                    50: tokenColor('red-50'),
                    100: tokenColor('red-100'),
                    200: tokenColor('red-200'),
                    300: tokenColor('red-300'),
                    400: tokenColor('red-400'),
                    500: tokenColor('red-500'),
                    600: tokenColor('red-600'),
                    700: tokenColor('red-700'),
                    800: tokenColor('red-800'),
                    900: tokenColor('red-900'),
                    950: tokenColor('red-950'),
                },

                /** Semantic shortcuts so screens do not repeat the scale numbers. */
                ink: {
                    DEFAULT: tokenColor('gray-900'),
                    strong: tokenColor('gray-800'),
                    muted: tokenColor('gray-500'),
                    subtle: tokenColor('gray-400'),
                },
                page: tokenColor('page-background'),
                panel: {
                    DEFAULT: tokenColor('surface-background'),
                    inner: tokenColor('surface-inner'),
                },
                /** Matte backdrop behind product photos (#EEEEEE, light theme). */
                'product-image': tokenColor('product-image'),

                /** Accent palette from the reference UI (soft = badge bg, strong = text). */
                accent: {
                    orange: tokenColor('accent-orange'),
                    'orange-soft': tokenColor('accent-orange-soft'),
                    'orange-strong': tokenColor('accent-orange-strong'),
                    blue: tokenColor('accent-blue'),
                    'blue-soft': tokenColor('accent-blue-soft'),
                    'blue-strong': tokenColor('accent-blue-strong'),
                    green: tokenColor('accent-green'),
                    'green-soft': tokenColor('accent-green-soft'),
                    'green-strong': tokenColor('accent-green-strong'),
                    purple: tokenColor('accent-purple'),
                    'purple-soft': tokenColor('accent-purple-soft'),
                    'purple-strong': tokenColor('accent-purple-strong'),
                },
            },
            // --- CUSTOM ANIMATIONS ---
            keyframes: {
                'swing-with-pause': {
                    '0%': { transform: 'rotate(0deg)' },
                    '4%': { transform: 'rotate(30deg)' },
                    '10%': { transform: 'rotate(-25deg)' },
                    '12%': { transform: 'rotate(20deg)' },
                    '16%': { transform: 'rotate(-20deg)' },
                    '20%': { transform: 'rotate(0deg)' },
                    '100%': { transform: 'rotate(0deg)' },
                },
                'ping-with-pause': {
                    '0%': { transform: 'scale(1)', opacity: '0.8' },
                    '20%': { transform: 'scale(2.2)', opacity: '0' },
                    '100%': { transform: 'scale(2.2)', opacity: '0' },
                },
                'sparkle': {
                    '0%, 100%': { transform: 'scale(1) rotate(0deg)' },
                    '50%': { transform: 'scale(1.20) rotate(15deg)' },
                },
                /** Hand that taps down towards the option lists: the left side of
                 *  the hint row, quick enough to read as a cue on its own. */
                'point-hint': {
                    '0%, 100%': { transform: 'translateY(0) rotate(-6deg)' },
                    '50%': { transform: 'translateY(5px) rotate(4deg)' },
                },
            },
            animation: {
                'swing': 'swing-with-pause 4s infinite ease-in-out',
                'ping-pause': 'ping-with-pause 3s cubic-bezier(0, 0, 0.2, 1) infinite',
                'sparkle': 'sparkle 1.5s ease-in-out infinite',
                'point-hint': 'point-hint 1.8s ease-in-out infinite',
            }
        },
    },
    variants: {
        extend: {
            display: ['print'],
            padding: ['print'],
            margin: ['print'],
            backgroundColor: ['print'],
            textColor: ['print'],
            boxShadow: ['print'],
        },
    },
    plugins: [
        forms({ strategy: 'class' }), // 👈 antes: forms
        typography,
        PrimeUI
    ],
};