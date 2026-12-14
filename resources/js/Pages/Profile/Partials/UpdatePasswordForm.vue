<script setup>
import { useForm } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('user-password.update'), {
        errorBag: 'updatePassword',
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
            }

            if (form.errors.current_password) {
                form.reset('current_password');
            }
        },
    });
};
</script>

<template>
    <FormSectionCard title="Contraseña" description="Usa una contraseña larga y difícil de adivinar.">
        <form class="flex flex-col gap-4" @submit.prevent="updatePassword">
            <div class="flex flex-col gap-1.5">
                <label for="profile-current-password"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Contraseña actual *
                </label>
                <Password v-model="form.current_password" inputId="profile-current-password" fluid toggleMask
                    :feedback="false" autocomplete="current-password" />
                <Message v-if="form.errors.current_password" severity="error" variant="simple" size="small">
                    {{ form.errors.current_password }}
                </Message>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="profile-new-password"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Nueva contraseña *
                    </label>
                    <Password v-model="form.password" inputId="profile-new-password" fluid toggleMask :feedback="false"
                        autocomplete="new-password" />
                    <Message v-if="form.errors.password" severity="error" variant="simple" size="small">
                        {{ form.errors.password }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="profile-password-confirmation"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Confirmar contraseña *
                    </label>
                    <Password v-model="form.password_confirmation" inputId="profile-password-confirmation" fluid
                        toggleMask :feedback="false" autocomplete="new-password" />
                    <Message v-if="form.errors.password_confirmation" severity="error" variant="simple" size="small">
                        {{ form.errors.password_confirmation }}
                    </Message>
                </div>
            </div>

            <div
                class="mt-1 flex flex-col-reverse items-stretch justify-end gap-2 border-t border-gray-200 pt-4 sm:flex-row sm:items-center dark:border-[#3a3a3a]">
                <span v-if="form.recentlySuccessful" class="text-sm text-gray-500 sm:mr-auto dark:text-gray-400">
                    Contraseña actualizada.
                </span>
                <Button type="submit" label="Actualizar contraseña" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </FormSectionCard>
</template>
