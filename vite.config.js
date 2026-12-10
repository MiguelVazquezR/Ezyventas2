import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import Components from 'unplugin-vue-components/vite';
import { PrimeVueResolver } from '@primevue/auto-import-resolver';

// PrimeVue only writes the InputNumber model on blur or Enter, so live totals
// (cash count difference, change due, subtotals) lagged one click behind. The
// wrapper emits the parsed value on every keystroke while keeping the PrimeVue
// API, so this resolver runs before PrimeVueResolver and applies app-wide.
const liveInputNumberResolver = (name) =>
    name === 'InputNumber' ? { from: '@/Components/Inputs/LiveInputNumber.vue' } : undefined;

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/js/app.js',
            ],
            refresh: true,
            // Herd secures this site over HTTPS, so the dev server reuses its
            // certificate to avoid mixed-content blocking. The host is passed
            // explicitly because, when it is auto-detected, the plugin derives it
            // from the project folder ("Ezyventas2") and that capitalization does
            // not match the lowercase Host header browsers send.
            detectTls: 'ezyventas2.test',
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        Components({
            resolvers: [
                liveInputNumberResolver,
                PrimeVueResolver()
            ]
        })
    ],
    // The inference Web Worker imports ONNX Runtime Web and zxing-wasm, so it is
    // built as an ES module (code splitting is required for that). Nothing else
    // in the app changes: the main bundle stays an ES module as before.
    worker: {
        format: 'es',
    },
    // Discovering dependencies on demand is slow here (esbuild needs several
    // seconds to bundle them, and Vite reloads the page once every time it finds
    // a new one), so every package the app imports is listed here and bundled
    // during dev server startup instead. When a page starts importing a package
    // that is missing from this list, add it to the matching group; until then
    // Vite discovers it on its own, only with the reload delay.
    optimizeDeps: {
        include: [
            // Core runtime
            'vue',
            'axios',
            'uuid',
            '@inertiajs/vue3',
            'laravel-vite-plugin/inertia-helpers',
            'lodash/debounce',
            'date-fns',
            'diff',
            '@vueuse/core',
            // PrimeVue theming and services
            '@primeuix/themes',
            '@primeuix/themes/aura',
            '@primeuix/themes/aura-compat',
            '@primeuix/themes/lara',
            '@primeuix/themes/nora',
            'primevue/config',
            'primevue/toastservice',
            'primevue/confirmationeventbus',
            'primevue/usetoast',
            'primevue/useconfirm',
            // PrimeVue components
            'primevue/accordion',
            'primevue/accordioncontent',
            'primevue/accordionheader',
            'primevue/accordionpanel',
            'primevue/autocomplete',
            'primevue/avatar',
            'primevue/avatargroup',
            'primevue/badge',
            'primevue/breadcrumb',
            'primevue/button',
            'primevue/card',
            'primevue/chart',
            'primevue/checkbox',
            'primevue/chip',
            'primevue/colorpicker',
            'primevue/column',
            'primevue/confirmdialog',
            'primevue/confirmpopup',
            'primevue/datatable',
            'primevue/dataview',
            'primevue/datepicker',
            'primevue/dialog',
            'primevue/divider',
            'primevue/drawer',
            'primevue/editor',
            'primevue/fileupload',
            'primevue/galleria',
            'primevue/iconfield',
            'primevue/image',
            'primevue/inputicon',
            'primevue/inputmask',
            'primevue/inputnumber',
            'primevue/inputtags',
            'primevue/inputtext',
            'primevue/menu',
            'primevue/message',
            'primevue/multiselect',
            'primevue/paginator',
            'primevue/panel',
            'primevue/password',
            'primevue/popover',
            'primevue/progressbar',
            'primevue/progressspinner',
            'primevue/radiobutton',
            'primevue/select',
            'primevue/selectbutton',
            'primevue/skeleton',
            'primevue/slider',
            'primevue/step',
            'primevue/steppanel',
            'primevue/steppanels',
            'primevue/steplist',
            'primevue/stepper',
            'primevue/tab',
            'primevue/tablist',
            'primevue/tabpanel',
            'primevue/tabpanels',
            'primevue/tabs',
            'primevue/tag',
            'primevue/textarea',
            'primevue/toast',
            'primevue/toggleswitch',
            'primevue/tooltip',
            // Rich text editor runtime (imported by primevue/editor)
            'quill',
            // Icons, charts and realtime
            '@heroicons/vue/24/solid',
            'aos',
            'canvas-confetti',
            'laravel-echo',
            'pusher-js',
            // Barcode reading (scanner pages) and writing (template preview)
            'zxing-wasm/reader',
            'zxing-wasm/writer',
        ],
    },
    // Comment out this block when the project is not served through Herd/Valet;
    // the dev server then falls back to http://localhost:5173.
    //
    // The certificate, the lowercase host and allowedHosts are all required:
    // Vite 7 validates the Host header of the HMR WebSocket upgrade
    // case-sensitively, so a capitalized host ("Ezyventas2.test:5173") is
    // rejected with "Unexpected response code: 400". The [vite] client then
    // retries forever, HMR never connects, the page looks frozen and every
    // reload re-transforms the whole page graph.
    server: {
        host: 'ezyventas2.test',
        // Fail loudly when 5173 is taken instead of silently moving to 5174:
        // public/hot and the certificate are bound to this exact port, and a
        // second dev server on another port overwrites the shared dep cache.
        strictPort: true,
        hmr: {
            host: 'ezyventas2.test',
            protocol: 'wss',
        },
        allowedHosts: ['ezyventas2.test', '.ezyventas2.test'],
        // Chokidar walks every directory of this project unless it is told not
        // to, and this repository is huge: node_modules (~8 300 directories),
        // tools/ml (~6 400, it holds a Python virtualenv and the model
        // pipeline), vendor (~2 250) and .git add up to more than 17 000
        // directories. Each one becomes an fs.watch handle, and on Windows every
        // new handle takes close to two seconds once thousands are already open:
        // the event loop stalls while the Sass dependencies of the first page are
        // registered, so the first load froze for half a minute. Only the paths
        // HMR and the full page reload need stay watched.
        watch: {
            ignored: [
                '**/.git/**',
                '**/.idea/**',
                '**/.venv/**',
                '**/.vscode/**',
                '**/node_modules/**',
                '**/vendor/**',
                '**/storage/**',
                '**/bootstrap/cache/**',
                '**/public/build/**',
                '**/public/hot',
                '**/tools/**',
            ],
        },
    },
});
