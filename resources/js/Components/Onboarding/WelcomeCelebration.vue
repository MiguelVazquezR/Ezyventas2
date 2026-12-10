<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    userName: { type: String, default: '' },
    businessName: { type: String, default: '' },
    message: { type: String, default: '' },
});

const emit = defineEmits(['close']);

// The celebration is a transition, not a screen: it closes itself after a few
// seconds and the button (or Escape) only skips the wait. Keep this value in
// sync with the progress bar at the bottom of the card, which reads it inline.
const AUTO_CLOSE_MS = 7000;

const BRAND_COLORS = ['#FE6A12', '#ffa31a', '#ffc24d', '#10b981', '#3b82f6', '#ffffff'];

const visible = ref(true);
const actionButton = ref(null);

const timers = [];
let confetti = null;
let escapeHandler = null;
let disposed = false;
let previousBodyOverflow = '';

const subtitle = computed(
    () => props.message || 'Tu negocio está listo para empezar a vender.'
);

const thanks = computed(() =>
    props.userName
        ? `Gracias por tu preferencia, ${props.userName}.`
        : 'Gracias por tu preferencia.'
);

const prefersReducedMotion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const later = (ms, callback) => {
    if (disposed) return;

    timers.push(window.setTimeout(callback, ms));
};

const clearTimers = () => {
    timers.forEach((timer) => window.clearTimeout(timer));
    timers.length = 0;
};

// canvas-confetti paints on a fixed canvas without pointer events, so the
// particles fly over the card and never block the button.
const burst = (options) => {
    if (!confetti) return;

    confetti({ zIndex: 10000, colors: BRAND_COLORS, disableForReducedMotion: true, ...options });
};

const playCelebration = async () => {
    if (prefersReducedMotion()) return;

    try {
        const module = await import('canvas-confetti');
        confetti = module.default;
    } catch {
        // Without the library the CSS animations still carry the moment.
        return;
    }

    if (disposed) return;

    burst({ particleCount: 90, spread: 80, startVelocity: 42, ticks: 220, origin: { x: 0.5, y: 0.35 } });
    later(200, () => burst({ particleCount: 45, angle: 60, spread: 60, startVelocity: 55, origin: { x: 0, y: 0.75 } }));
    later(340, () => burst({ particleCount: 45, angle: 120, spread: 60, startVelocity: 55, origin: { x: 1, y: 0.75 } }));
    later(700, () => burst({ particleCount: 22, spread: 360, startVelocity: 22, ticks: 180, gravity: 0.4, scalar: 1.1, shapes: ['star'], origin: { x: 0.5, y: 0.4 } }));
    later(1600, () => burst({ particleCount: 30, spread: 100, startVelocity: 28, ticks: 200, origin: { x: 0.5, y: 0.55 } }));
};

const close = () => {
    if (!visible.value) return;

    visible.value = false;
    clearTimers();
    confetti?.reset?.();
    emit('close');
};

onMounted(async () => {
    // Lock the page behind the overlay so the wheel does not scroll the
    // dashboard while the celebration is on screen.
    previousBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    escapeHandler = (event) => {
        if (event.key === 'Escape') close();
    };
    window.addEventListener('keydown', escapeHandler);

    actionButton.value?.$el?.focus?.({ preventScroll: true });

    await playCelebration();

    later(AUTO_CLOSE_MS, close);
});

onBeforeUnmount(() => {
    disposed = true;
    clearTimers();
    confetti?.reset?.();
    document.body.style.overflow = previousBodyOverflow;

    if (escapeHandler) {
        window.removeEventListener('keydown', escapeHandler);
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition name="ez-celebration">
            <div
                v-if="visible"
                class="fixed inset-0 z-[10000] flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="welcome-celebration-title"
            >
                <!-- Fondo -->
                <div class="absolute inset-0 bg-[#141414]/90 backdrop-blur-md" @click="close"></div>

                <!-- Halos y destellos de marca -->
                <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
                    <div class="ez-halo absolute -top-32 inset-x-0 mx-auto h-[26rem] w-[26rem] rounded-full bg-[#FE6A12]/25 blur-[110px]"></div>
                    <div class="ez-halo ez-halo-late absolute -bottom-24 left-1/4 h-64 w-64 rounded-full bg-[#3b82f6]/15 blur-[90px]"></div>
                    <div class="ez-halo ez-halo-late absolute -bottom-16 right-1/4 h-56 w-56 rounded-full bg-[#10b981]/15 blur-[90px]"></div>

                    <i class="pi pi-star-fill ez-twinkle absolute left-[14%] top-[20%] !text-lg text-[#ffc24d]"></i>
                    <i class="pi pi-star-fill ez-twinkle ez-twinkle-late absolute right-[16%] top-[26%] !text-2xs text-[#ffa31a]"></i>
                    <i class="pi pi-star-fill ez-twinkle ez-twinkle-later absolute bottom-[22%] left-[22%] !text-2xs text-white/70"></i>
                    <i class="pi pi-star-fill ez-twinkle ez-twinkle-latest absolute bottom-[18%] right-[20%] !text-lg text-[#ffc24d]"></i>

                    <span class="ez-spark absolute left-[30%] top-[14%] h-1.5 w-1.5 rounded-full bg-white/80"></span>
                    <span class="ez-spark ez-spark-late absolute right-[28%] top-[56%] h-1 w-1 rounded-full bg-[#FE6A12]"></span>
                    <span class="ez-spark ez-spark-later absolute bottom-[34%] left-[12%] h-1 w-1 rounded-full bg-[#3b82f6]"></span>
                </div>

                <!-- Tarjeta de bienvenida -->
                <div class="ez-rise relative z-10 w-full max-w-lg overflow-hidden rounded-3xl border border-white/10 bg-[#232323]/85 p-6 text-center shadow-2xl backdrop-blur-xl sm:p-8">
                    <div class="relative mx-auto mb-5 flex h-20 w-20 items-center justify-center">
                        <span class="absolute inset-0 rounded-full bg-[#FE6A12]/20 blur-md"></span>
                        <span class="ez-orbit absolute inset-0 rounded-full border border-dashed border-[#FE6A12]/40"></span>
                        <span class="absolute inset-2 rounded-full border border-white/10"></span>
                        <i class="pi pi-star-fill relative !text-3xl text-[#ffa31a]"></i>
                    </div>

                    <span class="text-2xs uppercase tracking-widest font-bold text-[#ffa31a]">
                        Tu cuenta está lista
                    </span>

                    <h1 id="welcome-celebration-title" class="mt-2 text-3xl font-light tracking-tight text-white m-0">
                        ¡Bienvenido a Ezyventas!
                    </h1>

                    <p class="mt-3 text-sm text-white/70 m-0">
                        {{ subtitle }}
                    </p>

                    <p v-if="businessName" class="mt-3 inline-flex items-center gap-1.5 rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-medium text-white/80 m-0">
                        <i class="pi pi-shop !text-2xs"></i>
                        {{ businessName }}
                    </p>

                    <p class="mt-5 flex items-center justify-center gap-1.5 text-sm text-white/60 m-0">
                        <i class="pi pi-heart-fill ez-beat !text-xs text-[#FE6A12]"></i>
                        {{ thanks }}
                    </p>

                    <Button
                        ref="actionButton"
                        label="Entrar a mi negocio"
                        icon="pi pi-arrow-right"
                        iconPos="right"
                        @click="close"
                        class="mt-6 w-full !rounded-full !py-3 !text-sm !font-semibold"
                    />

                    <!-- Auto-cierre: la barra se completa antes de mostrar el panel -->
                    <div class="mt-5 h-1 w-full overflow-hidden rounded-full bg-white/10" aria-hidden="true">
                        <div
                            class="ez-timer h-full rounded-full bg-gradient-to-r from-[#FE6A12] via-[#ffa31a] to-[#ffc24d]"
                            :style="{ animationDuration: `${AUTO_CLOSE_MS}ms` }"
                        ></div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.ez-rise {
    animation: ez-rise 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.ez-halo {
    animation: ez-halo 6s ease-in-out infinite;
}

.ez-halo-late {
    animation-delay: 1.2s;
}

.ez-twinkle {
    animation: ez-twinkle 2.4s ease-in-out infinite;
}

.ez-twinkle-late {
    animation-delay: 0.5s;
}

.ez-twinkle-later {
    animation-delay: 1s;
}

.ez-twinkle-latest {
    animation-delay: 1.6s;
}

.ez-spark {
    animation: ez-spark 3s ease-in-out infinite;
}

.ez-spark-late {
    animation-delay: 0.8s;
}

.ez-spark-later {
    animation-delay: 1.7s;
}

.ez-orbit {
    animation: ez-orbit 9s linear infinite;
}

.ez-beat {
    display: inline-block;
    animation: ez-beat 1.8s ease-in-out infinite;
}

.ez-timer {
    width: 0;
    animation-name: ez-timer;
    animation-timing-function: linear;
    animation-fill-mode: forwards;
}

.ez-celebration-enter-active {
    transition: opacity 0.35s ease;
}

.ez-celebration-leave-active {
    transition: opacity 0.25s ease;
}

.ez-celebration-enter-from,
.ez-celebration-leave-to {
    opacity: 0;
}

@keyframes ez-rise {
    from {
        opacity: 0;
        transform: translateY(16px) scale(0.97);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes ez-halo {
    0%, 100% {
        opacity: 0.45;
        transform: scale(1);
    }
    50% {
        opacity: 0.85;
        transform: scale(1.08);
    }
}

@keyframes ez-twinkle {
    0%, 100% {
        opacity: 0.2;
        transform: scale(0.85) rotate(0deg);
    }
    50% {
        opacity: 1;
        transform: scale(1.15) rotate(18deg);
    }
}

@keyframes ez-spark {
    0%, 100% {
        opacity: 0;
        transform: translateY(4px) scale(0.6);
    }
    50% {
        opacity: 1;
        transform: translateY(-6px) scale(1.1);
    }
}

@keyframes ez-orbit {
    to {
        transform: rotate(360deg);
    }
}

@keyframes ez-beat {
    0%, 100% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.18);
    }
}

@keyframes ez-timer {
    from {
        width: 0;
    }
    to {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {
    .ez-rise,
    .ez-halo,
    .ez-twinkle,
    .ez-spark,
    .ez-orbit,
    .ez-beat {
        animation: none;
    }
}
</style>
