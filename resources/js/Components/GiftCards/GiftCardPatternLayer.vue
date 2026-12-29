<script setup>
import { useId } from 'vue';

/**
 * Background of the gift card: the pattern the merchant chose, painted behind
 * the text. It is decoration only, so it never intercepts the pointer and stays
 * out of the accessibility tree.
 */
const props = defineProps({
    pattern: { type: String, default: 'bubbles' },
});

// Two cards may be on screen at once: each one needs its own SVG pattern id.
const patternId = `gift-card-pattern-${useId()}`;
</script>

<template>
    <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <template v-if="pattern === 'bubbles'">
            <span class="absolute -right-14 -top-20 h-56 w-56 rounded-full bg-white/15"></span>
            <span class="absolute -bottom-20 -left-16 h-60 w-60 rounded-full bg-white/10"></span>
        </template>

        <svg v-else-if="pattern !== 'none'" class="absolute inset-0 h-full w-full text-white"
            preserveAspectRatio="none">
            <defs>
                <pattern :id="patternId" width="48" height="48" patternUnits="userSpaceOnUse"
                    patternTransform="rotate(-12)">
                    <!-- Wrapped present: the icon the whole card is about -->
                    <g v-if="pattern === 'gift_box'" fill="currentColor" opacity="0.16"
                        transform="translate(10 11) scale(1.15)">
                        <rect x="2" y="9" width="20" height="12" rx="2"></rect>
                        <rect x="0" y="5" width="24" height="5" rx="1.6"></rect>
                        <rect x="10" y="5" width="4" height="16"></rect>
                        <circle cx="7.4" cy="3.4" r="2.4"></circle>
                        <circle cx="16.6" cy="3.4" r="2.4"></circle>
                    </g>

                    <!-- Scattered stars, the classic festive stamp -->
                    <g v-else-if="pattern === 'stars'" fill="currentColor" opacity="0.2">
                        <path transform="translate(8 9) scale(0.85)"
                            d="M12 2l2.9 6.2 6.8.9-5 4.7 1.3 6.7L12 17.3 5.9 20.5l1.4-6.7-5-4.7 6.8-.9z"></path>
                        <path transform="translate(26 28) scale(0.5)"
                            d="M12 2l2.9 6.2 6.8.9-5 4.7 1.3 6.7L12 17.3 5.9 20.5l1.4-6.7-5-4.7 6.8-.9z"></path>
                    </g>

                    <!-- Loose confetti: paper bits falling at different angles -->
                    <g v-else fill="currentColor" opacity="0.18">
                        <rect x="6" y="8" width="7" height="3" rx="1.5" transform="rotate(28 6 8)"></rect>
                        <rect x="28" y="14" width="6" height="3" rx="1.5" transform="rotate(-40 28 14)"></rect>
                        <circle cx="18" cy="30" r="2.2"></circle>
                        <rect x="34" y="34" width="7" height="3" rx="1.5" transform="rotate(18 34 34)"></rect>
                        <circle cx="8" cy="38" r="1.8"></circle>
                    </g>
                </pattern>
            </defs>

            <rect width="100%" height="100%" :fill="`url(#${patternId})`"></rect>
        </svg>

        <!-- Diagonal sheen: the depth of a printed card -->
        <span class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/10 to-transparent"></span>
    </div>
</template>
