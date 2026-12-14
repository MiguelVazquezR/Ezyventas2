<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

defineProps({
    sessions: { type: Array, default: () => [] },
});

const confirmingLogout = ref(false);

const form = useForm({
    password: '',
});

const dialogPt = {
    root: { class: '!rounded-3xl !border !border-gray-200 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323]' },
    header: { class: '!pb-0' },
    content: { class: '!pt-4' },
    footer: { class: '!pt-0' },
};

const confirmLogout = () => {
    confirmingLogout.value = true;
};

const logoutOtherBrowserSessions = () => {
    form.delete(route('other-browser-sessions.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingLogout.value = false;
    form.reset();
};
</script>

<template>
    <FormSectionCard title="Sesiones activas"
        description="Revisa dónde está abierta tu cuenta y cierra los dispositivos que ya no uses.">
        <ul v-if="sessions.length" class="flex flex-col">
            <li v-for="(session, index) in sessions" :key="index"
                class="flex items-start gap-3 py-3 first:pt-0 last:pb-0"
                :class="index > 0 ? 'border-t border-gray-200 dark:border-[#3a3a3a]' : ''">
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-[#1a1a1a] dark:text-gray-400">
                    <i :class="session.agent.is_desktop ? 'pi pi-desktop' : 'pi pi-mobile'" class="!text-sm"
                        aria-hidden="true"></i>
                </div>

                <div class="min-w-0 flex-1">
                    <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">
                        {{ session.agent.platform || 'Desconocido' }} · {{ session.agent.browser || 'Desconocido' }}
                    </p>
                    <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {{ session.ip_address }}
                        <template v-if="!session.is_current_device"> · Última actividad: {{ session.last_active }}</template>
                    </p>
                </div>

                <Tag v-if="session.is_current_device" value="Este dispositivo" severity="success"
                    class="shrink-0 !text-2xs" />
            </li>
        </ul>

        <p v-else
            class="m-0 rounded-2xl border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
            No hay otras sesiones abiertas.
        </p>

        <div class="mt-4 flex justify-end">
            <Button label="Cerrar otras sesiones" icon="pi pi-sign-out" severity="danger" outlined
                @click="confirmLogout" />
        </div>

        <Dialog v-model:visible="confirmingLogout" modal header="Cerrar las demás sesiones" :style="{ width: '28rem' }"
            :pt="dialogPt" @hide="closeModal">
            <div class="flex flex-col gap-4">
                <p class="m-0 text-sm text-gray-600 dark:text-gray-400">
                    Escribe tu contraseña para cerrar la sesión en los demás dispositivos. Este dispositivo seguirá
                    abierto.
                </p>

                <div class="flex flex-col gap-1.5">
                    <label for="confirm-sessions-password"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Contraseña *
                    </label>
                    <Password v-model="form.password" inputId="confirm-sessions-password" fluid toggleMask
                        :feedback="false" autocomplete="current-password" @keyup.enter="logoutOtherBrowserSessions" />
                    <Message v-if="form.errors.password" severity="error" variant="simple" size="small">
                        {{ form.errors.password }}
                    </Message>
                </div>
            </div>

            <template #footer>
                <Button label="Cancelar" text severity="secondary" @click="closeModal" />
                <Button label="Cerrar sesiones" icon="pi pi-sign-out" :loading="form.processing"
                    @click="logoutOtherBrowserSessions" />
            </template>
        </Dialog>
    </FormSectionCard>
</template>
