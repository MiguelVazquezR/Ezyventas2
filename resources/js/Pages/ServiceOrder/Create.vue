<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import FormNavigationSidebar from '@/Components/FormNavigationSidebar.vue';
import StartSessionModal from '@/Components/StartSessionModal.vue';
import JoinSessionModal from '@/Components/JoinSessionModal.vue';
import { useScrollspy } from '@/Composables/useScrollspy';
import MainInformation from './Partials/Form/MainInformation.vue';
import OrderItems from './Partials/Form/OrderItems.vue';
import AdditionalDetails from './Partials/Form/AdditionalDetails.vue';

const props = defineProps({
    customFieldDefinitions: Array,
    customers: Array,
    products: Array,
    services: Array,
    userBankAccounts: Array,
});

const page = usePage();
const activeSession = computed(() => page.props.activeSession);
const joinableSessions = computed(() => page.props.joinableSessions);
const availableCashRegisters = computed(() => page.props.availableCashRegisters);

const isStartSessionModalVisible = ref(false);
const isJoinSessionModalVisible = ref(false);
const sessionModalAwaitingSubmit = ref(false);

const form = useForm({
    customer_id: '',
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    create_customer: false,
    // Blank shows the "$0.00" placeholder; an empty value counts as zero.
    credit_limit: null,
    item_description: '',
    reported_problems: '',
    promised_at: null,
    items: [],
    subtotal: 0,
    discount_type: 'fixed',
    discount_value: 0,
    discount_amount: 0,
    final_total: 0,
    custom_fields: {},
    initial_evidence_images: [],
    assign_technician: false,
    technician_name: '',
    technician_commission_type: 'percentage',
    technician_commission_value: null,
    cash_register_session_id: null,
});

const formSections = [
    { id: 'general', label: 'Cliente y equipo' },
    { id: 'items', label: 'Refacciones y mano de obra' },
    { id: 'additional', label: 'Técnico y detalles' },
    { id: 'evidence', label: 'Evidencia inicial' },
];

const { activeSection, scrollTo } = useScrollspy(formSections.map(section => section.id));

const onSelectImages = (event) => { form.initial_evidence_images = event.files; };

const onRemoveImage = (event) => {
    form.initial_evidence_images = form.initial_evidence_images
        .filter(image => image.objectURL !== event.file.objectURL);
};

const submit = () => {
    if (activeSession.value) {
        form.cash_register_session_id = activeSession.value.id;
        form.post(route('service-orders.store'));

        return;
    }

    sessionModalAwaitingSubmit.value = true;

    if (joinableSessions.value?.length > 0) {
        isJoinSessionModalVisible.value = true;

        return;
    }

    isStartSessionModalVisible.value = true;
};

const cancel = () => router.visit(route('service-orders.index'));

watch(activeSession, (newSession) => {
    if (!newSession || !sessionModalAwaitingSubmit.value) return;

    sessionModalAwaitingSubmit.value = false;
    submit();
});
</script>
<template>
    <Head title="Nueva orden de servicio" />

    <AppLayout>
        <FormActionBar title="Nueva orden de servicio" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Crear orden" submit-label-compact="Crear" @submit="submit" @cancel="cancel" />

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
                    <FormSectionCard title="Evidencia fotográfica inicial" description="Máximo 5 imágenes del equipo al recibirlo.">
                        <FileUpload name="initial_evidence_images[]" @select="onSelectImages" @remove="onRemoveImage"
                            :multiple="true" :show-upload-button="false" accept="image/*" :maxFileSize="2000000">
                            <template #empty>
                                <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                                    Arrastra y suelta las imágenes del equipo.
                                </p>
                            </template>
                        </FileUpload>
                        <Message v-if="form.errors.initial_evidence_images" severity="error" variant="simple"
                            size="small" class="mt-2">
                            {{ form.errors.initial_evidence_images }}
                        </Message>
                    </FormSectionCard>
                </div>
            </form>
        </div>

        <StartSessionModal v-model:visible="isStartSessionModalVisible" :cash-registers="availableCashRegisters"
            :user-bank-accounts="userBankAccounts" />
        <JoinSessionModal v-model:visible="isJoinSessionModalVisible" :sessions="joinableSessions" />
    </AppLayout>
</template>
