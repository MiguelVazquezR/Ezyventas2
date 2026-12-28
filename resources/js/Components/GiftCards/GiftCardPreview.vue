<script setup>
import { computed } from 'vue';

/**
 * The gift card as the customer will hold it: a credit-card shaped artwork with
 * the logo of the business, the amount and the dedication. The sale dialog
 * previews it live while the cashier fills the form.
 */
const props = defineProps({
    amount: { type: Number, default: 0 },
    recipientName: { type: String, default: '' },
    senderName: { type: String, default: '' },
    message: { type: String, default: '' },
    expiryLabel: { type: String, default: '' },
    businessName: { type: String, default: null },
    businessLogoUrl: { type: String, default: null },
});

// Without a logo of its own the card wears the one of the platform.
const logoSrc = computed(() => props.businessLogoUrl || '/images/black_logo.png');
const businessLabel = computed(() => props.businessName || 'Ezyventas');
const recipientLabel = computed(() => props.recipientName.trim() || 'Quien la reciba');
const senderLabel = computed(() => props.senderName.trim());
const dedication = computed(() => props.message.trim());

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(value || 0);
</script>

<template>
    <div class="relative mx-auto flex min-h-[13.5rem] w-full max-w-[22rem] flex-col overflow-hidden rounded-3xl
        bg-gradient-to-br from-orange-500 via-orange-500 to-amber-400 text-white
        shadow-[0_26px_50px_-26px_rgba(234,88,12,0.85)] ring-1 ring-inset ring-white/20">
        <!-- Bubbles and sheen: the depth of a printed card -->
        <span class="pointer-events-none absolute -right-14 -top-20 h-56 w-56 rounded-full bg-white/15"></span>
        <span class="pointer-events-none absolute -bottom-20 -left-16 h-60 w-60 rounded-full bg-white/10"></span>
        <span class="pointer-events-none absolute inset-0 bg-gradient-to-tr from-transparent via-white/10 to-transparent"></span>

        <div class="relative flex h-full flex-1 flex-col justify-between gap-3 p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="gift-chip" aria-hidden="true">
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

            <div class="min-w-0">
                <p class="m-0 text-3xs uppercase tracking-widest font-bold text-white/80">Monto</p>
                <p class="m-0 mt-0.5 text-4xl font-light leading-none tracking-tight tabular-nums">
                    {{ formatCurrency(amount) }}
                </p>
            </div>

            <div class="min-w-0">
                <p v-if="dedication" class="m-0 mb-2 line-clamp-2 text-xs leading-snug text-white/90">"{{ dedication }}"</p>

                <div class="flex items-end justify-between gap-3">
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
    </div>
</template>

<style scoped>
/* Gold contact chip: the mark that makes the card read as a real one. */
.gift-chip {
    display: inline-flex;
    flex-direction: column;
    justify-content: center;
    gap: 3px;
    width: 26px;
    height: 19px;
    padding: 0 5px;
    border-radius: 5px;
    background: linear-gradient(135deg, #fde68a, #fbbf24);
    box-shadow: inset 0 0 0 1px rgba(120, 53, 15, 0.18);
}

.gift-chip__line {
    display: block;
    height: 1px;
    border-radius: 9999px;
    background: rgba(120, 53, 15, 0.35);
}
</style>
