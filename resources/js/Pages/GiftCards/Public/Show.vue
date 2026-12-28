<script setup>
import { onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import GiftCardPublicLayout from '@/Layouts/GiftCardPublicLayout.vue';
import GiftCardEnvelope from '@/Components/GiftCards/GiftCardEnvelope.vue';
import GiftCardArtwork from '@/Components/GiftCards/GiftCardArtwork.vue';

const props = defineProps({
    // Card of the link, or null when the code does not match any card.
    giftCard: { type: Object, default: null },
});

const isOpen = ref(false);

// Reduced motion: no envelope theatre, the card is simply there.
onMounted(() => {
    const query = window.matchMedia?.('(prefers-reduced-motion: reduce)');

    if (query?.matches) isOpen.value = true;
});
</script>

<template>
    <Head :title="giftCard ? `Tarjeta de regalo ${giftCard.folio}` : 'Tarjeta de regalo'" />

    <GiftCardPublicLayout :business-name="giftCard?.business_name"
        :business-logo-url="giftCard?.business_logo_url">

        <!-- Unknown code: the link is wrong or the card no longer exists -->
        <div v-if="!giftCard"
            class="mx-auto flex max-w-md flex-col items-center gap-4 rounded-3xl border border-gray-200 bg-white px-6 py-10 text-center">
            <div class="flex h-14 w-14 items-center justify-center rounded-full bg-gray-100 text-gray-500">
                <i class="pi pi-search !text-xl"></i>
            </div>
            <h1 class="m-0 text-2xl font-light tracking-tight text-gray-900">No encontramos esta tarjeta</h1>
            <p class="m-0 text-sm leading-relaxed text-gray-600">
                Revisa que el enlace esté completo o pide a quien te la envió que lo comparta de nuevo.
            </p>
        </div>

        <template v-else>
            <Transition name="card-reveal" mode="out-in">
                <GiftCardEnvelope v-if="!isOpen" :recipient-name="giftCard.recipient_name"
                    :sender-name="giftCard.sender_name" @open="isOpen = true" />

                <GiftCardArtwork v-else :gift-card="giftCard" />
            </Transition>
        </template>
    </GiftCardPublicLayout>
</template>

<style scoped>
/* The card lands with a short lift once the envelope is opened. */
.card-reveal-enter-active,
.card-reveal-leave-active {
    transition: opacity 320ms ease, transform 320ms ease;
}

.card-reveal-enter-from,
.card-reveal-leave-to {
    opacity: 0;
    transform: translateY(14px);
}

@media (prefers-reduced-motion: reduce) {

    .card-reveal-enter-active,
    .card-reveal-leave-active {
        transition: none;
    }
}
</style>
