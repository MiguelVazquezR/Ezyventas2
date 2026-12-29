<script setup>
import { computed } from 'vue';
import { normalizeGiftCardDesign, withAlpha } from '@/Support/printing/giftCardDesign';
import GiftCardOrnamentLayer from './GiftCardOrnamentLayer.vue';
import GiftCardPatternLayer from './GiftCardPatternLayer.vue';

/**
 * The gift card as the customer will hold it: a credit-card shaped artwork with
 * the logo of the business, the amount, the recipient and the expiry.
 *
 * The text layout never changes —it is the same card for every business— and the
 * merchant only designs the artwork: the palette, the ornament and the
 * background come from the gift card template. Until the business designs its
 * own card, the default sunset artwork is painted.
 */
const props = defineProps({
    /** Design of the gift card template: colors, ornament and background. */
    design: { type: Object, default: null },
    amount: { type: Number, default: 0 },
    recipientName: { type: String, default: '' },
    senderName: { type: String, default: '' },
    expiryLabel: { type: String, default: '' },
    businessName: { type: String, default: null },
    businessLogoUrl: { type: String, default: null },
});

const card = computed(() => normalizeGiftCardDesign(props.design));

const cardStyle = computed(() => ({
    backgroundImage: `linear-gradient(135deg, ${card.value.from} 0%, ${card.value.from} 30%, ${card.value.to} 100%)`,
    boxShadow: `0 26px 50px -26px ${withAlpha(card.value.from, 0.85)}`,
}));

// The chip borrows the accent color, so it belongs to the palette of the card.
const chipStyle = computed(() => ({
    background: `linear-gradient(135deg, ${card.value.accent}, ${card.value.to})`,
}));

// Without a logo of its own the card wears the one of the platform.
const logoSrc = computed(() => props.businessLogoUrl || '/images/black_logo.png');
const businessLabel = computed(() => props.businessName || 'Ezyventas');
const recipientLabel = computed(() => props.recipientName.trim() || 'Quien la reciba');
const senderLabel = computed(() => props.senderName.trim());

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(value || 0);
</script>

<template>
    <div class="relative mx-auto flex min-h-[13.5rem] w-full max-w-[22rem] flex-col overflow-hidden rounded-3xl
        text-white ring-1 ring-inset ring-white/20" :style="cardStyle">
        <GiftCardPatternLayer :pattern="card.pattern" />
        <GiftCardOrnamentLayer :ornament="card.ornament" :color="card.accent" />

        <div class="relative flex flex-1 flex-col gap-3 p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="gift-chip" :style="chipStyle" aria-hidden="true">
                            <span class="gift-chip__line"></span>
                            <span class="gift-chip__line"></span>
                        </span>
                        <span class="m-0 text-3xs uppercase tracking-widest font-bold text-white/85">Tarjeta de regalo</span>
                    </div>
                    <p class="m-0 mt-2 truncate text-sm font-medium text-white">{{ businessLabel }}</p>
                </div>

                <div class="flex h-9 w-max max-w-[9rem] shrink-0 items-center justify-center rounded-xl bg-white px-2.5 shadow-sm">
                    <img :src="logoSrc" :alt="`Logo de ${businessLabel}`" class="max-h-5 w-auto max-w-full object-contain" />
                </div>
            </div>

            <!-- The amount keeps a right padding: the ornament lives there -->
            <div class="min-w-0 pr-24">
                <p class="m-0 text-3xs uppercase tracking-widest font-bold text-white/80">Monto</p>
                <p class="m-0 mt-0.5 text-4xl font-light leading-none tracking-tight tabular-nums">
                    {{ formatCurrency(amount) }}
                </p>
            </div>

            <div class="mt-auto flex items-end justify-between gap-3">
                <div class="min-w-0">
                    <p class="m-0 text-3xs uppercase tracking-widest font-bold text-white/80">Para</p>
                    <p class="m-0 mt-0.5 truncate text-xs font-medium">{{ recipientLabel }}</p>
                    <p v-if="senderLabel" class="m-0 truncate text-3xs text-white/80">De parte de {{ senderLabel }}</p>
                </div>

                <div v-if="expiryLabel" class="shrink-0 text-right">
                    <p class="m-0 text-3xs uppercase tracking-widest font-bold text-white/80">Vigencia</p>
                    <p class="m-0 mt-0.5 text-xs font-medium">{{ expiryLabel }}</p>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Contact chip: the mark that makes the card read as a real one. Its colors
   come from the design of the template, never from this stylesheet. */
.gift-chip {
    display: inline-flex;
    flex-direction: column;
    justify-content: center;
    gap: 3px;
    width: 26px;
    height: 19px;
    padding: 0 5px;
    border-radius: 5px;
    box-shadow: inset 0 0 0 1px rgba(120, 53, 15, 0.18);
}

.gift-chip__line {
    display: block;
    height: 1px;
    border-radius: 9999px;
    background: rgba(120, 53, 15, 0.35);
}
</style>
