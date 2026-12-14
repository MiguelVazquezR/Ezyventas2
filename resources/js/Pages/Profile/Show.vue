<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import LogoutOtherBrowserSessionsForm from '@/Pages/Profile/Partials/LogoutOtherBrowserSessionsForm.vue';
import UpdatePasswordForm from '@/Pages/Profile/Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from '@/Pages/Profile/Partials/UpdateProfileInformationForm.vue';

defineProps({
    sessions: { type: Array, default: () => [] },
});
</script>

<template>
    <Head title="Mi perfil" />

    <AppLayout>
        <header class="mx-auto mb-4 max-w-3xl">
            <h1 class="m-0 text-xl font-semibold text-gray-900 dark:text-white">Mi perfil</h1>
            <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                Administra tus datos personales y la seguridad de tu cuenta.
            </p>
        </header>

        <div class="mx-auto flex max-w-3xl flex-col gap-4 pb-12">
            <UpdateProfileInformationForm v-if="$page.props.jetstream.canUpdateProfileInformation"
                :user="$page.props.auth.user" />

            <UpdatePasswordForm v-if="$page.props.jetstream.canUpdatePassword" />

            <LogoutOtherBrowserSessionsForm :sessions="sessions" />
        </div>
    </AppLayout>
</template>
