<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import GiftCardPreview from '@/Components/GiftCards/GiftCardPreview.vue';
import {
    DEFAULT_GIFT_CARD_DESIGN,
    GIFT_CARD_DESIGN_TYPE,
    normalizeGiftCardDesign,
} from '@/Support/printing/giftCardDesign';
import TemplateIdentityCard from './Partials/TemplateIdentityCard.vue';
import GiftCardDesignCard from './Partials/GiftCardDesignCard.vue';

/**
 * Editor of the gift card design.
 *
 * The business designs a single card: the palette, the ornament and the
 * background. The text layout is fixed, so the preview on the right paints the
 * very same card the point of sale shows while selling it.
 */
const props = defineProps({
    branches: { type: Array, default: () => [] },
    templateLimit: { type: Number, default: -1 },
    templateUsage: { type: Number, default: 0 },
    /** Name and logo of the business, painted inside the preview. */
    previewBusiness: { type: Object, default: () => ({ name: null, logo_url: null }) },
    // Present only when the design already exists.
    printTemplate: { type: Object, default: null },
});

const isEditing = computed(() => Boolean(props.printTemplate));

const pageTitle = computed(() => (isEditing.value ? 'Editar tarjeta de regalo' : 'Nueva tarjeta de regalo'));

const limitReached = computed(() => {
    if (isEditing.value || props.templateLimit === -1) {
        return false;
    }

    return props.templateUsage >= props.templateLimit;
});

const form = useForm({
    name: '',
    type: GIFT_CARD_DESIGN_TYPE,
    // A gift card has no module to choose: the point of sale is the only place
    // that paints it, so the context travels fixed from here.
    context_types: ['gift_card'],
    is_default: false,
    branch_ids: [],
    content: {
        config: { ...DEFAULT_GIFT_CARD_DESIGN },
        elements: [],
    },
});

// The stored design may come from an older template: normalizing it fills the
// values it does not have yet, so the form never starts half empty.
if (props.printTemplate) {
    form.name = props.printTemplate.name ?? '';
    form.is_default = Boolean(props.printTemplate.is_default);
    form.branch_ids = (props.printTemplate.branches ?? []).map((branch) => branch.id);
    form.content.config = normalizeGiftCardDesign(props.printTemplate.content?.config);

    // The loaded design is the starting point: the bar must not say
    // "Sin guardar" before the merchant touches anything.
    form.defaults();
}

// Whatever the merchant has typed so far: a color still without its six digits
// falls back to the default one instead of breaking the preview.
const design = computed(() => normalizeGiftCardDesign(form.content.config));

const submit = () => {
    if (isEditing.value) {
        form.put(route('print-templates.update', props.printTemplate.id));

        return;
    }

    form.post(route('print-templates.store'));
};

const cancel = () => router.visit(route('print-templates.index'));

// Example data: the card is sold with the amount and dedication of the sale.
const sampleCard = {
    amount: 500,
    recipientName: 'María López',
    senderName: 'Juan Pérez',
    expiryLabel: '6 meses',
};
</script>

<template>
    <Head :title="pageTitle" />
    <AppLayout>
        <div v-if="limitReached"
            class="mx-auto mt-6 max-w-2xl rounded-3xl border border-gray-200 bg-white p-8 text-center dark:border-[#3a3a3a] dark:bg-[#232323]">
            <div class="mb-5 flex justify-center">
                <div class="flex size-20 items-center justify-center rounded-full bg-gray-100 dark:bg-[#1a1a1a]">
                    <i class="pi pi-lock !text-4xl text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                </div>
            </div>

            <h1 class="m-0 text-xl font-semibold text-gray-900 dark:text-white">Límite de plantillas alcanzado</h1>
            <p class="mx-auto mt-2 mb-6 max-w-md text-sm text-gray-600 dark:text-gray-400">
                Tu plan actual ya no permite más plantillas. Mejora tu suscripción para seguir personalizando tu
                tarjeta de regalo.
            </p>

            <div class="flex flex-col justify-center gap-3 sm:flex-row">
                <Link :href="route('subscription.manage')">
                    <Button label="Mejorar suscripción" icon="pi pi-arrow-up" />
                </Link>
                <Link :href="route('print-templates.index')">
                    <Button label="Volver a las plantillas" icon="pi pi-arrow-left" severity="secondary" outlined />
                </Link>
            </div>
        </div>

        <template v-else>
            <FormActionBar :title="pageTitle" :dirty="form.isDirty" :processing="form.processing"
                submit-label="Guardar tarjeta" max-width-class="max-w-7xl" @submit="submit" @cancel="cancel" />

            <form class="mx-auto grid max-w-7xl grid-cols-1 gap-4 pb-12 lg:grid-cols-12" @submit.prevent="submit">
                <div class="flex flex-col gap-4 lg:col-span-5">
                    <Message v-if="form.errors.limit" severity="error" variant="simple" size="small">
                        {{ form.errors.limit }}
                    </Message>

                    <TemplateIdentityCard :form="form" :branches="branches" :show-context="false" :allow-auto="false"
                        name-placeholder="Ej: Tarjeta de regalo de temporada"
                        description="Con un nombre y las sucursales donde se vende ya puedes guardar la tarjeta." />

                    <GiftCardDesignCard :form="form" />
                </div>

                <div class="lg:col-span-7">
                    <div class="lg:sticky lg:top-20">
                        <section
                            class="flex flex-col gap-3 rounded-3xl border border-gray-200 bg-white p-4 dark:border-[#3a3a3a] dark:bg-[#232323]">
                            <header class="min-w-0">
                                <h2 class="m-0 text-base font-semibold text-gray-900 dark:text-white">Vista previa</h2>
                                <p class="m-0 mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Así se ve la tarjeta en el punto de venta al venderla.
                                </p>
                            </header>

                            <div class="flex items-center justify-center rounded-2xl bg-gray-100 p-6 dark:bg-[#1a1a1a]">
                                <GiftCardPreview :design="design" :amount="sampleCard.amount"
                                    :recipient-name="sampleCard.recipientName" :sender-name="sampleCard.senderName"
                                    :expiry-label="sampleCard.expiryLabel"
                                    :business-name="previewBusiness?.name ?? null"
                                    :business-logo-url="previewBusiness?.logo_url ?? null" />
                            </div>

                            <p class="m-0 text-xs text-gray-500 dark:text-gray-400">
                                La tarjeta lleva escritos el monto, el nombre de quien la recibe, el de quien la regala y
                                la vigencia de cada venta; tú solo eliges cómo se ve. Los datos de esta vista previa son
                                un ejemplo.
                            </p>
                        </section>
                    </div>
                </div>
            </form>
        </template>
    </AppLayout>
</template>
