<script setup>
import { Head } from '@inertiajs/vue3';
import GiftCardPublicLayout from '@/Layouts/GiftCardPublicLayout.vue';
import GiftCardReveal from '@/Components/GiftCards/GiftCardReveal.vue';

defineProps({
    // Card of the link, or null when the code does not match any card.
    giftCard: { type: Object, default: null },
});
</script>

<template>
    <Head :title="giftCard ? `Tarjeta de regalo ${giftCard.folio}` : 'Tarjeta de regalo'" />

    <GiftCardPublicLayout :business-name="giftCard?.business_name"
        :business-logo-url="giftCard?.business_logo_url">

        <!-- Unknown code: the link is wrong or the card no longer exists -->
        <div v-if="!giftCard"
            class="mx-auto flex max-w-md flex-col items-center gap-4 rounded-3xl border border-[#3a3a3a] bg-[#232323] px-6 py-10 text-center">
            <div class="flex h-14 w-14 items-center justify-center rounded-full bg-white/5 text-gray-400">
                <i class="pi pi-search !text-xl"></i>
            </div>
            <h1 class="m-0 text-2xl font-light tracking-tight text-white">No encontramos esta tarjeta</h1>
            <p class="m-0 text-sm leading-relaxed text-gray-400">
                Revisa que el enlace esté completo o pide a quien te la envió que lo comparta de nuevo.
            </p>
        </div>

        <!-- The envelope the recipient opens to find the card -->
        <GiftCardReveal v-else :gift-card="giftCard" />
    </GiftCardPublicLayout>
</template>
