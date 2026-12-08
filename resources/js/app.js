import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

import PrimeVue from 'primevue/config';
import ConfirmationPlugin from './plugins/confirmation';
import ToastService from 'primevue/toastservice';
import "primeicons/primeicons.css";
import "quill/dist/quill.snow.css";

import '@/assets/styles.scss';
import Ezyventas from './presets/ezyventas';
import { initializeTheme } from './Layouts/composables/layout';
import { initEcho } from './bootstrap';

const appName = import.meta.env.VITE_APP_NAME || 'Ezy Ventas';

// PrimeVue v5 ships under the PrimeUI license and requires a key. The free
// Community key is inlined into the bundle, which the license explicitly allows.
const primeuiLicense = (import.meta.env.VITE_PRIMEUI_LICENSE || '').trim();

if (!primeuiLicense) {
    console.warn(
        '[ezyventas] VITE_PRIMEUI_LICENSE is empty, so PrimeVue renders the "Invalid PrimeUI License" notice. ' +
            'Apply for the free Community key at https://primeui.dev/licenses/community, add it to .env and rebuild.',
    );
}

createInertiaApp({
    // When a page has no <Head title>, fall back to the app name only so the
    // browser tab never shows a stray " - " prefix.
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        // Restore the saved theme before the first Inertia page renders.
        initializeTheme();

        // Defer WebSocket initialization to authenticated users only
        if (props.initialPage.props.auth?.user) {
            initEcho();
        }

        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(PrimeVue, {
                // Spread the key only when it exists, so a missing key is reported
                // as "unconfigured" instead of "malformed".
                ...(primeuiLicense ? { license: primeuiLicense } : {}),
                locale: {
                    selectionMessage: '{0} elementos seleccionados',
                    choose: 'Seleccionar',
                    cancel: 'Cancelar',
                    accept: 'Si',
                    reject: 'No',
                    dateFormat: 'dd/mm/yy',
                    dayNames: ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'],
                    dayNamesShort: ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'],
                    dayNamesMin: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
                    monthNames: ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
                    monthNamesShort: ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'],
                    today: 'Hoy',
                    weekHeader: 'Sm',
                    weak: 'Débil',
                    medium: 'Medio',
                    strong: 'Fuerte',
                    passwordPrompt: 'Ingrese una contraseña',
                    emptyMessage: 'No se encontraron resultados',
                    pending: 'Pendiente',
                    emptySearchMessage: 'No se encontraron resultados',
                    // FileUpload (modo básico) lee estas dos claves del locale.
                    fileChosenMessage: '{0} archivos',
                    noFileChosenMessage: 'Ningún archivo seleccionado',
                },
                theme: {
                    preset: Ezyventas,
                    options: {
                        darkModeSelector: '.app-dark'
                    }
                }
            })
            .use(ToastService)
            .use(ConfirmationPlugin)
            .mount(el);
    },
    progress: {
        color: '#FE6A12',
    },
});
