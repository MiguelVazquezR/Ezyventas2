<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

/**
 * Alta de un rol de la sucursal. El nombre se valida contra los roles de la
 * misma sucursal en RolePermissionController::store.
 */
const props = defineProps({
    visible: { type: Boolean, default: false },
});

const emit = defineEmits(['update:visible']);

const form = useForm({ name: '' });

const close = () => emit('update:visible', false);

// Cada apertura arranca limpia: el diálogo se reutiliza para varios roles.
watch(() => props.visible, (visible) => {
    if (visible) {
        form.reset();
        form.clearErrors();
    }
});

const submit = () => {
    form.post(route('roles.store'), {
        preserveScroll: true,
        onSuccess: () => close(),
    });
};

const dialogPt = {
    root: { class: 'w-full max-w-md mx-4 overflow-hidden !rounded-3xl' },
    header: { class: 'px-5 pt-5 pb-0' },
    content: { class: 'px-5 pb-5 pt-4' },
    closeButton: { class: 'w-8 h-8 flex items-center justify-center transition-colors' },
    closeButtonIcon: { class: '!text-sm' },
};
</script>

<template>
    <Dialog :visible="visible" modal :pt="dialogPt" @update:visible="emit('update:visible', $event)">
        <template #header>
            <div class="flex items-center gap-3">
                <div
                    class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 bg-accent-blue-soft text-accent-blue-strong">
                    <i class="pi pi-id-card !text-base" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold tracking-tight text-gray-900 dark:text-white m-0">Nuevo rol</h2>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-0.5">
                        Perfil de acceso
                    </p>
                </div>
            </div>
        </template>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <div class="flex flex-col gap-1.5">
                <label for="role-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre del rol *
                </label>
                <InputText id="role-name" v-model="form.name" fluid autofocus placeholder="Ej: Gerente de sucursal" />
                <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                    {{ form.errors.name }}
                </Message>
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Después de crearlo podrás asignarle permisos en esta misma pantalla.
                </p>
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-gray-200 dark:border-[#3a3a3a]">
                <Button type="button" label="Cancelar" severity="secondary" text @click="close" />
                <Button type="submit" label="Crear rol" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </Dialog>
</template>
