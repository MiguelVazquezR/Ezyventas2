<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import { useLayout } from '@/Layouts/composables/layout';
import AppMenu from './AppMenu.vue';
import TopbarReleaseNotes from './Partials/Topbar/TopbarReleaseNotes.vue';
import TopbarReferrals from './Partials/Topbar/TopbarReferrals.vue';
import FeedbackDialog from './Partials/Sidebar/FeedbackDialog.vue';

// The brand mark lives here now: the topbar keeps only the urgent actions.
const feedbackDialogVisible = ref(false);
const isOwner = computed(() => usePage().props.auth.is_subscription_owner);

const confirm = useConfirm();
const { isDarkTheme, toggleDarkMode } = useLayout();

// An icon-only row is easy to hit by accident mid shift, so the shell asks.
const requestLogout = () => {
    confirm.require({
        message: '¿Cerrar la sesión en este dispositivo?',
        header: 'Cerrar sesión',
        icon: 'pi pi-sign-out',
        rejectLabel: 'Cancelar',
        acceptLabel: 'Cerrar sesión',
        accept: () => router.post(route('logout')),
    });
};

// Shared look for the round shortcuts so the footer reads as one row.
const utilityButtonClass =
    'flex items-center justify-center w-9 h-9 rounded-full border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] text-gray-600 dark:text-gray-400 hover:bg-white hover:text-gray-900 dark:hover:bg-[#232323] dark:hover:text-white transition-colors';
</script>

<template>
    <div class="layout-sidebar bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] flex flex-col">
        <!-- Brand mark + the app download shortcut, always within reach -->
        <div class="shrink-0 flex items-center justify-between gap-2 px-2 pb-3 mb-1 border-b border-gray-100 dark:border-[#3a3a3a]">
            <Link :href="route('dashboard')" class="inline-flex items-center" aria-label="Ir al inicio">
                <img src="/images/black_logo.png" alt="Ezyventas" class="h-8 w-auto dark:hidden">
                <img src="/images/white_logo.png" alt="Ezyventas" class="hidden h-8 w-auto dark:block">
            </Link>

            <Link :href="route('app.download')"
                class="shrink-0 inline-flex items-center gap-1.5 h-8 pl-2.5 pr-3 rounded-full bg-accent-orange-soft text-accent-orange-strong hover:bg-accent-orange hover:text-white transition-colors text-2xs font-bold">
                <i class="pi pi-download !text-2xs"></i>
                <span class="whitespace-nowrap">Descargar app</span>
            </Link>
        </div>

        <!-- Navigation with its own scroll so the footer stays visible -->
        <div class="flex-1 min-h-0 overflow-y-auto custom-scrollbar py-1">
            <app-menu></app-menu>
        </div>

        <!-- Utility area: account rows on top, icon shortcuts at the bottom -->
        <div class="sidebar-footer shrink-0 mt-1 pt-2 border-t border-gray-100 dark:border-[#3a3a3a]">
            <span class="block px-2.5 pb-1 text-2xs uppercase tracking-widest font-bold text-gray-500">Cuenta y ayuda</span>

            <div class="flex flex-col gap-0.5">
                <TopbarReferrals v-if="isOwner" variant="sidebar" />
                <TopbarReleaseNotes variant="sidebar" />
            </div>

            <div class="mt-2 flex items-center justify-between gap-1.5">
                <button type="button" :class="utilityButtonClass" v-tooltip.top="'Sugerencias y reportes'"
                    aria-label="Sugerencias y reportes" @click="feedbackDialogVisible = true">
                    <i class="pi pi-lightbulb !text-sm"></i>
                </button>

                <button type="button" :class="utilityButtonClass" v-tooltip.top="isDarkTheme ? 'Tema claro' : 'Tema oscuro'"
                    :aria-label="isDarkTheme ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro'" @click="toggleDarkMode">
                    <i :class="isDarkTheme ? 'pi pi-sun' : 'pi pi-moon'" class="!text-sm"></i>
                </button>

                <button type="button" :class="[utilityButtonClass, 'hover:!text-red-500']" v-tooltip.top="'Cerrar sesión'"
                    aria-label="Cerrar sesión" @click="requestLogout">
                    <i class="pi pi-sign-out !text-sm"></i>
                </button>
            </div>
        </div>
    </div>

    <FeedbackDialog v-model:visible="feedbackDialogVisible" />
</template>

<style lang="scss" scoped>
/* Keeps the last rows of the drawer clear of the fixed bottom bar (iOS notch included). */
.sidebar-footer {
    padding-bottom: calc(0.5rem + env(safe-area-inset-bottom));
}
</style>

