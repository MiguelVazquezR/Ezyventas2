<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';

/**
 * The reverse of the gift card, in three sections: the header with the business
 * and the folio, the codes with the alphanumeric code as the protagonist, and
 * the footer with the expiry and the terms. White, pearl gray and silver with
 * dark navy text.
 *
 * Both marks carry the very same identifier —the code of the card, which is
 * what the register validates— so the card is found in the point of sale
 * whichever one it reads: the QR from a phone, the CODE128 barcode from a laser
 * reader. Tapping the mark or the round button swaps them with a fade and a
 * scale, in both directions.
 */
const props = defineProps({
    /** Public payload of the card: codes, expiry, business and design. */
    giftCard: { type: Object, required: true },
});

const businessLabel = computed(() => props.giftCard.business_name || 'Ezyventas');
const expiryText = computed(() => (props.giftCard.expires_at_label
    ? `Vence ${props.giftCard.expires_at_label}`
    : 'Sin vencimiento'));

/** Which mark is on top: both stay rendered and cross-fade between them. */
const mark = ref('qr');
const qrDataUrl = ref('');
const barcodeElement = ref(null);

const markAction = computed(() => (mark.value === 'qr'
    ? 'Ver código de barras'
    : 'Ver código QR'));

const swapMark = () => {
    mark.value = mark.value === 'qr' ? 'barcode' : 'qr';
};

/**
 * Identifier encoded by both marks: the code the register types and validates.
 * The QR never carries the public link, so scanning either mark locates the
 * same card at the counter.
 */
const markPayload = computed(() => props.giftCard.code || '');

const buildQr = async () => {
    if (!markPayload.value) return;

    qrDataUrl.value = await QRCode.toDataURL(markPayload.value, {
        width: 320,
        margin: 1,
        errorCorrectionLevel: 'M',
        color: { dark: '#0f172a', light: '#ffffff' },
    }).catch(() => '');
};

const buildBarcode = () => {
    if (!barcodeElement.value || !markPayload.value) return;

    JsBarcode(barcodeElement.value, markPayload.value, {
        format: 'CODE128',
        displayValue: false,
        height: 64,
        width: 2,
        margin: 0,
        background: 'transparent',
        lineColor: '#0f172a',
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
    <div class="back">
        <div class="back__edge" aria-hidden="true"></div>

        <div class="back__body">
            <!-- 1. Header: the business and the folio of the card -->
            <header class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="m-0 text-3xs font-bold uppercase tracking-widest text-gray-500">Tarjeta de regalo</p>
                    <p class="m-0 mt-0.5 truncate text-xs font-medium text-gray-900">{{ businessLabel }}</p>
                </div>
                <p class="m-0 shrink-0 text-3xs font-bold uppercase tracking-widest text-gray-500">
                    Folio {{ giftCard.folio }}
                </p>
            </header>

            <!-- 2. Codes: the code leads, the scannable mark follows -->
            <section class="back__codes">
                <p class="m-0 text-3xs font-bold uppercase tracking-widest text-gray-500">Código</p>
                <p class="back__code">{{ giftCard.code }}</p>

                <div class="back__marks">
                    <!-- The mark itself is a swap target: QR square or barcode -->
                    <button type="button" class="back__zone" :aria-label="markAction" @click.stop="swapMark"
                        @keydown.enter.stop @keydown.space.stop>
                        <span class="back__qr" :class="{ 'back__mark--off': mark !== 'qr' }"
                            :aria-hidden="mark !== 'qr'">
                            <img v-if="qrDataUrl" :src="qrDataUrl" alt="Código QR de la tarjeta de regalo"
                                class="back__qr-img" />
                        </span>

                        <span class="back__bars" :class="{ 'back__mark--off': mark !== 'barcode' }"
                            :aria-hidden="mark !== 'barcode'">
                            <svg ref="barcodeElement" class="back__bars-svg" role="img"
                                aria-label="Código de barras de la tarjeta de regalo"></svg>
                        </span>
                    </button>

                    <!-- Round button: the same swap, easy to find with a thumb -->
                    <button type="button" class="back__swap" aria-label="Cambiar entre código QR y código de barras"
                        title="Cambiar entre código QR y código de barras" @click.stop="swapMark"
                        @keydown.enter.stop @keydown.space.stop>
                        <i class="pi pi-sync !text-2xs"></i>
                    </button>
                </div>
            </section>

            <!-- 3. Footer: expiry and terms -->
            <footer class="back__footer">
                <p class="m-0 text-3xs font-bold uppercase tracking-widest text-gray-500">{{ expiryText }}</p>
                <p class="m-0 back__terms">Válida en sucursales. No se canjea por efectivo.</p>
            </footer>
        </div>
    </div>
</template>

<style scoped>
/* Card body: pearl white, silver edges, dark navy text */
.back {
    position: relative;
    display: flex;
    flex-direction: column;
    width: 100%;
    height: 100%;
    overflow: hidden;
    border-radius: 1.5rem;
    color: #0f172a;
    background:
        radial-gradient(120% 90% at 100% 0%, #f1f5f9 0%, rgba(241, 245, 249, 0) 58%),
        linear-gradient(180deg, #ffffff 0%, #fdfefe 58%, #f8fafc 100%);
    box-shadow: inset 0 0 0 1px #e2e8f0;
}

/* Silver strip on the top edge, like the ones printed on a real card */
.back__edge {
    width: 100%;
    height: 4px;
    flex: none;
    background: linear-gradient(90deg, #e2e8f0 0%, #f8fafc 20%, #cbd5e1 48%, #ffffff 72%, #cbd5e1 100%);
}

.back__body {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 7px;
    min-height: 0;
    padding: 9px 14px 10px;
}

/* Codes section grows and centers the mark on the free space */
.back__codes {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 2px;
    min-height: 0;
}

/* The alphanumeric code is the protagonist of the reverse */
.back__code {
    margin: 0;
    font-family: ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace;
    font-size: 22px;
    line-height: 30px;
    font-weight: 600;
    letter-spacing: 0.08em;
    color: #0f172a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.back__marks {
    position: relative;
    display: flex;
    flex: 1;
    align-items: center;
    justify-content: center;
    min-height: 76px;
    margin-top: 2px;
}

/* Broadcast area of both marks; the side padding keeps them centered on the card */
.back__zone {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 76px;
    margin: 0;
    padding: 0 36px;
    border: 0;
    background: none;
    cursor: pointer;
}

/* QR inside a square with soft corners and a pearl frame */
.back__qr {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 76px;
    height: 76px;
    padding: 7px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 0 0 1px #e2e8f0, 0 12px 24px -18px rgba(15, 23, 42, 0.6);
    transition: opacity 250ms ease, transform 250ms ease;
}

.back__qr-img {
    display: block;
    width: 100%;
    height: 100%;
    border-radius: 9px;
    object-fit: contain;
}

/* Barcode takes the full broadcast area so a laser reader catches the bars */
.back__bars {
    position: absolute;
    top: 0;
    right: 36px;
    bottom: 0;
    left: 36px;
    display: flex;
    align-items: center;
    transition: opacity 250ms ease, transform 250ms ease;
}

.back__bars-svg {
    display: block;
    width: 100%;
    height: 64px;
}

/* The mark that leaves fades out while shrinking, both ways */
.back__mark--off {
    opacity: 0;
    transform: scale(0.9);
    pointer-events: none;
}

/* Round swap button on the right edge of the codes section */
.back__swap {
    position: absolute;
    top: 50%;
    right: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    margin: 0;
    padding: 0;
    transform: translateY(-50%);
    border: 0;
    border-radius: 9999px;
    color: #0f172a;
    background: #ffffff;
    box-shadow: 0 0 0 1px #e2e8f0, 0 10px 18px -14px rgba(15, 23, 42, 0.65);
    cursor: pointer;
    transition: background-color 200ms ease, box-shadow 200ms ease;
    -webkit-tap-highlight-color: transparent;
}

.back__swap:hover {
    background: #f1f5f9;
    box-shadow: 0 0 0 1px #cbd5e1, 0 10px 18px -12px rgba(15, 23, 42, 0.6);
}

.back__swap:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(148, 163, 184, 0.55);
}

/* Footer: expiry over the terms, separated by a silver hairline */
.back__footer {
    display: flex;
    flex: none;
    flex-direction: column;
    gap: 3px;
    padding-top: 6px;
    border-top: 1px solid #e2e8f0;
}

.back__terms {
    font-size: 10.5px;
    line-height: 14px;
    color: #64748b;
}

@media (prefers-reduced-motion: reduce) {

    .back__qr,
    .back__bars {
        transition: none;
    }
}
</style>
