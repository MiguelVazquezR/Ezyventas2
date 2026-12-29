<script setup>
/**
 * The gift envelope: pearl paper, satin bow and a flap that folds back so the
 * card slides out of it. Every piece is inline SVG, so the artwork keeps its
 * detail at any size and needs no image at all.
 *
 * The opening is a timeline written in CSS: `playing` adds the class that runs
 * the keyframes (the bow leaves, the flap folds back, the card rises and the
 * envelope lies down to leave the card in front). The final frame stays, so the
 * envelope remains open behind the card.
 *
 * The card arrives through the default slot and is painted *behind* the paper:
 * that is what makes it look like it is really coming out of the envelope.
 */
defineProps({
    // Runs the opening sequence and keeps its last frame.
    playing: { type: Boolean, default: false },
    // Accessible name of the tap target.
    label: { type: String, default: 'Abrir tarjeta de regalo' },
});

const emit = defineEmits(['open']);
</script>

<template>
    <div class="stage" :class="{ 'is-playing': playing }">
        <span class="stage__glow stage__glow--white" aria-hidden="true"></span>
        <span class="stage__glow stage__glow--silver" aria-hidden="true"></span>

        <div class="stage__box">
            <!-- The whole envelope is the tap target, until it is opened -->
            <button type="button" class="stage__trigger" :disabled="playing" :aria-label="label"
                @click="emit('open')"></button>

            <!-- The card waits inside: painted behind the paper until the flap folds back -->
            <div class="stage__card">
                <slot />
            </div>

            <div class="envelope" aria-hidden="true">
                <!-- Front wall of the envelope: paper, mouth, ribbon and bow -->
                <div class="envelope__body">
                    <svg class="envelope__shell" viewBox="0 0 640 460">
                        <defs>
                            <!-- Pearl white surfaces -->
                            <linearGradient id="gc-env-body" x1="0.15" y1="0" x2="0.85" y2="1">
                                <stop offset="0%" stop-color="#ffffff" />
                                <stop offset="45%" stop-color="#f6f8fa" />
                                <stop offset="100%" stop-color="#e6e9ef" />
                            </linearGradient>
                            <radialGradient id="gc-env-body-light" cx="0.28" cy="0.18" r="0.85">
                                <stop offset="0%" stop-color="#ffffff" stop-opacity="0.95" />
                                <stop offset="100%" stop-color="#ffffff" stop-opacity="0" />
                            </radialGradient>

                            <!-- Mouth of the envelope: the shade of the inside -->
                            <linearGradient id="gc-env-mouth" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#4a5261" stop-opacity="0.38" />
                                <stop offset="55%" stop-color="#5b6472" stop-opacity="0.1" />
                                <stop offset="100%" stop-color="#5b6472" stop-opacity="0" />
                            </linearGradient>

                            <!-- Barely visible diagonal waves on the paper -->
                            <pattern id="gc-env-waves" width="24" height="24" patternUnits="userSpaceOnUse"
                                patternTransform="rotate(-28)">
                                <path d="M0,5 H24" fill="none" stroke="#c7ced8" stroke-width="1.2"
                                    stroke-opacity="0.5" />
                                <path d="M0,17 H24" fill="none" stroke="#ffffff" stroke-width="1.4"
                                    stroke-opacity="0.8" />
                            </pattern>

                            <!-- Reusable silhouettes -->
                            <clipPath id="gc-env-body-clip">
                                <rect x="30" y="120" width="580" height="310" rx="26" />
                            </clipPath>
                            <path id="gc-env-star-path"
                                d="M0,-10 C1.4,-3.2 3.2,-1.4 10,0 C3.2,1.4 1.4,3.2 0,10 C-1.4,3.2 -3.2,1.4 -10,0 C-3.2,-1.4 -1.4,-3.2 0,-10 Z" />
                        </defs>
                        <!-- Front wall of the envelope: white pearl paper with faint diagonal waves -->
                        <rect x="30" y="120" width="580" height="310" rx="26" fill="url(#gc-env-body)" />
                        <rect x="30" y="120" width="580" height="310" rx="26" fill="url(#gc-env-body-light)" />
                        <rect x="30" y="120" width="580" height="310" rx="26" fill="url(#gc-env-waves)"
                            opacity="0.55" />

                        <!-- Mouth: the shade of the inside, seen once the flap folds back -->
                        <g clip-path="url(#gc-env-body-clip)">
                            <rect x="30" y="120" width="580" height="52" fill="url(#gc-env-mouth)" />
                        </g>

                        <!-- Thin edge so the paper reads as a physical object -->
                        <rect x="30" y="120" width="580" height="310" rx="26" fill="none" stroke="#dfe3e9"
                            stroke-width="2" />

                        <!-- Small gift mark on the lower right corner -->
                        <g transform="translate(556,384)" fill="none" stroke="#b3bac3" stroke-width="3"
                            stroke-linecap="round" stroke-linejoin="round" opacity="0.9">
                            <rect x="-19" y="-6" width="38" height="27" rx="4" />
                            <rect x="-22" y="-17" width="44" height="11" rx="3" />
                            <path d="M0,-17 V21" />
                            <path d="M0,-17 C-7,-28 -20,-27 -19,-20 C-18,-13 -8,-14 0,-17 Z" />
                            <path d="M0,-17 C7,-28 20,-27 19,-20 C18,-13 8,-14 0,-17 Z" />
                        </g>

                        <!-- Discreet sparkles around the envelope -->
                        <g class="envelope__sparkles">
                            <use href="#gc-env-star-path" transform="translate(148,86) scale(0.9)" fill="#ffffff"
                                style="animation-delay: 0s" />
                            <use href="#gc-env-star-path" transform="translate(492,74) scale(0.6)" fill="#ffffff"
                                style="animation-delay: 1.1s" />
                            <use href="#gc-env-star-path" transform="translate(560,168) scale(0.45)" fill="#c3c9d1"
                                style="animation-delay: 2.1s" />
                            <use href="#gc-env-star-path" transform="translate(104,300) scale(0.5)" fill="#c3c9d1"
                                style="animation-delay: 0.6s" />
                            <circle cx="576" cy="128" r="3" fill="#ffffff" opacity="0.7" />
                            <circle cx="86" cy="196" r="2.5" fill="#ffffff" opacity="0.6" />
                        </g>
                    </svg>

                    <!-- Flap: two faces, so folding it back shows the inside of the paper.
                         It is painted before the bow, so the ribbon and the bow always lie
                         on top of the paper, never under the flap. -->
                    <div class="envelope__flap">
                        <div class="flap__face">
                            <svg viewBox="0 0 640 460">
                                <defs>
                                    <linearGradient id="gc-env-flap-grad" x1="0.2" y1="0" x2="0.75" y2="1">
                                        <stop offset="0%" stop-color="#ffffff" />
                                        <stop offset="55%" stop-color="#eef1f5" />
                                        <stop offset="100%" stop-color="#d3d8e1" />
                                    </linearGradient>
                                    <clipPath id="gc-env-flap-clip">
                                        <rect x="30" y="120" width="580" height="310" rx="26" />
                                    </clipPath>
                                    <filter id="gc-env-flap-shadow" x="-10%" y="-15%" width="120%" height="150%">
                                        <feDropShadow dx="0" dy="11" stdDeviation="11" flood-color="#5b6472"
                                            flood-opacity="0.28" />
                                    </filter>
                                </defs>

                                <!-- Upper flap with an elegant curved silhouette -->
                                <g clip-path="url(#gc-env-flap-clip)">
                                    <path d="M30,120 H610 C560,215 430,268 320,282 C210,268 80,215 30,120 Z"
                                        fill="url(#gc-env-flap-grad)" filter="url(#gc-env-flap-shadow)" />
                                </g>
                            </svg>
                        </div>

                        <div class="flap__face flap__face--inner">
                            <svg viewBox="0 0 640 460">
                                <defs>
                                    <linearGradient id="gc-env-flap-inner" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#bcc4cf" />
                                        <stop offset="45%" stop-color="#d8dde5" />
                                        <stop offset="100%" stop-color="#eef1f5" />
                                    </linearGradient>
                                    <clipPath id="gc-env-flap-inner-clip">
                                        <rect x="30" y="120" width="580" height="310" rx="26" />
                                    </clipPath>
                                </defs>

                                <!-- Inside of the flap: the paper in shade, with the fold on top -->
                                <g clip-path="url(#gc-env-flap-inner-clip)">
                                    <path d="M30,120 H610 C560,215 430,268 320,282 C210,268 80,215 30,120 Z"
                                        fill="url(#gc-env-flap-inner)" />
                                    <path d="M30,120 H610" fill="none" stroke="#8e97a3" stroke-opacity="0.45"
                                        stroke-width="4" />
                                </g>
                            </svg>
                        </div>
                    </div>

                    <!-- Ribbon and bow in their own layer: their fade is a plain HTML
                         opacity, which keeps the SVG filters of the satin intact (an
                         opacity on an SVG group breaks them) -->
                    <svg class="envelope__wrap" viewBox="0 0 640 460" aria-hidden="true">
                        <defs>
                            <linearGradient id="gc-env-ribbon" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0%" stop-color="#b0b6bf" />
                                <stop offset="12%" stop-color="#e9edf1" />
                                <stop offset="26%" stop-color="#ffffff" />
                                <stop offset="42%" stop-color="#c9cfd8" />
                                <stop offset="56%" stop-color="#949ba5" />
                                <stop offset="70%" stop-color="#e1e5ea" />
                                <stop offset="86%" stop-color="#b8bec7" />
                                <stop offset="100%" stop-color="#878e98" />
                            </linearGradient>
                            <linearGradient id="gc-env-satin" x1="0.1" y1="0" x2="0.9" y2="1">
                                <stop offset="0%" stop-color="#ffffff" />
                                <stop offset="28%" stop-color="#e4e8ed" />
                                <stop offset="60%" stop-color="#c0c6cf" />
                                <stop offset="100%" stop-color="#959ca6" />
                            </linearGradient>
                            <linearGradient id="gc-env-satin-dark" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#e2e6eb" />
                                <stop offset="55%" stop-color="#b6bcc5" />
                                <stop offset="100%" stop-color="#8c939d" />
                            </linearGradient>
                            <linearGradient id="gc-env-fold" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#78808a" stop-opacity="0.45" />
                                <stop offset="70%" stop-color="#98a0aa" stop-opacity="0.1" />
                            </linearGradient>
                            <linearGradient id="gc-env-highlight" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0%" stop-color="#ffffff" stop-opacity="0.95" />
                                <stop offset="100%" stop-color="#ffffff" stop-opacity="0" />
                            </linearGradient>
                            <linearGradient id="gc-env-sheen" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0%" stop-color="#ffffff" stop-opacity="0" />
                                <stop offset="50%" stop-color="#ffffff" stop-opacity="0.8" />
                                <stop offset="100%" stop-color="#ffffff" stop-opacity="0" />
                            </linearGradient>
                            <filter id="gc-env-ribbon-shadow" x="-60%" y="-5%" width="260%" height="115%">
                                <feDropShadow dx="5" dy="0" stdDeviation="5" flood-color="#5b6472"
                                    flood-opacity="0.18" />
                            </filter>
                            <filter id="gc-env-bow-shadow" x="-25%" y="-35%" width="150%" height="190%">
                                <feDropShadow dx="0" dy="8" stdDeviation="9" flood-color="#3f4753"
                                    flood-opacity="0.32" />
                            </filter>
                            <filter id="gc-env-blur" x="-60%" y="-60%" width="220%" height="220%">
                                <feGaussianBlur stdDeviation="7" />
                            </filter>

                            <clipPath id="gc-env-ribbon-clip">
                                <rect x="30" y="120" width="580" height="310" rx="26" />
                            </clipPath>
                            <path id="gc-env-loop-path"
                                d="M314,116 C296,72 246,36 188,42 C140,47 124,94 148,126 C172,158 248,158 314,146 Z" />
                            <path id="gc-env-tail-path"
                                d="M300,150 C286,204 258,250 218,296 L256,272 L280,308 C308,254 322,206 330,158 Z" />
                            <clipPath id="gc-env-loop-clip">
                                <use href="#gc-env-loop-path" />
                            </clipPath>

                            <!-- One half of the bow: the right half is the same shape mirrored -->
                            <g id="gc-env-bow-half">
                                <use href="#gc-env-tail-path" fill="url(#gc-env-satin-dark)" />
                                <use href="#gc-env-tail-path" fill="none" stroke="#ffffff" stroke-opacity="0.5"
                                    stroke-width="1.6" />
                                <use href="#gc-env-loop-path" fill="url(#gc-env-satin)" />
                                <g clip-path="url(#gc-env-loop-clip)">
                                    <!-- Twist of the satin next to the knot -->
                                    <path d="M314,120 C292,108 258,98 226,100 C254,120 286,138 314,146 Z"
                                        fill="url(#gc-env-fold)" />
                                    <!-- Inner shadow along the lower edge gives the loop volume -->
                                    <path d="M158,128 C186,152 250,156 310,148 C250,150 190,144 158,128 Z"
                                        fill="#6f7782" opacity="0.35" />
                                    <!-- Satin specular on the upper face -->
                                    <ellipse cx="202" cy="72" rx="50" ry="12" transform="rotate(-30 202 72)"
                                        fill="#ffffff" opacity="0.55" />
                                </g>
                                <path d="M304,112 C282,84 238,58 194,56" fill="none"
                                    stroke="url(#gc-env-highlight)" stroke-width="6" stroke-linecap="round" />
                                <use href="#gc-env-loop-path" fill="none" stroke="#ffffff" stroke-opacity="0.6"
                                    stroke-width="1.5" />
                            </g>

                            <!-- The satin sheen only lights the bow, never the paper -->
                            <clipPath id="gc-env-bow-clip">
                                <use href="#gc-env-loop-path" />
                                <use href="#gc-env-loop-path" transform="translate(640,0) scale(-1,1)" />
                                <use href="#gc-env-tail-path" />
                                <use href="#gc-env-tail-path" transform="translate(640,0) scale(-1,1)" />
                                <rect x="294" y="96" width="52" height="60" rx="16" />
                            </clipPath>
                        </defs>
                        <!-- Vertical ribbon running across the envelope -->
                        <g clip-path="url(#gc-env-ribbon-clip)">
                            <g filter="url(#gc-env-ribbon-shadow)">
                                <rect x="294" y="120" width="52" height="310" fill="url(#gc-env-ribbon)" />
                            </g>
                            <rect x="294" y="120" width="2" height="310" fill="#6f7782" opacity="0.3" />
                            <rect x="344" y="120" width="2" height="310" fill="#6f7782" opacity="0.3" />
                            <rect x="303" y="120" width="5" height="310" fill="#ffffff" opacity="0.6" />
                            <rect x="330" y="120" width="2" height="310" fill="#ffffff" opacity="0.35" />
                        </g>

                        <!-- Satin bow: two big loops, knot and tails with V cut ends -->
                        <g filter="url(#gc-env-bow-shadow)">
                            <ellipse cx="320" cy="136" rx="38" ry="48" fill="#5b6472" opacity="0.32"
                                filter="url(#gc-env-blur)" />
                            <use href="#gc-env-bow-half" />
                            <use href="#gc-env-bow-half" transform="translate(640,0) scale(-1,1)" />
                            <rect x="294" y="96" width="52" height="60" rx="16" fill="url(#gc-env-ribbon)" />
                            <rect x="294" y="96" width="52" height="60" rx="16" fill="none"
                                stroke="#ffffff" stroke-opacity="0.6" stroke-width="1.5" />
                            <ellipse cx="307" cy="114" rx="9" ry="16" fill="#ffffff" opacity="0.55" />
                            <path d="M296,126 C312,132 330,132 344,126" fill="none" stroke="#6f7782"
                                stroke-opacity="0.35" stroke-width="2" />
                        </g>

                        <!-- Slow sheen that sweeps across the bow only -->
                        <g clip-path="url(#gc-env-bow-clip)">
                            <rect class="envelope__sheen" x="0" y="20" width="130" height="300"
                                fill="url(#gc-env-sheen)" />
                        </g>
                    </svg>
                </div>
            </div>
            <!-- Discreet sparks that land around the card once it is out -->
            <svg class="stage__sparks" viewBox="0 0 640 460" aria-hidden="true">
                <defs>
                    <path id="gc-env-glint-path"
                        d="M0,-10 C1.4,-3.2 3.2,-1.4 10,0 C3.2,1.4 1.4,3.2 0,10 C-1.4,3.2 -3.2,1.4 -10,0 C-3.2,-1.4 -1.4,-3.2 0,-10 Z" />
                </defs>

                <g class="stage__glints">
                    <use href="#gc-env-glint-path" transform="translate(112,44) scale(1)" fill="#ffffff" />
                    <use href="#gc-env-glint-path" transform="translate(548,92) scale(0.7)" fill="#eef2f6"
                        style="animation-delay: 0.35s" />
                    <use href="#gc-env-glint-path" transform="translate(96,214) scale(0.6)" fill="#dde3ea"
                        style="animation-delay: 0.7s" />
                    <use href="#gc-env-glint-path" transform="translate(566,232) scale(0.85)" fill="#ffffff"
                        style="animation-delay: 0.5s" />
                    <use href="#gc-env-glint-path" transform="translate(504,26) scale(0.45)" fill="#cfd6df"
                        style="animation-delay: 1s" />
                    <use href="#gc-env-glint-path" transform="translate(150,120) scale(0.4)" fill="#cfd6df"
                        style="animation-delay: 0.85s" />
                    <circle cx="590" cy="150" r="2.5" fill="#ffffff" opacity="0.8" />
                    <circle cx="70" cy="140" r="2" fill="#ffffff" opacity="0.7" />
                </g>
            </svg>
        </div>
    </div>
</template>

<style scoped>
/* Lights behind the envelope: soft silver glows to focus the eye on it. */
.stage {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    overflow: visible;
}

.stage__glow {
    position: absolute;
    border-radius: 9999px;
    filter: blur(72px);
    pointer-events: none;
}

.stage__glow--white {
    left: 6%;
    width: 64%;
    aspect-ratio: 1;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.4), rgba(255, 255, 255, 0) 70%);
    animation: gc-env-glow 6s ease-in-out infinite;
}

.stage__glow--silver {
    right: 6%;
    width: 56%;
    aspect-ratio: 1;
    background: radial-gradient(circle, rgba(203, 213, 225, 0.38), rgba(203, 213, 225, 0) 70%);
    animation: gc-env-glow 7.5s ease-in-out infinite reverse;
}

/* The box is the 3D stage: `cqw` measurements are percentages of its width and
   `perspective` gives depth to the flap and to the fall of the envelope. */
.stage__box {
    position: relative;
    width: min(94vw, 560px);
    aspect-ratio: 640 / 460;
    container-type: inline-size;
    perspective: 1000px;
}

@media (min-width: 768px) {
    .stage__box {
        width: clamp(380px, 46vw, 560px);
    }
}

/* Tap target: an invisible sheet over the envelope, gone once it is opened. */
.stage__trigger {
    position: absolute;
    inset: 0;
    z-index: 6;
    padding: 0;
    border: 0;
    border-radius: 24px;
    background: none;
    cursor: pointer;
}

.stage__trigger:disabled {
    pointer-events: none;
    cursor: default;
}

.stage__trigger:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(226, 232, 240, 0.85);
}
/* ---------- Entrance ---------- */
.stage__box {
    animation: gc-env-in 720ms cubic-bezier(0.22, 0.85, 0.24, 1) both;
}

/* ---------- Card: waits inside and rises out of the mouth ---------- */
.stage__card {
    position: absolute;
    left: 50%;
    top: 2.875cqw;
    z-index: 1;
    width: 58cqw;
    transform-origin: 50% 100%;
    /* Hidden inside the envelope: behind the paper, tilted and a bit smaller */
    transform: translate(-50%, 22cqw) rotate(-5deg) scale(0.94);
    filter: drop-shadow(0 20px 30px rgba(15, 23, 42, 0.5));
    transition: transform 640ms cubic-bezier(0.16, 0.84, 0.28, 1);
}

/* ---------- Envelope ---------- */
.envelope {
    position: absolute;
    inset: 0;
    z-index: 2;
    transform-style: preserve-3d;
    /* Decoration only: the card in front must never lose its clicks. */
    pointer-events: none;
    animation: gc-env-float 7s ease-in-out infinite;
}

.envelope__body {
    position: absolute;
    inset: 0;
    transform-style: preserve-3d;
    transition: transform 320ms ease;
}

/* Hover: the envelope lifts so it reads as something to be opened. */
.stage__trigger:hover ~ .envelope .envelope__body,
.stage__trigger:focus-visible ~ .envelope .envelope__body {
    transform: translateY(-8px) scale(1.015);
}

.envelope__shell {
    display: block;
    width: 100%;
    height: 100%;
    filter: drop-shadow(0 28px 38px rgba(0, 0, 0, 0.7));
    transition: filter 320ms ease;
}

.stage__trigger:hover ~ .envelope .envelope__shell,
.stage__trigger:focus-visible ~ .envelope .envelope__shell {
    filter: drop-shadow(0 40px 52px rgba(0, 0, 0, 0.75));
}

/* Ribbon and bow live in their own layer over the paper, so their fade is a
   plain HTML opacity and the satin keeps its filters. */
.envelope__wrap {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    transform-origin: 50% 46%;
}

/* The flap turns around the fold of the envelope (y = 120 of 460). */
.envelope__flap {
    position: absolute;
    inset: 0;
    transform-style: preserve-3d;
    transform-origin: 50% 26.087%;
}

.flap__face {
    position: absolute;
    inset: 0;
    backface-visibility: hidden;
}

.flap__face--inner {
    transform: rotateY(180deg);
}

.flap__face svg {
    display: block;
    width: 100%;
    height: 100%;
}

/* Satin sheen and sparkles of the closed envelope. */
.envelope__sheen {
    animation: gc-env-sheen 6.5s ease-in-out infinite;
}

.envelope__sparkles use {
    animation: gc-env-sparkle 3.8s ease-in-out infinite;
}

/* ---------- Sparks around the card ---------- */
.stage__sparks {
    position: absolute;
    inset: 0;
    z-index: 5;
    opacity: 0;
    pointer-events: none;
}

/* ---------- Opening: last frame of every stage ----------
   These rules hold the end of the sequence, so the envelope stays open behind
   the card even when the user asked for reduced motion (no keyframes at all). */
.stage.is-playing .envelope {
    animation: none;
}

.stage.is-playing .envelope__wrap {
    opacity: 0;
}

.stage.is-playing .envelope__flap {
    opacity: 0;
    transform: rotateX(-168deg);
}

/* The card ends big and centered in the stage, the envelope lying behind it. */
.stage.is-playing .stage__card {
    transform: translate(-50%, 25cqw) rotate(0deg) scale(1.55);
}

/* The envelope drops on its back and leaves the stage: the card ends alone. */
.stage.is-playing .envelope__body {
    opacity: 0;
    transform: translateY(14cqw) rotateX(62deg) scale(0.84);
}

.stage.is-playing .stage__sparks {
    opacity: 1;
}

/* ---------- Opening: the timeline ----------
   bow out → flap folds back → card rises → envelope lies down. */
@media (prefers-reduced-motion: no-preference) {

    .stage.is-playing .envelope__wrap {
        animation: gc-env-bow-out 380ms cubic-bezier(0.4, 0, 0.2, 1) both;
    }

    .stage.is-playing .envelope__flap {
        animation: gc-env-flap-open 560ms cubic-bezier(0.34, 0.06, 0.2, 1) 140ms both;
    }

    .stage.is-playing .stage__card {
        animation: gc-env-card-out 820ms cubic-bezier(0.22, 0.72, 0.24, 1) 620ms both;
    }

    .stage.is-playing .envelope__body {
        animation: gc-env-lie-down 620ms cubic-bezier(0.45, 0.05, 0.55, 0.95) 1420ms both;
    }

    .stage.is-playing .stage__sparks {
        animation: gc-env-sparks-in 520ms ease-out 1180ms both;
    }

    .stage.is-playing .stage__glints use {
        animation: gc-env-sparkle 3.4s ease-in-out infinite;
    }
}

@keyframes gc-env-in {

    0% {
        opacity: 0;
        transform: scale(0.86) translateY(24px);
    }

    100% {
        opacity: 1;
        transform: scale(1) translateY(0);
    }
}

@keyframes gc-env-float {

    0%,
    100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-18px);
    }
}

@keyframes gc-env-glow {

    0%,
    100% {
        opacity: 0.7;
        transform: scale(1);
    }

    50% {
        opacity: 1;
        transform: scale(1.08);
    }
}

/* Satin sheen: it crosses the bow once per cycle, then rests. */
@keyframes gc-env-sheen {

    0% {
        opacity: 0;
        transform: translateX(-180px);
    }

    8% {
        opacity: 1;
    }

    50% {
        opacity: 1;
        transform: translateX(700px);
    }

    58%,
    100% {
        opacity: 0;
        transform: translateX(700px);
    }
}

@keyframes gc-env-sparkle {

    0%,
    100% {
        opacity: 0.25;
    }

    50% {
        opacity: 0.95;
    }
}

/* Bow and ribbon leave the paper: they rise a little and fade out. */
@keyframes gc-env-bow-out {

    0% {
        opacity: 1;
        transform: translateY(0) scale(1);
    }

    42% {
        opacity: 1;
        transform: translateY(-12px) scale(1.015);
    }

    100% {
        opacity: 0;
        transform: translateY(-46px) scale(0.92);
    }
}

/* The flap folds back over the fold of the envelope and is lost behind it. */
@keyframes gc-env-flap-open {

    0% {
        opacity: 1;
        transform: rotateX(0deg);
    }

    62% {
        opacity: 1;
        transform: rotateX(-132deg);
    }

    86% {
        opacity: 0.9;
        transform: rotateX(-166deg);
    }

    100% {
        opacity: 0;
        transform: rotateX(-176deg);
    }
}

/* The card leaves the envelope: it accelerates out, grows to the front and
   settles with a bounce in the middle of the stage. */
@keyframes gc-env-card-out {

    0% {
        transform: translate(-50%, 22cqw) rotate(-5deg) scale(0.94);
    }

    42% {
        transform: translate(-50%, 6cqw) rotate(1deg) scale(1.05);
    }

    70% {
        transform: translate(-50%, 23.2cqw) rotate(-0.7deg) scale(1.58);
    }

    84% {
        transform: translate(-50%, 25.7cqw) rotate(0.35deg) scale(1.53);
    }

    100% {
        transform: translate(-50%, 25cqw) rotate(0deg) scale(1.55);
    }
}

/* The envelope falls on its back and fades out so it never covers the card. */
@keyframes gc-env-lie-down {

    0% {
        opacity: 1;
        transform: translateY(0) rotateX(0deg) scale(1);
    }

    60% {
        opacity: 0.9;
        transform: translateY(10cqw) rotateX(46deg) scale(0.9);
    }

    100% {
        opacity: 0;
        transform: translateY(14cqw) rotateX(62deg) scale(0.84);
    }
}

@keyframes gc-env-sparks-in {

    0% {
        opacity: 0;
        transform: translateY(10px) scale(0.94);
    }

    100% {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* Same rule the rest of the app follows: reduced motion means no animation. */
@media (prefers-reduced-motion: reduce) {

    .stage__box,
    .envelope,
    .stage__glow,
    .stage__sparks {
        animation: none;
    }

    .envelope__wrap,
    .envelope__flap {
        transition: none;
    }

    .envelope__sheen {
        animation: none;
        opacity: 0;
    }

    .envelope__sparkles use {
        animation: none;
    }
}
</style>
