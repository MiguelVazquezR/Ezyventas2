<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import FormNavigationSidebar from '@/Components/FormNavigationSidebar.vue';
import { useScrollspy } from '@/Composables/useScrollspy';
import MainInformation from './Partials/Form/MainInformation.vue';
import OrderItems from './Partials/Form/OrderItems.vue';
import AdditionalDetails from './Partials/Form/AdditionalDetails.vue';

const props = defineProps({
    serviceOrder: Object,
    customFieldDefinitions: Array,
    customers: Array,
    products: Array,
    services: Array,
});

const orderLabel = computed(() => props.serviceOrder.folio || props.serviceOrder.id);

const form = useForm({
    _method: 'PUT',
    customer_id: props.serviceOrder.customer_id,
    customer_name: props.serviceOrder.customer_name,
    customer_phone: props.serviceOrder.customer_phone,
    customer_email: props.serviceOrder.customer_email,
    create_customer: false,
    // Blank shows the "$0.00" placeholder; an empty value counts as zero.
    credit_limit: null,
    item_description: props.serviceOrder.item_description,
    reported_problems: props.serviceOrder.reported_problems,
    promised_at: props.serviceOrder.promised_at ? new Date(props.serviceOrder.promised_at) : null,
    items: props.serviceOrder.items || [],
    subtotal: props.serviceOrder.subtotal,
    discount_type: props.serviceOrder.discount_type || 'fixed',
    discount_value: props.serviceOrder.discount_value || 0,
    discount_amount: props.serviceOrder.discount_amount || 0,
    final_total: props.serviceOrder.final_total,
    custom_fields: props.serviceOrder.custom_fields || {},
    initial_evidence_images: [],
    deleted_media_ids: [],
    assign_technician: Boolean(props.serviceOrder.technician_name),
    technician_name: props.serviceOrder.technician_name,
    technician_commission_type: props.serviceOrder.technician_commission_type || 'percentage',
    technician_commission_value: props.serviceOrder.technician_commission_value,
});

const formSections = [
    { id: 'general', label: 'Cliente y equipo' },
    { id: 'items', label: 'Refacciones y mano de obra' },
    { id: 'additional', label: 'Técnico y detalles' },
    { id: 'evidence', label: 'Evidencia inicial' },
];

const { activeSection, scrollTo } = useScrollspy(formSections.map(section => section.id));

const existingMedia = ref(
    (props.serviceOrder.media || []).filter(media => media.collection_name === 'initial-service-order-evidence')
);

const removeExistingImage = (mediaId) => {
    form.deleted_media_ids.push(mediaId);
    existingMedia.value = existingMedia.value.filter(media => media.id !== mediaId);
};

const onSelectImages = (event) => { form.initial_evidence_images = event.files; };

const onRemoveImage = (event) => {
    form.initial_evidence_images = form.initial_evidence_images
        .filter(image => image.objectURL !== event.file.objectURL);
};

const submit = () => form.post(route('service-orders.update', props.serviceOrder.id));

const cancel = () => router.visit(route('service-orders.index'));
</script>
<template>
    <Head :title="`Editar orden de servicio #${orderLabel}`" />

    <AppLayout>
        <FormActionBar :title="`Editar orden de servicio #${orderLabel}`" :dirty="form.isDirty"
            :processing="form.processing" submit-label="Guardar cambios" submit-label-compact="Guardar"
            @submit="submit" @cancel="cancel" />

        <div class="mx-auto flex w-full max-w-5xl flex-col gap-4 md:flex-row md:items-start">
            <FormNavigationSidebar :sections="formSections" :active-section="activeSection" @scroll-to="scrollTo" />

            <form class="flex min-w-0 flex-1 flex-col gap-4 pb-12" @submit.prevent="submit">
                <div id="general">
                    <MainInformation :form="form" :customers="customers" />
                </div>

                <div id="items">
                    <OrderItems :form="form" :products="products" :services="services" />
                </div>

                <div id="additional">
                    <AdditionalDetails :form="form" :custom-field-definitions="customFieldDefinitions" />
                </div>

                <div id="evidence">
                    <FormSectionCard title="Evidencia fotográfica inicial"
                        description="Máximo 5 imágenes entre las guardadas y las nuevas.">
                        <div v-if="existingMedia.length" class="flex flex-col gap-3">
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                Imágenes guardadas
                            </p>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                                <div v-for="media in existingMedia" :key="media.id"
                                    class="group relative overflow-hidden rounded-2xl border border-gray-200 dark:border-[#3a3a3a]">
                                    <img :src="media.original_url" alt="Evidencia de la orden"
                                        class="h-28 w-full object-cover transition-transform duration-300 group-hover:scale-105">
                                    <div
                                        class="absolute inset-0 flex items-center justify-center bg-black/40 opacity-0 transition-opacity duration-300 group-hover:opacity-100">
                                        <Button icon="pi pi-trash" rounded severity="danger" size="small"
                                            v-tooltip.top="'Eliminar imagen'" @click="removeExistingImage(media.id)" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-col gap-1.5">
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                Añadir imágenes nuevas
                            </p>
                            <FileUpload name="initial_evidence_images[]" @select="onSelectImages" @remove="onRemoveImage"
                                :multiple="true" :show-upload-button="false" accept="image/*" :maxFileSize="2000000">
                                <template #empty>
                                    <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                                        Arrastra y suelta imágenes para añadirlas a la evidencia.
                                    </p>
                                </template>
                            </FileUpload>
                        </div>

                        <Message v-if="form.errors.initial_evidence_images" severity="error" variant="simple"
                            size="small" class="mt-2">
                            {{ form.errors.initial_evidence_images }}
                        </Message>
                        <Message v-if="form.errors.deleted_media_ids" severity="error" variant="simple" size="small"
                            class="mt-2">
                            {{ form.errors.deleted_media_ids }}
                        </Message>
                    </FormSectionCard>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
