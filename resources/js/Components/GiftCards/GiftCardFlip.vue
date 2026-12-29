<script setup>
import { onBeforeUnmount, ref } from 'vue';

/**
 * The gift card as a physical object: both faces live inside the same 3D card
 * and a click turns it on its vertical axis to show the reverse —the codes, the
 * expiry and the terms—. A second click brings the artwork back.
 *
 * Both faces stay rendered the whole time, so the turn never flickers and the
 * reverse is already painted before the card starts to move.
 */
const props = defineProps({
    /** Which face the card shows: false is the artwork, true is the reverse. */
    flipped: { type: Boolean, default: false },
    /** Accessible name of the card, read by screen readers. */
    label: { type: String, default: 'Voltear la tarjeta de regalo' },
});

const emit = defineEmits(['update:flipped']);

/** Length of the turn: the card ignores clicks until it has landed. */
const FLIP_MS = 820;

// True while the card is moving: a second click waits for the turn to finish.
const isFlipping = ref(false);

let timer = null;

const toggle = () => {
    if (isFlipping.value) return;

    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

    // Without motion the card changes face at once, so there is nothing to lock.
    if (!reducedMotion) {
        isFlipping.value = true;
        timer = setTimeout(() => {
            isFlipping.value = false;
        }, FLIP_MS);
    }

    emit('update:flipped', !props.flipped);
};

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="flip" :class="{ 'is-flipped': flipped, 'is-flipping': isFlipping }" role="button" tabindex="0"
        :aria-pressed="flipped" :aria-label="label" @click="toggle" @keydown.enter.prevent="toggle"
        @keydown.space.prevent="toggle">
        <div class="flip__inner">
            <!-- Front: the artwork of the business template -->
            <div class="flip__face flip__face--front">
                <slot name="front" />
            </div>

            <!-- Reverse: codes, expiry and terms, turned around its own axis -->
            <div class="flip__face flip__face--back">
                <slot name="back" />
            </div>
        </div>

        <!-- Glint that sweeps the surface while the card turns -->
        <span class="flip__glare" aria-hidden="true"></span>
    </div>
</template>

<style scoped>
.flip {
    position: relative;
    width: 100%;
    border-radius: 1.5rem;
    outline: none;
    cursor: pointer;
    perspective: 1400px;
    transition: transform 240ms ease;
}

/* Hover: the card lifts a little, as if it were picked up to be turned. */
.flip:hover,
.flip:focus-visible {
    transform: translateY(-8px);
}

.flip:focus-visible {
    box-shadow: 0 0 0 3px rgba(148, 163, 184, 0.55);
}

.flip__inner {
    position: relative;
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    width: 100%;
    transform-style: preserve-3d;
    transition: transform 820ms cubic-bezier(0.4, 0, 0.2, 1);
}

.flip.is-flipped .flip__inner {
    transform: rotateY(180deg);
}

/* Both faces share the same cell, so they always have the exact same size */
.flip__face {
    grid-area: 1 / 1;
    min-width: 0;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}

.flip__face--back {
    transform: rotateY(180deg);
}

/* Only the face in front listens: the hidden one never steals a click */
.flip:not(.is-flipped) .flip__face--back,
.flip.is-flipped .flip__face--front {
    pointer-events: none;
}

.flip__glare {
    position: absolute;
    inset: 0;
    z-index: 3;
    overflow: hidden;
    border-radius: 1.5rem;
    pointer-events: none;
    opacity: 0;
}

.flip__glare::after {
    content: '';
    position: absolute;
    top: -20%;
    left: 0;
    width: 45%;
    height: 140%;
    background: linear-gradient(100deg, rgba(255, 255, 255, 0) 0%, rgba(255, 255, 255, 0.5) 44%,
            rgba(255, 255, 255, 0.88) 52%, rgba(255, 255, 255, 0.3) 60%, rgba(255, 255, 255, 0) 100%);
    filter: blur(2px);
    transform: translateX(-120%) skewX(-12deg);
}

.flip.is-flipping .flip__glare {
    animation: gc-flip-glare 820ms cubic-bezier(0.4, 0, 0.2, 1);
}

.flip.is-flipping .flip__glare::after {
    animation: gc-flip-sweep 820ms cubic-bezier(0.4, 0, 0.2, 1);
}

@keyframes gc-flip-glare {

    0% {
        opacity: 0;
    }

    18% {
        opacity: 1;
    }

    82% {
        opacity: 0.85;
    }

    100% {
        opacity: 0;
    }
}

@keyframes gc-flip-sweep {

    0% {
        transform: translateX(-120%) skewX(-12deg);
    }

    100% {
        transform: translateX(320%) skewX(-12deg);
    }
}

@media (prefers-reduced-motion: reduce) {

    .flip,
    .flip__inner {
        transition: none;
    }

    .flip:hover,
    .flip:focus-visible {
        transform: none;
    }

    /* The glint is motion too: without motion the card simply changes face */
    .flip__glare {
        display: none;
    }
}
</style>
