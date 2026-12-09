<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

/**
 * Alta y edición de un permiso del sistema. Solo el super admin abre este
 * diálogo; el guard `web` lo agrega PermissionController.
 */
const props = defineProps({
    visible: { type: Boolean, default: false },
    permission: { type: Object, default: null },
});

const emit = defineEmits(['update:visible']);

const isEdit = computed(() => Boolean(props.permission));

const form = useForm({ name: '', description: '', module: '' });

const close = () => emit('update:visible', false);

// El diálogo sirve para crear y editar: al abrirse se hidrata con el permiso.
watch(() => props.visible, (visible) => {
    if (!visible) {
        return;
    }

    form.clearErrors();
    form.name = props.permission?.name ?? '';
    form.description = props.permission?.description ?? '';
    form.module = props.permission?.module ?? '';
    form.defaults({ name: form.name, description: form.description, module: form.module });
});

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => close(),
    };

    if (isEdit.value) {
        form.put(route('permissions.update', props.permission.id), options);
    } else {
        form.post(route('permissions.store'), options);
    }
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
                    class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 bg-accent-purple-soft text-accent-purple-strong">
                    <i class="pi pi-shield !text-base" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold tracking-tight text-gray-900 dark:text-white m-0">
                        {{ isEdit ? 'Editar permiso' : 'Nuevo permiso' }}
                    </h2>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-0.5">
                        Catálogo del sistema
                    </p>
                </div>
            </div>
        </template>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <div class="flex flex-col gap-1.5">
                <label for="permission-module" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Módulo *
                </label>
                <InputText id="permission-module" v-model="form.module" fluid placeholder="Ej: Productos" />
                <Message v-if="form.errors.module" severity="error" variant="simple" size="small">
                    {{ form.errors.module }}
                </Message>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="permission-description"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Descripción *
                </label>
                <InputText id="permission-description" v-model="form.description" fluid
                    placeholder="Ej: Crear nuevos productos" />
                <Message v-if="form.errors.description" severity="error" variant="simple" size="small">
                    {{ form.errors.description }}
                </Message>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="permission-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre clave *
                </label>
                <InputText id="permission-name" v-model="form.name" fluid placeholder="Ej: products.create"
                    class="font-mono" />
                <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                    {{ form.errors.name }}
                </Message>
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Es el identificador que se evalúa en el código. No lo cambies si ya está en uso.
                </p>
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-gray-200 dark:border-[#3a3a3a]">
                <Button type="button" label="Cancelar" severity="secondary" text @click="close" />
                <Button type="submit" :label="isEdit ? 'Guardar cambios' : 'Crear permiso'" icon="pi pi-check"
                    :loading="form.processing" />
            </div>
        </form>
    </Dialog>
</template>
