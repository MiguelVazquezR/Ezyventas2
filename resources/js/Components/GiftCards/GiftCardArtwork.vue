<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';

/**
 * The gift card itself: amount, dedication, code and the two scannable marks
 * (QR with the public link, CODE128 barcode with the code the register types).
 */
const props = defineProps({
    giftCard: { type: Object, required: true },
});

const qrDataUrl = ref('');
const barcodeElement = ref(null);

const isUsable = computed(() => props.giftCard?.status?.value === 'activa');
const hasRemainingBalance = computed(() => isUsable.value
    && Number(props.giftCard.balance) > 0
    && Number(props.giftCard.balance) < Number(props.giftCard.initial_amount));

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(value || 0);

/** Message shown when the card cannot pay anymore. */
const statusMessage = computed(() => {
    switch (props.giftCard?.status?.value) {
        case 'agotada':
            return 'Esta tarjeta ya se usó por completo.';
        case 'vencida':
            return 'Esta tarjeta pasó su fecha de vigencia.';
        case 'cancelada':
            return 'Esta tarjeta fue cancelada por el negocio.';
        default:
            return '';
    }
});

const buildQr = async () => {
    if (!props.giftCard?.public_url) return;

    qrDataUrl.value = await QRCode.toDataURL(props.giftCard.public_url, {
        width: 360,
        margin: 1,
        errorCorrectionLevel: 'M',
        color: { dark: '#111827', light: '#ffffff' },
    });
};

const buildBarcode = () => {
    if (!barcodeElement.value || !props.giftCard?.code) return;

    JsBarcode(barcodeElement.value, props.giftCard.code, {
        format: 'CODE128',
        displayValue: false,
        height: 56,
        width: 2,
        margin: 0,
        background: 'transparent',
        lineColor: '#111827',
    });
};

const renderCodes = async () => {
    await buildQr();
    await nextTick();
    buildBarcode();
};

onMounted(renderCodes);
watch(() => props.giftCard, renderCodes);
</script>

<template>
    <div class="flex flex-col gap-5">
        <article
            class="relative overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-[0_24px_60px_-32px_rgba(17,24,39,0.35)]">
            <!-- Brand strip -->
            <div class="h-1.5 w-full bg-gradient-to-r from-orange-500 to-amber-400"></div>

            <div class="flex flex-col gap-5 p-6 md:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Tarjeta de regalo</p>
                        <p class="m-0 mt-1 text-sm font-medium text-gray-900 truncate">
                            {{ giftCard.business_name || 'Gracias por tu compra' }}
                        </p>
                    </div>
                    <Badge :value="giftCard.status?.label" :severity="giftCard.status?.color || 'secondary'"
                        class="!text-2xs shrink-0" />
                </div>

                <!-- Amount -->
                <div class="flex flex-col items-start gap-1">
                    <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Monto de la tarjeta</p>
                    <p class="m-0 text-4xl md:text-5xl font-light tracking-tight tabular-nums text-gray-900 leading-none">
                        {{ formatCurrency(giftCard.initial_amount) }}
                    </p>
                    <p v-if="hasRemainingBalance" class="m-0 mt-1 text-xs text-gray-600">
                        Saldo disponible: <span class="font-semibold tabular-nums">{{ formatCurrency(giftCard.balance) }}</span>
                    </p>
                </div>

                <!-- Dedication -->
                <div v-if="giftCard.message || giftCard.sender_name || giftCard.recipient_name"
                    class="rounded-2xl border border-gray-200 bg-gray-50 px-4 py-4">
                    <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                        <template v-if="giftCard.recipient_name">Para {{ giftCard.recipient_name }}</template>
                        <template v-else>Para ti</template>
                        <template v-if="giftCard.sender_name"> · de {{ giftCard.sender_name }}</template>
                    </p>
                    <p v-if="giftCard.message" class="m-0 mt-2 text-sm leading-relaxed text-gray-700">"{{ giftCard.message }}"</p>
                </div>

                <!-- Code + scannable marks -->
                <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 p-5">
                    <div class="flex flex-col items-center gap-1 text-center">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Código</p>
                        <p class="m-0 font-mono text-lg md:text-xl font-semibold tracking-wider text-gray-900 break-all">
                            {{ giftCard.code }}
                        </p>
                    </div>

                    <div class="flex flex-col items-center gap-4 sm:flex-row sm:items-center sm:justify-center sm:gap-8">
                        <img v-if="qrDataUrl" :src="qrDataUrl" alt="Código QR de la tarjeta de regalo"
                            class="h-32 w-32 rounded-xl border border-gray-200 bg-white object-contain" />

                        <div class="min-w-0 flex-1 overflow-hidden">
                            <svg ref="barcodeElement" class="h-14 w-full" role="img"
                                aria-label="Código de barras de la tarjeta de regalo"></svg>
                        </div>
                    </div>

                    <p class="m-0 text-center text-3xs font-bold uppercase tracking-widest text-gray-500">
                        Muéstralo en caja o compártelo con quien la va a usar
                    </p>
                </div>

                <!-- Status warning -->
                <div v-if="statusMessage"
                    class="flex items-start gap-3 rounded-2xl border border-orange-200 bg-orange-50 px-4 py-3">
                    <i class="pi pi-exclamation-circle !text-sm text-orange-500 mt-0.5"></i>
                    <p class="m-0 text-sm leading-relaxed text-orange-900">{{ statusMessage }}</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 pt-4">
                    <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Folio {{ giftCard.folio }}</span>
                    <span v-if="giftCard.expires_at_label" class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                        Vence {{ giftCard.expires_at_label }}
                    </span>
                    <span v-else class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Sin vencimiento</span>
                </div>
            </div>
        </article>
    </div>
</template>
