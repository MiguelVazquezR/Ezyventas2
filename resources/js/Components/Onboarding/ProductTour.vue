<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * Guided tour with a spotlight.
 *
 * Every step points at a DOM node through a CSS selector (or a resolver
 * function). The overlay paints a hole over that node with a single huge
 * box-shadow, so the rest of the screen is dimmed and only the element being
 * explained stays lit. Clicks reach the hole, which lets a step ask the user to
 * press a real button ("interactive"); the remaining surface swallows the
 * clicks so the tour cannot be broken by accident.
 *
 * Steps may name a target that does not exist yet, for example a dialog the
 * user has to open first: `wait: true` keeps the step pending until the node
 * appears, and the steps that never find their target are skipped. A step may
 * also declare `include`, one selector (or a list) of nodes the spotlight must
 * cover together with the target: a combobox grows its options outside its own
 * box, and the lit area has to grow with them so the merchant can pick inside
 * the hole instead of behind the dimmed surface.
 *
 * A step may also declare the action that completes it through `advanceOn`: a
 * selector that shows up once the merchant does what the card asks, or a
 * predicate read from the page state. The step then moves on by itself, so the
 * tour is walked by using the screen instead of hunting for "Siguiente": a step
 * with `advanceOn` has no manual next, it only moves once the action happens.
 * The close button and "Omitir" stay available so the walk can never trap the
 * merchant.
 */

const props = defineProps({
    visible: { type: Boolean, default: false },
    steps: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:visible', 'finish', 'skip']);

const HALO = 8;
const GAP = 14;
const MARGIN = 12;
const RETRY_MS = 200;
// A guided step gets a short grace period for the paint, a waiting step gets
// much longer because the user has to open the dialog by hand.
const RETRY_LIMIT = 8;
const WAIT_LIMIT = 300;
// How often a step looks for the action that completes it. Fast enough to feel
// immediate, slow enough to stay idle while the merchant reads the card.
const ADVANCE_MS = 220;

const index = ref(0);
const hole = ref(null);
const card = ref(null);
const cardBox = ref({ width: 360, height: 200 });
const viewport = ref({ width: window.innerWidth, height: window.innerHeight });
const waiting = ref(false);

let retryTimer = null;
let advanceTimer = null;
let attempts = 0;
let frame = null;

const step = computed(() => props.steps[index.value] ?? null);
const total = computed(() => props.steps.length);
const isLast = computed(() => index.value >= total.value - 1);
const isInteractive = computed(() => Boolean(step.value?.interactive));
// The card asks for an action instead of a click on "Siguiente". It stays true
// even while the target is missing, so a waiting step cannot be skipped either.
const awaitingAction = computed(() => Boolean(step.value?.advanceOn));

const holeStyle = computed(() => (hole.value
    ? {
        top: `${hole.value.top}px`,
        left: `${hole.value.left}px`,
        width: `${hole.value.width}px`,
        height: `${hole.value.height}px`,
    }
    : {}));

/** Four click blockers around the hole: inside it, the app stays usable. */
const blockers = computed(() => {
    const box = hole.value;
    const { width: vw, height: vh } = viewport.value;

    if (!box) return {};

    const bottom = box.top + box.height;
    const right = box.left + box.width;

    return {
        top: { left: '0px', top: '0px', width: '100%', height: `${Math.max(box.top, 0)}px` },
        bottom: { left: '0px', top: `${bottom}px`, width: '100%', height: `${Math.max(vh - bottom, 0)}px` },
        left: { left: '0px', top: `${box.top}px`, width: `${Math.max(box.left, 0)}px`, height: `${box.height}px` },
        right: { left: `${right}px`, top: `${box.top}px`, width: `${Math.max(vw - right, 0)}px`, height: `${box.height}px` },
    };
});

/** The card sits below the target when there is room, otherwise above it. */
const cardStyle = computed(() => {
    const { width: vw, height: vh } = viewport.value;
    const { width, height } = cardBox.value;

    if (!hole.value) {
        return {
            left: `${Math.max((vw - width) / 2, MARGIN)}px`,
            top: `${Math.max(vh - height - MARGIN * 2, MARGIN)}px`,
        };
    }

    const box = hole.value;
    const spaceBelow = vh - (box.top + box.height);
    const spaceAbove = box.top;
    const wantsTop = step.value?.placement === 'top'
        || (step.value?.placement !== 'bottom' && spaceBelow < height + GAP + MARGIN && spaceAbove > spaceBelow);

    const top = wantsTop ? box.top - height - GAP : box.top + box.height + GAP;
    const centered = box.left + box.width / 2 - width / 2;

    return {
        top: `${Math.min(Math.max(top, MARGIN), Math.max(vh - height - MARGIN, MARGIN))}px`,
        left: `${Math.min(Math.max(centered, MARGIN), Math.max(vw - width - MARGIN, MARGIN))}px`,
    };
});

const clearRetry = () => {
    if (retryTimer) {
        window.clearTimeout(retryTimer);
        retryTimer = null;
    }
};

const resolveTarget = () => {
    const current = step.value;

    if (!current?.target) return null;
    if (typeof current.target === 'function') return current.target();

    return document.querySelector(current.target);
};

const measureCard = () => {
    if (!card.value) return;

    const width = card.value.offsetWidth;
    const height = card.value.offsetHeight;

    if (width === cardBox.value.width && height === cardBox.value.height) return;

    cardBox.value = { width, height };
};

const measureViewport = () => {
    const width = window.innerWidth;
    const height = window.innerHeight;

    // The advance watch refreshes the geometry a few times per second, so the
    // viewport object is only rewritten when it really changed.
    if (width === viewport.value.width && height === viewport.value.height) return;

    viewport.value = { width, height };
};

/** Reads the current geometry; returns false while the target is missing. */
const refresh = (scrollIntoView = false) => {
    measureViewport();

    const element = resolveTarget();

    if (!element) {
        hole.value = null;
        waiting.value = true;

        return false;
    }

    if (scrollIntoView) {
        element.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'smooth' });
    }

    const box = element.getBoundingClientRect();

    // A drawer that stays mounted while closed reports an empty box: the target
    // is not on screen yet, so the step keeps waiting instead of lighting a dot.
    if (box.width === 0 && box.height === 0) {
        hole.value = null;
        waiting.value = true;

        return false;
    }

    // The extra panels (an open options list, for instance) widen the same hole.
    const lit = resolveExtras().reduce(
        (area, extra) => unionRect(area, extra.getBoundingClientRect()),
        { top: box.top, left: box.left, right: box.left + box.width, bottom: box.top + box.height },
    );

    const nextHole = {
        top: lit.top - HALO,
        left: lit.left - HALO,
        width: lit.right - lit.left + HALO * 2,
        height: lit.bottom - lit.top + HALO * 2,
    };

    const currentHole = hole.value;

    // The geometry is refreshed while a panel opens and closes, so the hole is
    // only rewritten when it actually moved: no needless re-renders.
    if (!currentHole
        || currentHole.top !== nextHole.top
        || currentHole.left !== nextHole.left
        || currentHole.width !== nextHole.width
        || currentHole.height !== nextHole.height) {
        hole.value = nextHole;
    }

    waiting.value = false;

    nextTick(measureCard);

    return true;
};

/** A hidden node keeps its box at 0×0, which is how this tour reads "not yet". */
const isOnScreen = (element) => {
    if (!element) return false;

    const box = element.getBoundingClientRect();

    return box.width > 0 || box.height > 0;
};

/** Plain rectangle of a DOM box, in viewport coordinates. */
const rectOf = (box) => ({
    top: box.top,
    left: box.left,
    right: box.left + box.width,
    bottom: box.top + box.height,
});

const unionRect = (area, box) => {
    const extra = rectOf(box);

    return {
        top: Math.min(area.top, extra.top),
        left: Math.min(area.left, extra.left),
        right: Math.max(area.right, extra.right),
        bottom: Math.max(area.bottom, extra.bottom),
    };
};

/**
 * Nodes the spotlight covers along with the target, such as the options panel
 * a combobox opens. Only on-screen nodes count, so a closed panel never widens
 * the hole.
 */
const resolveExtras = () => {
    const rule = step.value?.include;

    if (!rule) return [];

    return (Array.isArray(rule) ? rule : [rule])
        .map((selector) => (typeof selector === 'function' ? selector() : document.querySelector(selector)))
        .filter((element) => isOnScreen(element));
};

/**
 * Has the merchant already done what the card asks? `advanceOn` is either the
 * selector of a node that only exists after the action (a dialog that opens, a
 * step that changes) or a predicate over the state the page owns.
 */
const actionDone = () => {
    const rule = step.value?.advanceOn;

    if (!rule) return false;
    if (typeof rule === 'function') return Boolean(rule());

    return isOnScreen(document.querySelector(rule));
};

const clearAdvanceWatch = () => {
    if (advanceTimer) {
        window.clearInterval(advanceTimer);
        advanceTimer = null;
    }
};

/**
 * Keeps an eye on the current step while it is on screen: the geometry is
 * refreshed when the step covers an extra panel that opens and closes under it,
 * and the walk moves on as soon as `advanceOn` is satisfied. It only fires once
 * the target is lit, so a step that still waits for its dialog cannot be
 * completed by an earlier click.
 */
const startAdvanceWatch = () => {
    clearAdvanceWatch();

    const current = step.value;

    // Guided steps without an action and without an extra panel keep the manual
    // button and no timer.
    if (!current?.advanceOn && !current?.include) return;

    advanceTimer = window.setInterval(() => {
        if (!props.visible || !hole.value) return;

        // The options panel opens and closes without moving the input.
        if (step.value?.include) refresh();

        if (!hole.value || !actionDone()) return;

        if (index.value + 1 >= total.value) finish();
        else goTo(index.value + 1);
    }, ADVANCE_MS);
};

const finish = () => {
    clearRetry();
    clearAdvanceWatch();
    emit('update:visible', false);
    emit('finish');
};

const skip = () => {
    clearRetry();
    clearAdvanceWatch();
    emit('update:visible', false);
    emit('skip');
};

function startPolling() {
    clearRetry();
    attempts = 0;

    const limit = step.value?.wait ? WAIT_LIMIT : RETRY_LIMIT;

    const poll = () => {
        if (!props.visible) return;

        if (refresh(true)) return;

        attempts += 1;

        if (attempts > limit) {
            // A step whose target never shows up must not trap the tour.
            if (index.value + 1 >= total.value) finish();
            else goTo(index.value + 1);

            return;
        }

        retryTimer = window.setTimeout(poll, RETRY_MS);
    };

    poll();
}

const goTo = (value) => {
    if (!props.visible || total.value === 0) return;

    if (value >= total.value) {
        finish();

        return;
    }

    if (value < 0) return;

    index.value = value;
    hole.value = null;
    waiting.value = true;

    step.value?.onEnter?.();

    startPolling();
    startAdvanceWatch();
};

const next = () => goTo(index.value + 1);
const previous = () => goTo(index.value - 1);

// The page may close the tour on its own: confirming the sale is the last step,
// so the POS finishes the walk once the payment went through.
defineExpose({ next, previous, goTo, finish, skip });

/** Scroll and resize move the target, so the hole follows it. */
const syncGeometry = () => {
    if (!props.visible || frame) return;

    frame = window.requestAnimationFrame(() => {
        frame = null;

        if (!props.visible) return;

        if (resolveTarget()) refresh();
        else measureViewport();
    });
};

const onKeydown = (event) => {
    if (!props.visible) return;

    const tag = event.target?.tagName;
    const isTyping = ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || event.target?.isContentEditable === true;

    if (event.key === 'Escape') {
        event.preventDefault();
        skip();

        return;
    }

    if (isTyping) return;

    if (event.key === 'ArrowRight') {
        // An action step is walked by using the screen: the key does nothing.
        if (awaitingAction.value) return;

        event.preventDefault();
        next();
    }

    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        previous();
    }
};

watch(() => props.visible, (isVisible) => {
    if (isVisible) {
        index.value = 0;
        goTo(0);
    } else {
        clearRetry();
        clearAdvanceWatch();
    }
}, { immediate: true });

onMounted(() => {
    window.addEventListener('resize', syncGeometry);
    window.addEventListener('scroll', syncGeometry, true);
    window.addEventListener('keydown', onKeydown);

    // The card is not in the DOM during setup, so its size is read here the
    // first time and the geometry of the opening step is corrected.
    nextTick(() => {
        measureCard();

        if (props.visible) refresh();
    });
});

onBeforeUnmount(() => {
    clearRetry();
    clearAdvanceWatch();
    window.removeEventListener('resize', syncGeometry);
    window.removeEventListener('scroll', syncGeometry, true);
    window.removeEventListener('keydown', onKeydown);

    if (frame) window.cancelAnimationFrame(frame);
});
</script>

<template>
    <Teleport to="body">
        <Transition name="ez-tour">
            <div v-if="visible && step"
                class="pointer-events-none fixed inset-0 z-[12000]" role="dialog" aria-modal="true" aria-live="polite"
                aria-label="Recorrido guiado">
                <!-- Dim: one huge shadow around the hole, so only the target stays lit -->
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div v-if="hole" class="ez-tour-hole absolute rounded-2xl" :style="holeStyle">
                        <span class="ez-tour-pulse absolute inset-0 rounded-2xl"></span>
                    </div>
                    <div v-else class="ez-tour-veil absolute inset-0"></div>
                </div>

                <!-- Guided steps lock the page; interactive ones keep the hole usable.
                     The blockers are the only nodes that swallow clicks, so the
                     spotlight hole lets the real button underneath receive them. -->
                <div v-if="!isInteractive && hole" class="pointer-events-auto absolute inset-0" aria-hidden="true"></div>
                <template v-else-if="isInteractive && hole">
                    <div class="pointer-events-auto absolute" :style="blockers.top"></div>
                    <div class="pointer-events-auto absolute" :style="blockers.bottom"></div>
                    <div class="pointer-events-auto absolute" :style="blockers.left"></div>
                    <div class="pointer-events-auto absolute" :style="blockers.right"></div>
                </template>

                <!-- Card -->
                <div ref="card"
                    class="ez-tour-card pointer-events-auto absolute w-[min(22rem,92vw)] rounded-3xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-[#3a3a3a] dark:bg-[#232323]"
                    :style="cardStyle" @click.stop>
                    <div class="mb-3 flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl bg-accent-orange-soft text-accent-orange-strong">
                                <i :class="step.icon || 'pi pi-sparkles'" class="!text-sm"></i>
                            </span>
                            <div class="min-w-0">
                                <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                    Paso {{ index + 1 }} de {{ total }}
                                </p>
                                <h2 class="m-0 truncate text-lg font-light tracking-tight text-gray-900 dark:text-white">
                                    {{ step.title }}
                                </h2>
                            </div>
                        </div>

                        <button type="button"
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-[#1a1a1a] dark:hover:text-white"
                            aria-label="Omitir recorrido" @click="skip">
                            <i class="pi pi-times !text-2xs"></i>
                        </button>
                    </div>

                    <p class="m-0 text-sm text-gray-700 dark:text-gray-400">{{ step.description }}</p>

                    <p v-if="waiting && !hole"
                        class="mt-3 flex items-start gap-2 rounded-2xl border border-accent-orange-soft bg-accent-orange-soft p-3 text-sm text-gray-700 dark:text-gray-400 m-0">
                        <i class="pi pi-info-circle !text-sm mt-0.5 shrink-0 text-accent-orange-strong"></i>
                        <span>{{ step.waitText || 'Sigue los pasos anteriores para continuar.' }}</span>
                    </p>

                    <!-- The step completes itself: no manual next while the action is pending -->
                    <p v-if="awaitingAction && hole"
                        class="mt-3 mb-0 flex items-center gap-2 text-xs font-medium text-gray-500 dark:text-gray-400">
                        <span class="h-1.5 w-1.5 shrink-0 animate-pulse rounded-full bg-accent-orange"></span>
                        <span>Hazlo en la pantalla y el recorrido continúa solo</span>
                    </p>

                    <div class="mt-4 flex items-center gap-1.5" aria-hidden="true">
                        <span v-for="dotIndex in total" :key="dotIndex" class="h-1.5 rounded-full transition-all"
                            :class="dotIndex - 1 === index ? 'w-5 bg-accent-orange' : 'w-1.5 bg-gray-200 dark:bg-[#3a3a3a]'"></span>
                    </div>

                    <div class="mt-4 flex items-center justify-between gap-2">
                        <Button label="Omitir" text severity="secondary" class="!rounded-full !px-2 !text-xs"
                            @click="skip" />

                        <div class="flex items-center gap-2">
                            <Button v-if="index > 0" label="Atrás" text severity="secondary" icon="pi pi-arrow-left"
                                class="!rounded-full !text-xs" @click="previous" />
                            <Button v-if="!awaitingAction" :label="isLast ? 'Listo' : 'Siguiente'"
                                icon="pi pi-arrow-right" iconPos="right"
                                class="!rounded-full !px-4 !text-xs !font-semibold" @click="next" />
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.ez-tour-hole {
    box-shadow: 0 0 0 9999px rgba(9, 9, 11, 0.72);
    transition: top 0.25s ease, left 0.25s ease, width 0.25s ease, height 0.25s ease;
}

.ez-tour-pulse {
    box-shadow: 0 0 0 2px #fe6a12, 0 0 0 6px rgba(254, 106, 18, 0.28);
    animation: ez-tour-pulse 2.2s ease-in-out infinite;
}

.ez-tour-veil {
    background-color: rgba(9, 9, 11, 0.72);
}

.ez-tour-card {
    transition: top 0.25s ease, left 0.25s ease;
}

.ez-tour-enter-active,
.ez-tour-leave-active {
    transition: opacity 0.2s ease;
}

.ez-tour-enter-from,
.ez-tour-leave-to {
    opacity: 0;
}

@keyframes ez-tour-pulse {
    0%, 100% {
        box-shadow: 0 0 0 2px #fe6a12, 0 0 0 6px rgba(254, 106, 18, 0.28);
    }
    50% {
        box-shadow: 0 0 0 2px #fe6a12, 0 0 0 14px rgba(254, 106, 18, 0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .ez-tour-hole,
    .ez-tour-card {
        transition: none;
    }

    .ez-tour-pulse {
        animation: none;
    }
}
</style>
