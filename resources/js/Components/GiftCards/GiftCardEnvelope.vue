<script setup>
/**
 * Closed envelope the recipient sees first. It only shows who the gift is for
 * and asks for a tap; the page replaces it with the card itself.
 */
defineProps({
    recipientName: { type: String, default: null },
    senderName: { type: String, default: null },
});

const emit = defineEmits(['open']);
</script>

<template>
    <div class="flex flex-col items-center text-center py-6">
        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
            {{ recipientName ? `Para ${recipientName}` : 'Un regalo para ti' }}
        </p>

        <h1 class="mt-2 mb-0 text-3xl md:text-4xl font-light tracking-tight text-gray-900">
            Tienes una tarjeta de regalo
        </h1>

        <p v-if="senderName" class="mt-2 mb-0 text-sm text-gray-600">
            De parte de {{ senderName }}
        </p>

        <!-- Envelope: the flap breathes until the recipient taps the button -->
        <div class="envelope mt-10 mb-8" aria-hidden="true">
            <div class="envelope__body">
                <span class="envelope__seal">
                    <i class="pi pi-gift !text-lg"></i>
                </span>
            </div>
            <div class="envelope__flap"></div>
        </div>

        <Button label="Abrir tarjeta" icon="pi pi-envelope" severity="primary" @click="emit('open')"
            class="!rounded-full !px-8 !py-3 !text-xs !font-bold !uppercase !tracking-widest" />
    </div>
</template>

<style scoped>
.envelope {
    position: relative;
    width: 300px;
    max-width: 100%;
    height: 200px;
    perspective: 900px;
}

.envelope__body {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    padding-bottom: 22px;
    border-radius: 24px;
    background: linear-gradient(135deg, #f97316, #fbbf24);
    box-shadow: 0 24px 48px -24px rgba(249, 115, 22, 0.7);
}

.envelope__seal {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 46px;
    height: 46px;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.9);
    color: #ea580c;
}

.envelope__flap {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 64%;
    border-radius: 24px 24px 0 0;
    background: linear-gradient(180deg, #fb923c, #f59e0b);
    clip-path: polygon(0 0, 100% 0, 50% 100%);
    transform-origin: top center;
    animation: envelope-breathe 2.6s ease-in-out infinite;
}

@keyframes envelope-breathe {

    0%,
    100% {
        transform: rotateX(0deg);
    }

    50% {
        transform: rotateX(-20deg);
    }
}

/* Same rule the rest of the app follows: reduced motion means no animation. */
@media (prefers-reduced-motion: reduce) {
    .envelope__flap {
        animation: none;
    }
}
</style>
