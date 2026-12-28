<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';

const props = defineProps({
    logoUrl: { type: String, default: null },
    size: { type: String, default: 'md' },
});

const confirm = useConfirm();
const fileInput = ref(null);
const dialogVisible = ref(false);
const previewUrl = ref(props.logoUrl);

const form = useForm({
    logo: null,
});

const hasStoredLogo = computed(() => Boolean(props.logoUrl));
const hasSelectedFile = computed(() => Boolean(form.logo));

const avatarSizeClass = computed(() => (props.size === 'sm' ? '!h-10 !w-10' : '!h-14 !w-14'));
const avatarPrimeSize = computed(() => (props.size === 'sm' ? 'large' : 'xlarge'));

// The logo keeps its aspect ratio: it fills the avatar and is center-cropped.
const avatarImagePt = { image: { class: '!h-full !w-full !object-cover !object-center' } };

watch(() => props.logoUrl, (url) => {
    previewUrl.value = url || null;
});

/**
 * Open the native file picker.
 */
function pickFile() {
    fileInput.value?.click();
}

/**
 * Clicking the avatar opens the dialog when a logo exists,
 * otherwise it jumps straight to the file picker.
 */
function handleAvatarClick() {
    if (hasStoredLogo.value) {
        previewUrl.value = props.logoUrl || null;
        dialogVisible.value = true;
        return;
    }

    pickFile();
}

function onFileSelect(event) {
    const file = event.target.files?.[0];
    if (!file) return;

    form.logo = file;
    form.clearErrors();
    dialogVisible.value = true;

    const reader = new FileReader();
    reader.onload = (e) => { previewUrl.value = e.target.result; };
    reader.readAsDataURL(file);
}

function resetSelection() {
    form.reset();
    form.clearErrors();
    previewUrl.value = props.logoUrl || null;

    if (fileInput.value) fileInput.value.value = '';
}

function closeDialog() {
    dialogVisible.value = false;
    resetSelection();
}

function saveLogo() {
    form.post(route('subscription.logo.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            dialogVisible.value = false;
            resetSelection();
        },
    });
}

function removeLogo() {
    confirm.require({
        header: 'Eliminar logotipo',
        message: '¿Eliminar el logotipo actual? Podrás subir uno nuevo cuando quieras.',
        icon: 'pi pi-exclamation-triangle',
        rejectLabel: 'Cancelar',
        acceptLabel: 'Eliminar',
        rejectClass: 'p-button-secondary p-button-text',
        acceptClass: 'p-button-danger',
        accept: () => {
            router.delete(route('subscription.logo.destroy'), {
                preserveScroll: true,
                onSuccess: () => {
                    dialogVisible.value = false;
                    resetSelection();
                },
            });
        },
    });
}

const dialogPt = {
    root: { class: '!overflow-hidden !rounded-3xl' },
    header: { class: '!px-6 !py-5' },
    content: { class: '!px-6 !pb-2 !pt-0' },
    footer: { class: '!px-6 !pb-6 !pt-0' },
    closeButton: { class: '!h-8 !w-8 !transition-colors' },
    closeButtonIcon: { class: '!text-sm' },
};
</script>

<template>
    <div>
        <!-- Stored logo -->
        <Avatar
            v-if="hasStoredLogo"
            :image="logoUrl"
            :size="avatarPrimeSize"
            :pt="avatarImagePt"
            shape="circle"
            role="button"
            tabindex="0"
            aria-label="Cambiar logotipo del negocio"
            v-tooltip.bottom="'Cambiar logotipo'"
            :class="[avatarSizeClass, 'shrink-0 cursor-pointer !border !border-gray-200 !bg-gray-50 transition-opacity hover:!opacity-80 dark:!border-[#3a3a3a] dark:!bg-[#1a1a1a]']"
            @click="handleAvatarClick"
            @keydown.enter.prevent="handleAvatarClick"
            @keydown.space.prevent="handleAvatarClick"
        />

        <!-- Empty state: dashed border with camera icon -->
        <Avatar
            v-else
            icon="pi pi-camera"
            :size="avatarPrimeSize"
            shape="circle"
            role="button"
            tabindex="0"
            aria-label="Agregar logotipo del negocio"
            v-tooltip.bottom="'Agregar logotipo'"
            :class="[avatarSizeClass, 'shrink-0 cursor-pointer !border-2 !border-dashed !border-gray-300 !bg-gray-50 !text-gray-400 transition-colors hover:!border-accent-orange-strong hover:!text-accent-orange-strong dark:!border-[#3a3a3a] dark:!bg-[#1a1a1a]']"
            @click="handleAvatarClick"
            @keydown.enter.prevent="handleAvatarClick"
            @keydown.space.prevent="handleAvatarClick"
        />

        <input
            ref="fileInput"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            class="hidden"
            @change="onFileSelect"
        />

        <Dialog
            :visible="dialogVisible"
            modal
            :draggable="false"
            :pt="dialogPt"
            class="mx-4 w-full max-w-md"
            @update:visible="closeDialog"
        >
            <template #header>
                <div class="flex min-w-0 items-center gap-3">
                    <Avatar
                        icon="pi pi-image"
                        class="!h-10 !w-10 shrink-0 !rounded-2xl !bg-accent-orange-soft !text-accent-orange-strong"
                    />
                    <div class="min-w-0">
                        <h2 class="m-0 text-lg font-light tracking-tight text-gray-900 dark:text-white">
                            Logotipo del negocio
                        </h2>
                        <p class="m-0 mt-0.5 text-2xs font-bold uppercase tracking-widest text-gray-500">
                            Identifica tu suscripción
                        </p>
                    </div>
                </div>
            </template>

            <div class="flex flex-col items-center gap-4">
                <div
                    class="flex h-40 w-40 items-center justify-center overflow-hidden rounded-3xl border border-gray-200 bg-gray-50 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]"
                >
                    <img
                        v-if="previewUrl"
                        :src="previewUrl"
                        alt="Vista previa del logotipo"
                        class="h-full w-full object-cover object-center"
                    />
                    <i v-else class="pi pi-camera !text-3xl text-gray-400" aria-hidden="true"></i>
                </div>

                <p class="m-0 text-center text-sm text-gray-600 dark:text-gray-400">
                    Formatos JPG, PNG o WebP. Tamaño máximo 2 MB.
                </p>

                <Message
                    v-if="form.errors.logo"
                    severity="error"
                    variant="simple"
                    size="small"
                >
                    {{ form.errors.logo }}
                </Message>
            </div>

            <template #footer>
                <div
                    class="flex w-full flex-wrap items-center justify-between gap-2 border-t border-gray-200 pt-4 dark:border-[#3a3a3a]"
                >
                    <Button
                        v-if="hasStoredLogo && !hasSelectedFile"
                        label="Eliminar logotipo"
                        icon="pi pi-trash"
                        severity="danger"
                        text
                        size="small"
                        class="!rounded-full"
                        :disabled="form.processing"
                        @click="removeLogo"
                    />
                    <span v-else></span>

                    <div class="flex items-center gap-2">
                        <Button
                            label="Cancelar"
                            text
                            class="!rounded-full"
                            :disabled="form.processing"
                            @click="closeDialog"
                        />

                        <Button
                            v-if="hasStoredLogo && !hasSelectedFile"
                            label="Cambiar imagen"
                            icon="pi pi-upload"
                            outlined
                            class="!rounded-full"
                            @click="pickFile"
                        />

                        <Button
                            v-else
                            label="Guardar logotipo"
                            icon="pi pi-check"
                            class="!rounded-full"
                            :loading="form.processing"
                            :disabled="!hasSelectedFile"
                            @click="saveLogo"
                        />
                    </div>
                </div>
            </template>
        </Dialog>
    </div>
</template>

