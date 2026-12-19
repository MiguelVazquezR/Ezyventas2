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
import QuickActionsRow from '@/Pages/Dashboard/Partials/QuickActionsRow.vue';
import WeeklySalesCard from '@/Pages/Dashboard/Partials/WeeklySalesCard.vue';
import WorkspacePulse from '@/Pages/Dashboard/Partials/WorkspacePulse.vue';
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

// --- Section visibility ---
// Each block is hidden when its payload is missing (role without the module),
// and the rows drop to a single column when only one side is visible.
const showSalesTrend = computed(() => Boolean(props.stats.weekly_sales_trend) && hasPermission('dashboard.see_sales'));

// The KPI detail cards that used to live here now belong to the reports, so the
// header offers a direct way into them.
const canSeeFinancialReports = computed(() => hasPermission('financial_reports.access'));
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

                <div class="flex items-center gap-2 rounded-full border border-gray-200 bg-white px-3 py-1.5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                    <span class="h-1.5 w-1.5 rounded-full"
                        :class="hasActiveSession ? 'bg-accent-green animate-pulse' : 'bg-gray-400'"></span>
                    <span class="text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                        {{ hasActiveSession ? 'Caja abierta' : 'Caja cerrada' }}
                    </span>
                </div>

                <Link v-if="canSeeFinancialReports" :href="route('financial-control.index')"
                    class="inline-flex items-center gap-2 rounded-full border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 transition-colors hover:border-gray-300 dark:border-[#3a3a3a] dark:bg-[#232323] dark:text-gray-300 dark:hover:border-gray-600">
                    <i class="pi pi-chart-line !text-xs text-accent-orange" aria-hidden="true"></i>
                    Reportes financieros
                </Link>

                <Link v-if="canSeeFinancialReports" :href="route('financial-control.inventory')"
                    class="inline-flex items-center gap-2 rounded-full border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 transition-colors hover:border-gray-300 dark:border-[#3a3a3a] dark:bg-[#232323] dark:text-gray-300 dark:hover:border-gray-600">
                    <i class="pi pi-box !text-xs text-accent-orange" aria-hidden="true"></i>
                    Reportes de inventario
                </Link>
            </div>
        </header>

        <AskEzyBar class="mx-auto mb-4 w-full max-w-7xl" />

        <div v-if="hasStatsToShow" class="mx-auto flex w-full max-w-7xl flex-col gap-5 pb-12">
            <KpiOverview :stats="stats" @select="openActivity" />

            <QuickActionsRow />

            <div v-if="showSalesTrend || overview" class="grid gap-4" :class="overview ? 'lg:grid-cols-3' : ''">
                <WeeklySalesCard v-if="showSalesTrend" :trend="stats.weekly_sales_trend"
                    :class="overview ? 'lg:col-span-2' : ''" />

                <WorkspacePulse v-if="overview" :overview="overview" :stats="stats" />
            </div>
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

