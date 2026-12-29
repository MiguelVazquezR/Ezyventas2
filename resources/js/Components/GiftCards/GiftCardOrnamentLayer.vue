<script setup>
/**
 * Ornament of the gift card: the festive mark the merchant chose, painted in the
 * accent color on the right side of the card —the only free area, because the
 * amount sits on the left and the logo on the top corner. The layer lives
 * behind the text, so a bright accent never eats the legibility of the amounts.
 */
defineProps({
    ornament: { type: String, default: 'bow' },
    color: { type: String, default: '#FDE68A' },
});
</script>

<template>
    <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <!-- Bow: two loops and two tails tied at the right edge of the card -->
        <svg v-if="ornament === 'bow'" class="absolute -right-1 top-1/2 h-24 w-24 -translate-y-1/2"
            viewBox="0 0 64 64" :style="{ color }" fill="currentColor">
            <path d="M31 26C20 6 4 6 6 20c1.6 10 14 12 25 8z" opacity="0.95"></path>
            <path d="M33 26C44 6 60 6 58 20c-1.6 10-14 12-25 8z" opacity="0.8"></path>
            <path d="M30 30c-6 8-12 18-14 28 6-2 12-4 16-10z" opacity="0.7"></path>
            <path d="M34 30c6 8 12 18 14 28-6-2-12-4-16-10z" opacity="0.55"></path>
            <circle cx="32" cy="28" r="6"></circle>
        </svg>

        <!-- Ribbon: two bands crossing the card diagonally -->
        <template v-else-if="ornament === 'ribbon'">
            <span class="absolute -left-10 top-5 h-5 w-[140%] -rotate-[16deg] rounded-full"
                :style="{ background: color, opacity: 0.3 }"></span>
            <span class="absolute -left-10 top-[62%] h-3 w-[140%] -rotate-[16deg] rounded-full"
                :style="{ background: color, opacity: 0.2 }"></span>
        </template>

        <!-- Stars: one large star with two small companions -->
        <svg v-else-if="ornament === 'stars'" class="absolute -right-1 top-1/2 h-24 w-24 -translate-y-1/2"
            viewBox="0 0 64 64" :style="{ color }" fill="currentColor">
            <path d="M40 4l4.6 9.9 10.8 1.4-7.9 7.5 2 10.8L40 28.4l-9.5 5.2 2-10.8-7.9-7.5 10.8-1.4z" opacity="0.95"></path>
            <path d="M14 34l2.6 5.6 6.2.8-4.5 4.3 1.1 6.1L14 47.9l-5.4 2.9 1.1-6.1-4.5-4.3 6.2-.8z" opacity="0.6"></path>
            <path d="M33 45l1.7 3.7 4 .5-2.9 2.8.7 3.9L33 54l-3.5 1.9.7-3.9-2.9-2.8 4-.5z" opacity="0.45"></path>
        </svg>

        <!-- Sparkles: four-point glints of different sizes -->
        <svg v-else-if="ornament === 'sparkles'" class="absolute -right-1 top-1/2 h-24 w-24 -translate-y-1/2"
            viewBox="0 0 64 64" :style="{ color }" fill="currentColor">
            <path d="M42 6c2 10 6 14 16 16-10 2-14 6-16 16-2-10-6-14-16-16 10-2 14-6 16-16z" opacity="0.95"></path>
            <path d="M16 30c1.2 6 3.6 8.4 9.6 9.6-6 1.2-8.4 3.6-9.6 9.6-1.2-6-3.6-8.4-9.6-9.6 6-1.2 8.4-3.6 9.6-9.6z" opacity="0.65"></path>
            <path d="M32 48c.8 4 2.4 5.6 6.4 6.4-4 .8-5.6 2.4-6.4 6.4-.8-4-2.4-5.6-6.4-6.4 4-.8 5.6-2.4 6.4-6.4z" opacity="0.5"></path>
        </svg>

        <!-- Confetti: paper bits falling on the right side of the card -->
        <svg v-else-if="ornament === 'confetti'" class="absolute -right-1 top-1/2 h-24 w-24 -translate-y-1/2"
            viewBox="0 0 64 64" :style="{ color }" fill="currentColor">
            <rect x="30" y="8" width="10" height="4" rx="2" transform="rotate(24 30 8)" opacity="0.9"></rect>
            <rect x="48" y="20" width="9" height="4" rx="2" transform="rotate(-32 48 20)" opacity="0.7"></rect>
            <circle cx="38" cy="31" r="3" opacity="0.8"></circle>
            <rect x="24" y="44" width="10" height="4" rx="2" transform="rotate(12 24 44)" opacity="0.6"></rect>
            <circle cx="52" cy="48" r="2.5" opacity="0.5"></circle>
            <rect x="40" y="56" width="8" height="3.5" rx="1.75" transform="rotate(-18 40 56)" opacity="0.45"></rect>
        </svg>
    </div>
</template>
