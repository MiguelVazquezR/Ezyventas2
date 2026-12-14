<script setup>
import { computed, nextTick, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

const props = defineProps({
    user: { type: Object, required: true },
});

const form = useForm({
    _method: 'PUT',
    name: props.user.name,
    email: props.user.email,
    photo: null,
});

const photoUpload = ref(null);
const photoPreview = ref(null);

// La vista previa manda mientras el archivo no viaje al servidor.
const photoUrl = computed(() => photoPreview.value ?? props.user.profile_photo_url);

const clearPhotoSelection = () => {
    form.photo = null;
    photoPreview.value = null;
    nextTick(() => photoUpload.value?.clear());
};

const onPhotoSelect = (event) => {
    const file = event.files?.[0];

    if (!file) {
        return;
    }

    form.photo = file;
    photoPreview.value = URL.createObjectURL(file);
    nextTick(() => photoUpload.value?.clear());
};

const updateProfileInformation = () => {
    form.post(route('user-profile-information.update'), {
        errorBag: 'updateProfileInformation',
        preserveScroll: true,
        onSuccess: () => clearPhotoSelection(),
    });
};

const deletePhoto = () => {
    router.delete(route('current-user-photo.destroy'), {
        preserveScroll: true,
        onSuccess: () => clearPhotoSelection(),
    });
};
</script>

<template>
    <FormSectionCard title="Información personal" description="Con tu nombre y correo ya puedes usar tu cuenta.">
        <form class="flex flex-col" @submit.prevent="updateProfileInformation">
            <div class="flex flex-col gap-5 sm:flex-row">
                <div class="shrink-0">
                    <div
                        class="flex h-28 w-28 items-center justify-center overflow-hidden rounded-2xl border border-gray-200 bg-gray-100 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <img v-if="photoUrl" :src="photoUrl" :alt="user.name" class="h-full w-full object-cover" />

                        <div v-else class="flex flex-col items-center gap-1 text-gray-400">
                            <i class="pi pi-user !text-2xl" aria-hidden="true"></i>
                            <span class="text-3xs uppercase tracking-widest font-bold">Sin foto</span>
                        </div>
                    </div>
                </div>

                <div class="flex min-w-0 flex-1 flex-col gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="profile-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Nombre *
                        </label>
                        <InputText id="profile-name" v-model="form.name" fluid autofocus autocomplete="name"
                            placeholder="Ej: María López" />
                        <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                            {{ form.errors.name }}
                        </Message>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="profile-email" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Correo electrónico *
                        </label>
                        <InputText id="profile-email" v-model="form.email" type="email" fluid autocomplete="username"
                            placeholder="usuario@correo.com" />
                        <Message v-if="form.errors.email" severity="error" variant="simple" size="small">
                            {{ form.errors.email }}
                        </Message>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <FileUpload ref="photoUpload" mode="basic" :fileLimit="1" accept="image/*" :auto="false"
                            :invalidFileLimitMessage="'Solo puedes subir una foto.'" chooseLabel="Cambiar foto"
                            @select="onPhotoSelect" />

                        <Button v-if="user.profile_photo_path" type="button" label="Quitar foto" icon="pi pi-trash"
                            text size="small" severity="danger" @click="deletePhoto" />

                        <span class="text-xs text-gray-500 dark:text-gray-400">JPG o PNG, máximo 1 MB.</span>
                    </div>

                    <Message v-if="form.errors.photo" severity="error" variant="simple" size="small">
                        {{ form.errors.photo }}
                    </Message>
                </div>
            </div>

            <div
                class="mt-5 flex flex-col-reverse items-stretch justify-end gap-2 border-t border-gray-200 pt-4 sm:flex-row sm:items-center dark:border-[#3a3a3a]">
                <span v-if="form.recentlySuccessful" class="text-sm text-gray-500 sm:mr-auto dark:text-gray-400">
                    Cambios guardados.
                </span>
                <Button type="submit" label="Guardar cambios" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </FormSectionCard>
</template>
