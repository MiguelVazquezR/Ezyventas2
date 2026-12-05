<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppMenu from './AppMenu.vue';
import TopbarReleaseNotes from './Partials/Topbar/TopbarReleaseNotes.vue';
import TopbarReferrals from './Partials/Topbar/TopbarReferrals.vue';
import FeedbackDialog from './Partials/Sidebar/FeedbackDialog.vue';

// The brand mark lives here now: the topbar keeps only the urgent actions.
const feedbackDialogVisible = ref(false);
const isOwner = computed(() => usePage().props.auth.is_subscription_owner);
</script>

<template>
    <div class="layout-sidebar bg-black flex flex-col">
        <!-- Brand mark: the visual anchor of the lateral menu -->
        <div class="shrink-0 flex items-center justify-center px-2 pb-3 mb-2 border-b border-white/10">
            <Link :href="route('dashboard')" class="inline-flex items-center" aria-label="Ir al inicio">
                <img src="/images/white_logo.png" alt="Ezyventas" class="h-11 w-auto">
            </Link>
        </div>

        <!-- Navigation with its own scroll so the footer stays visible -->
        <div class="flex-1 min-h-0 overflow-y-auto custom-scrollbar">
            <app-menu></app-menu>
        </div>

        <!-- Fixed footer: referrals, release notes and suggestions -->
        <div class="sidebar-footer shrink-0 pt-2 mt-2 border-t border-white/10 flex flex-col gap-1">
            <TopbarReferrals v-if="isOwner" variant="sidebar" />
            <TopbarReleaseNotes variant="sidebar" />

            <button type="button"
                class="w-full flex items-center gap-3 px-3 py-2.5 rounded-2xl text-gray-300 hover:text-white hover:bg-white/10 transition-colors text-left"
                @click="feedbackDialogVisible = true">
                <i class="pi pi-lightbulb !text-base"></i>
                <span class="flex-1 min-w-0 text-sm font-medium truncate">Sugerencias y reportes</span>
            </button>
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

