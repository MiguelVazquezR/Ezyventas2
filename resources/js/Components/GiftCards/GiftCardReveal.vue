<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import GiftCardBack from './GiftCardBack.vue';
import GiftCardEnvelope from './GiftCardEnvelope.vue';
import GiftCardFlip from './GiftCardFlip.vue';
import GiftCardPreview from './GiftCardPreview.vue';
import { useGiftCardConfetti } from '@/Composables/useGiftCardConfetti';
import { normalizeGiftCardDesign } from '@/Support/printing/giftCardDesign';

/**
 * The reveal of a gift card: the recipient taps the envelope, the flap folds
 * back, the card rises out of it and ends big in the center while the envelope
 * lies down behind it and confetti and streamers celebrate around the card.
 *
 * The envelope keeps the whole timeline in CSS; this component only starts it
 * and fires the confetti when the card is completely out. Once the card is out,
 * a tap turns it to its reverse with the codes and the terms.
 */
const props = defineProps({
    // Public payload of the card: amounts, dedication, design, business and codes.
    giftCard: { type: Object, required: true },
});

/** The card is completely out at this point: the confetti starts here. */
const CARD_OUT_AT = 1440;

/** Last keyframe of the sequence (the envelope finishing its fall). */
const SEQUENCE_MS = 2060;

const stageRef = ref(null);
const cardRef = ref(null);
const artRef = ref(null);

// The card is painted at its design size and scaled to the width of the stage,
// so it keeps the exact proportions of the artwork at any screen size.
const scale = ref(1);
const cardHeight = ref(null);

const isPlaying = ref(false);
const isAnimating = ref(false);

// True once the sequence has finished: the hint changes from opening to turning.
const hasRevealed = ref(false);

// Which face of the card is on screen: false is the artwork, true the reverse.
const isFlipped = ref(false);

const confetti = useGiftCardConfetti();

let timers = [];
let observer = null;
let reducedMotion = false;

const design = computed(() => normalizeGiftCardDesign(props.giftCard.design));

// Silver and pearl lead the celebration; the card palette adds the spark of color.
const confettiColors = computed(() => [
    '#FFFFFF', '#F2F5F8', '#DFE4EA', '#C3CBD6', '#FFFFFF',
    design.value.accent, design.value.accent, design.value.from, design.value.to,
]);

// What the customer reads under the card: first the envelope, then the turn.
const hintText = computed(() => {
    if (!hasRevealed.value) return 'Toca el sobre para abrir tu tarjeta';

    return isFlipped.value
        ? 'Toca la tarjeta para volver'
        : 'Toca la tarjeta para ver detalles';
});

const clearTimers = () => {
    timers.forEach(clearTimeout);
    timers = [];
};

const syncCardSize = () => {
    const wrapper = cardRef.value;
    const art = artRef.value;

    if (!wrapper || !art || !art.offsetWidth) return;

    scale.value = wrapper.clientWidth / art.offsetWidth;
    cardHeight.value = Math.round(art.offsetHeight * scale.value);
};

/** The card is already out: the celebration fires around its center. */
const celebrate = () => {
    const rect = cardRef.value?.getBoundingClientRect();

    const at = rect && window.innerWidth && window.innerHeight
        ? {
            x: (rect.left + rect.width / 2) / window.innerWidth,
            y: (rect.top + rect.height * 0.4) / window.innerHeight,
        }
        : { x: 0.5, y: 0.42 };

    confetti.celebrate({ at, colors: confettiColors.value });
};

/** Opens the envelope (or opens it again once the sequence has finished). */
const play = () => {
    if (isAnimating.value) return;

    clearTimers();
    isAnimating.value = true;

    // Restart the keyframes: drop the class, force a reflow and apply it again.
    isPlaying.value = false;
    if (stageRef.value) void stageRef.value.offsetWidth;
    isPlaying.value = true;

    if (reducedMotion) {
        hasRevealed.value = true;
        isAnimating.value = false;
        return;
    }

    timers.push(setTimeout(celebrate, CARD_OUT_AT));
    timers.push(setTimeout(() => {
        hasRevealed.value = true;
        isAnimating.value = false;
    }, SEQUENCE_MS));
};

onMounted(() => {
    reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

    syncCardSize();
    observer = new ResizeObserver(syncCardSize);
    if (cardRef.value) observer.observe(cardRef.value);

    // Reduced motion: no theatre, the card is simply there.
    if (reducedMotion) {
        isPlaying.value = true;
        hasRevealed.value = true;
    }
});

onBeforeUnmount(() => {
    clearTimers();
    confetti.stop();
    observer?.disconnect();
});
</script>

<template>
    <div class="reveal">
        <div ref="stageRef" class="reveal__stage">
            <GiftCardEnvelope :playing="isPlaying" @open="play">
                <!-- The card lives inside the envelope: the slot is what comes out -->
                <div ref="cardRef" class="card-resize" :style="cardHeight ? { height: `${cardHeight}px` } : null">
                    <div ref="artRef" class="card-art" :style="{ transform: `scale(${scale})` }">
                        <!-- One card with two faces: a tap turns it to the reverse -->
                        <GiftCardFlip v-model:flipped="isFlipped">
                            <template #front>
                                <GiftCardPreview :design="design" :amount="giftCard.initial_amount"
                                    :recipient-name="giftCard.recipient_name || ''"
                                    :sender-name="giftCard.sender_name || ''"
                                    :expiry-label="giftCard.expires_at_label || ''"
                                    :business-name="giftCard.business_name"
                                    :business-logo-url="giftCard.business_logo_url" />
                            </template>

                            <template #back>
                                <GiftCardBack :gift-card="giftCard" />
                            </template>
                        </GiftCardFlip>
                    </div>
                </div>
            </GiftCardEnvelope>
        </div>

        <!-- The hint follows the interaction: open the envelope, then turn the card -->
        <p class="hint">{{ hintText }}</p>
    </div>
</template>

<style scoped>
.reveal {
    position: relative;
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: center;
    text-align: center;
}

.reveal__stage {
    display: flex;
    width: 100%;
    justify-content: center;
}

/* The wrapper takes the width the envelope gives to the card (`58cqw`) */
.card-resize {
    width: 100%;
}

/* Design size of the card: it is scaled as a whole, so it never reflows */
.card-art {
    width: 22rem;
    min-height: 13.5rem;
    transform-origin: 0 0;
    transition: transform 200ms ease;
}

/* Tap hint: it hangs below the stage, so changing it never moves the card */
.hint {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    margin: 10px 0 0;
    color: #64748b;
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

@media (prefers-reduced-motion: reduce) {

    .card-art {
        transition: none;
    }
}
</style>
