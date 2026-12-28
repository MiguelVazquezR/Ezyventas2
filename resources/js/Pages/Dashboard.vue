<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BannerOverlay from '@/Components/BannerOverlay.vue';
import WelcomeCelebration from '@/Components/Onboarding/WelcomeCelebration.vue';
import ProductTour from '@/Components/Onboarding/ProductTour.vue';
import { clearPosTourPending, markPosTourPending } from '@/Composables/posTour';
import { usePermissions } from '@/Composables';

import KpiOverview from '@/Pages/Dashboard/Partials/KpiOverview.vue';
import AskEzyBar from '@/Pages/Dashboard/Partials/AskEzyBar.vue';
import SubscriptionFeatures from '@/Pages/Dashboard/Partials/SubscriptionFeatures.vue';
import UpcomingActivityDialog from '@/Pages/Dashboard/Partials/UpcomingActivityDialog.vue';

const props = defineProps({
    stats: { type: Object, default: () => ({}) },
    overview: { type: Object, default: null },
    activeBanner: {
        type: Object,
        default: null,
    },
});

const page = usePage();
const { hasPermission } = usePermissions();

const userName = computed(() => page.props.auth.user.name);

const hasStatsToShow = computed(() => Object.keys(props.stats || {}).length > 0);

// --- Encabezado de turno: saludo por hora, sucursal activa y estado de caja ---
const branchName = computed(() => page.props.auth?.current_branch?.name ?? '');
const hasActiveSession = computed(() => Boolean(page.props.activeSession));

const greeting = computed(() => {
    const hour = new Date().getHours();

    if (hour < 12) return 'Buenos días';
    if (hour < 19) return 'Buenas tardes';

    return 'Buenas noches';
});

const todayLabel = computed(() => {
    const label = new Intl.DateTimeFormat('es-MX', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(new Date());

    return label.charAt(0).toUpperCase() + label.slice(1);
});

// --- Animated welcome (only once, right after the onboarding) ---
// The onboarding controller leaves this payload in the flash bag: the confetti
// plays and, once dismissed, the panel is simply revealed without a reload.
const celebration = page.props.flash?.welcome_celebration ?? null;
const showCelebration = ref(!!celebration);

// --- Guided tour: trial mode, the topbar and the way into the point of sale ---
// It runs once, right after the welcome animation, so a brand new account knows
// what the sample data is, how to leave the trial and where to start selling.
const tourVisible = ref(false);

const tourSteps = [
    {
        target: '[data-tour="demo-mode"]',
        icon: 'pi pi-shield',
        title: 'Estás en modo prueba',
        description: 'Tu cuenta viene con productos, clientes y ventas de ejemplo para que practiques sin riesgo. Todo lo que registres aquí es de prueba.',
    },
    {
        target: '[data-tour="demo-mode"]',
        icon: 'pi pi-power-off',
        title: 'Desactivar el modo prueba',
        description: 'Cuando estés listo para vender en serio, toca "Modo prueba" y confirma. Se eliminan los datos de ejemplo, se conserva lo que tú registraste y la acción no se puede revertir.',
    },
    {
        target: '[data-tour="topbar"]',
        icon: 'pi pi-desktop',
        title: 'La barra superior',
        description: 'Desde aquí abres el asistente de IA con Ctrl + K, revisas el modo prueba, ves tus notificaciones y administras tu sucursal y tu cuenta.',
        placement: 'bottom',
    },
    {
        target: '[data-tour="pos-menu"]',
        icon: 'pi pi-shop',
        title: 'Empieza a vender',
        description: 'Toca "Punto de venta" para abrir la caja: te espera un recorrido corto por el catálogo, el carrito y el cobro.',
        placement: 'right',
        // The merchant clicks the real menu entry: the POS picks the next tour up.
        interactive: true,
        onEnter: markPosTourPending,
    },
];

const onCelebrationClosed = () => {
    showCelebration.value = false;
    tourVisible.value = true;
};

const onTourSkipped = () => {
    // Without the tour there is no handoff: the POS must not start on its own.
    clearPosTourPending();
};

// --- Banner ---
const showBanner = ref(!!props.activeBanner);

const onBannerDismissed = () => {
    showBanner.value = false;
};

// --- Upcoming activity panel (layaways and deliveries) ---
const activityVisible = ref(false);
const activityType = ref('layaways');

const openActivity = (type) => {
    activityType.value = type;
    activityVisible.value = true;
};

// --- Cash register shortcut ---
// The pill in the header is the way into the point of sale: it opens the cash
// register when it is closed and resumes selling when it is already open.
const activeModules = computed(() => page.props.auth?.active_modules || []);
const canUsePos = computed(() => activeModules.value.includes('module_pos') && hasPermission('pos.access'));
</script>

<template>
    <AppLayout title="Inicio">
        <!-- Banner Overlay invasivo -->
        <BannerOverlay v-if="showBanner && activeBanner" :banner="activeBanner" @dismissed="onBannerDismissed" />

        <!-- Animación de bienvenida: confeti y agradecimiento al terminar el onboarding -->
        <WelcomeCelebration v-if="showCelebration && celebration" :user-name="celebration.user_name"
            :business-name="celebration.business_name" :message="celebration.message" @close="onCelebrationClosed" />

        <!-- Recorrido guiado: modo prueba, barra superior y entrada al punto de venta -->
        <ProductTour v-model:visible="tourVisible" :steps="tourSteps" @skip="onTourSkipped" />

        <header
            class="mx-auto mb-4 flex w-full max-w-7xl flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400">
                    {{ todayLabel }}
                </p>
                <h1 class="m-0 mt-1 text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                    {{ greeting }}, {{ userName }}
                </h1>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start">
                <div v-if="branchName"
                    class="flex items-center gap-2 rounded-full border border-gray-200 bg-white px-3 py-1.5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                    <i class="pi pi-building !text-xs text-gray-500" aria-hidden="true"></i>
                    <span class="text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                        {{ branchName }}
                    </span>
                </div>

                <component :is="canUsePos ? Link : 'div'" :href="canUsePos ? route('pos.index') : undefined"
                    class="group flex items-center gap-3 rounded-2xl border px-4 py-2 transition-all"
                    :class="[
                        hasActiveSession
                            ? 'border-accent-green/40 bg-accent-green-soft dark:bg-accent-green-soft'
                            : 'border-primary/40 bg-primarylight dark:border-accent-orange/40 dark:bg-accent-orange-soft',
                        canUsePos ? 'hover:shadow-sm' : '',
                    ]">
                    <span class="relative flex h-2.5 w-2.5 shrink-0">
                        <span class="absolute inline-flex h-full w-full rounded-full animate-ping"
                            :class="hasActiveSession ? 'bg-accent-green/60' : 'bg-primary/50'"></span>
                        <span class="relative inline-flex h-2.5 w-2.5 rounded-full"
                            :class="hasActiveSession ? 'bg-accent-green' : 'bg-primary'"></span>
                    </span>

                    <span class="flex flex-col leading-tight">
                        <span class="text-2xs font-bold uppercase tracking-widest"
                            :class="hasActiveSession ? 'text-accent-green-strong' : 'text-accent-orange-strong'">
                            {{ hasActiveSession ? 'Caja abierta' : 'Caja cerrada' }}
                        </span>
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">
                            {{ hasActiveSession ? 'Ir a registrar ventas' : 'Abrir caja y vender' }}
                        </span>
                    </span>

                    <i v-if="canUsePos"
                        class="pi pi-arrow-right !text-xs text-gray-600 transition-transform group-hover:translate-x-0.5 dark:text-gray-300"
                        aria-hidden="true"></i>
                </component>
            </div>
        </header>

        <AskEzyBar class="mx-auto mb-4 w-full max-w-7xl" />

        <div v-if="hasStatsToShow" class="mx-auto flex w-full max-w-7xl flex-col gap-5 pb-12">
            <KpiOverview :stats="stats" @select="openActivity" />

            <SubscriptionFeatures v-if="overview" :overview="overview" />
        </div>

        <div v-else
            class="mx-auto flex w-full max-w-3xl flex-col items-center rounded-3xl border border-gray-200 bg-white px-6 py-16 text-center dark:border-[#3a3a3a] dark:bg-[#232323]">
            <span
                class="flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-[#1a1a1a] dark:text-gray-400">
                <i class="pi pi-gauge !text-lg" aria-hidden="true"></i>
            </span>
            <h2 class="m-0 mt-4 text-xl font-semibold text-gray-900 dark:text-white">
                Bienvenido, {{ userName }}
            </h2>
            <p class="m-0 mt-2 max-w-md text-sm text-gray-500 dark:text-gray-400">
                Tu cuenta aún no tiene datos para mostrar. Registra tu primera venta o revisa los permisos de tu rol.
            </p>
        </div>

        <UpcomingActivityDialog v-model:visible="activityVisible" :type="activityType" />
    </AppLayout>
</template>

