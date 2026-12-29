<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import { useConfirm } from 'primevue/useconfirm';

/**
 * Gallery of the "Imagen del negocio" block: the logo registered in the
 * subscription, the images the merchant uploaded and the upload button.
 *
 * The logo is managed on `/subscription`, so it cannot be removed from here;
 * the gallery is shared by every template of the subscription, so removing an
 * image warns first.
 */
const props = defineProps({
    /** Logo of the subscription and images uploaded to the gallery. */
    media: { type: Array, default: () => [] },
    /** Address of the image selected in the block. */
    modelValue: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'uploaded', 'deleted']);

const toast = useToast();
const confirm = useConfirm();

/** Logo registered in the subscription. */
const businessLogo = computed(() => props.media.find((image) => image.is_business_logo) ?? null);

/** Images uploaded by the merchant; the logo of the subscription is not one. */
const gallery = computed(() => props.media.filter((image) => !image.is_business_logo));

const isUploading = ref(false);

/** Image of the gallery being deleted, so only its own button spins. */
const deletingId = ref(null);

const select = (url) => emit('update:modelValue', url);

const uploadImage = async (event) => {
    const file = event?.files?.[0];

    if (!file) {
        return;
    }

    isUploading.value = true;

    const payload = new FormData();
    payload.append('image', file);

    try {
        const { data: uploaded } = await axios.post(route('print-templates.media.store'), payload);

        emit('update:modelValue', uploaded.url);
        emit('uploaded', uploaded);
        toast.add({
            severity: 'success',
            summary: 'Imagen lista',
            detail: 'Ya está seleccionada en la plantilla.',
            life: 2500,
        });
    } catch {
        toast.add({
            severity: 'error',
            summary: 'No se pudo subir',
            detail: 'Revisa que la imagen pese menos de 2 MB.',
            life: 4000,
        });
    } finally {
        isUploading.value = false;
    }
};

/**
 * Removes an image from the gallery of the subscription. The blocks using it
 * are left empty, so the document warns instead of printing a broken logo.
 */
const removeImage = async (image) => {
    deletingId.value = image.id;

    try {
        await axios.delete(route('print-templates.media.destroy', image.id));

        if (props.modelValue === image.url) {
            emit('update:modelValue', '');
        }

        emit('deleted', image);
        toast.add({
            severity: 'success',
            summary: 'Imagen eliminada',
            detail: 'Ya no está en tu galería.',
            life: 2500,
        });
    } catch {
        toast.add({
            severity: 'error',
            summary: 'No se pudo eliminar',
            detail: 'La imagen sigue en tu galería. Intenta de nuevo.',
            life: 4000,
        });
    } finally {
        deletingId.value = null;
    }
};

/**
 * Asks before removing an image: the gallery is shared by every template of the
 * business, so a logo in use elsewhere would disappear too.
 */
const deleteImage = (image) => {
    confirm.require({
        header: 'Eliminar imagen',
        message: `¿Quitar "${image.name}" de la galería? Las plantillas que la usan se quedan sin logo.`,
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => removeImage(image),
    });
};
</script>

<template>
    <div class="flex flex-col gap-3">
        <!-- Logo registered in the subscription -->
        <button v-if="businessLogo" type="button"
            class="flex w-full items-center gap-3 rounded-2xl border-2 bg-gray-50 p-2 text-left transition-colors dark:bg-[#1a1a1a]"
            :class="modelValue === businessLogo.url
                ? 'border-accent-orange'
                : 'border-gray-200 hover:border-gray-300 dark:border-[#3a3a3a]'"
            @click="select(businessLogo.url)">
            <img :src="businessLogo.url" :alt="businessLogo.name"
                class="h-12 w-12 shrink-0 rounded-xl bg-white object-contain" />
            <span class="flex min-w-0 flex-col">
                <span class="text-sm font-medium text-gray-900 dark:text-white">Logo del negocio</span>
                <span class="text-xs text-gray-500 dark:text-gray-400">El que registraste en tu suscripción</span>
            </span>
            <i v-if="modelValue === businessLogo.url"
                class="pi pi-check-circle ml-auto !text-lg text-accent-orange" aria-hidden="true"></i>
        </button>

        <!-- Images uploaded by the merchant -->
        <div v-if="gallery.length" class="grid grid-cols-4 gap-3">
            <div v-for="image in gallery" :key="image.id" class="relative">
                <button type="button"
                    class="block w-full overflow-hidden rounded-xl border-2 bg-white transition-colors"
                    :class="modelValue === image.url
                        ? 'border-accent-orange'
                        : 'border-transparent hover:border-gray-300'"
                    @click="select(image.url)">
                    <img :src="image.url" :alt="image.name" class="h-12 w-full object-contain" />
                </button>
                <Button type="button" icon="pi pi-trash" rounded severity="danger" size="small"
                    class="!absolute -right-2 -top-2 !h-6 !w-6 !p-0" aria-label="Eliminar imagen"
                    v-tooltip.top="'Eliminar imagen'" :loading="deletingId === image.id"
                    @click.stop="deleteImage(image)" />
            </div>
        </div>

        <p v-if="!gallery.length" class="m-0 text-xs text-gray-500 dark:text-gray-400">
            Todavía no has subido imágenes a tu galería.
        </p>

        <div class="flex flex-wrap items-center gap-2">
            <FileUpload mode="basic" accept="image/*" :auto="true" custom-upload choose-label="Subir imagen"
                :disabled="isUploading" @uploader="uploadImage" />
            <span v-if="isUploading" class="flex items-center gap-1.5 text-xs text-gray-500">
                <i class="pi pi-spin pi-spinner !text-xs" aria-hidden="true"></i> Subiendo…
            </span>
        </div>

        <p v-if="gallery.length" class="m-0 text-xs text-gray-500 dark:text-gray-400">
            La papelera quita la imagen de tu galería para todas las plantillas.
        </p>
    </div>
</template>
