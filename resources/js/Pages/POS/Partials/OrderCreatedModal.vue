<script setup>
import { computed, onBeforeUnmount, watch } from 'vue';
import { shortcutDisplay } from '@/Composables/posShortcuts';
import { useConfetti } from '@/Composables/useConfetti';

const props = defineProps({
    visible: Boolean,
    // { id, folio, total } flashed by the controller for a contra entrega order.
    order: { type: Object, default: null },
});

const emit = defineEmits(['update:visible', 'view-orders', 'show-ticket']);

const folio = computed(() => props.order?.folio ?? '');
const total = computed(() => Number(props.order?.total) || 0);
// The shortcut catalogue is the single source of truth for the "Alt + L" label.
const ordersShortcut = shortcutDisplay('orders');

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(value);

const confetti = useConfetti();

// The dialog needs a couple of frames to land, so the confetti waits for it.
let celebrateTimer = null;

watch(() => props.visible, (isVisible) => {
    clearTimeout(celebrateTimer);

    if (!isVisible) {
        confetti.stop();
        return;
    }

    celebrateTimer = setTimeout(confetti.celebrate, 200);
});

onBeforeUnmount(() => {
    clearTimeout(celebrateTimer);
    confetti.stop();
});

const close = () => emit('update:visible', false);

const viewOrders = () => {
    close();
    emit('view-orders');
};

const showTicket = () => emit('show-ticket');
</script>

<template>
    <Dialog :visible="visible" modal :draggable="false" :dismissableMask="true" class="w-full max-w-md"
        :breakpoints="{ '575px': '92vw' }" @update:visible="(value) => emit('update:visible', value)" :pt="{
            root: { class: 'overflow-hidden' },
            header: { class: 'px-6 pt-5 pb-0' },
            title: { class: 'text-base font-medium tracking-tight m-0' },
            content: { class: 'px-6 pb-6 pt-1' },
        }">

        <template #header>
            <h2 class="text-base font-medium tracking-tight text-gray-900 dark:text-white m-0">Pedido creado</h2>
        </template>

        <div class="flex flex-col items-center text-center">
            <!-- Check: pulsing halo, bounce in and a single shine sweep -->
            <div class="relative flex items-center justify-center w-28 h-28 mt-2 mb-4">
                <span class="absolute inset-0 rounded-full bg-emerald-500/10 success-halo"></span>
                <span class="absolute inset-0 rounded-full bg-emerald-500/10 success-halo success-halo--late"></span>

                <div
                    class="relative flex items-center justify-center w-20 h-20 rounded-full bg-emerald-500 overflow-hidden success-pop shadow-[0_16px_40px_-12px_rgba(16,185,129,0.85)]">
                    <i class="pi pi-check !text-4xl !font-bold text-white"></i>
                    <span class="success-shine" aria-hidden="true"></span>
                </div>
            </div>

            <h3 class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0">¡Pedido registrado!</h3>

            <p class="text-xs text-gray-500 dark:text-gray-400 mt-2 mb-6 m-0">
                El pedido
                <span class="font-semibold tabular-nums text-gray-900 dark:text-white">#{{ folio }}</span>
                se guardó correctamente.
            </p>

            <div
                class="w-full flex items-center justify-between gap-4 px-5 py-4 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a]">
                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Total del pedido</p>
                <p class="text-xl font-light tracking-tight tabular-nums text-gray-900 dark:text-white m-0">
                    {{ formatCurrency(total) }}
                </p>
            </div>

            <div
                class="w-full flex items-start gap-3 px-5 py-4 mt-3 rounded-2xl bg-primary-50 dark:bg-primary-900/30 border border-primary-100 dark:border-primary-900/50 text-left">
                <div class="flex items-center justify-center w-9 h-9 shrink-0 rounded-xl bg-primary-500/15 text-primary-500">
                    <i class="pi pi-receipt !text-base"></i>
                </div>

                <div class="min-w-0">
                    <p class="text-xs font-semibold text-gray-900 dark:text-white m-0">¿Cómo actualizar el estado?</p>

                    <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400 mt-1 m-0">
                        Presiona el botón
                        <span
                            class="inline-flex items-center justify-center w-6 h-6 rounded-full align-middle mx-0.5 bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] text-gray-700 dark:text-gray-200">
                            <i class="pi pi-truck !text-2xs"></i>
                        </span>
                        de la parte superior del punto de venta para ver y actualizar el estado de tus pedidos
                        pendientes.
                    </p>

                    <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400 mt-1 m-0">
                        También puedes presionar
                        <kbd
                            class="px-1.5 py-0.5 rounded-md bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] font-mono text-2xs font-semibold text-gray-700 dark:text-gray-200">{{ ordersShortcut }}</kbd>
                        para verlos todos.
                    </p>
                </div>
            </div>

            <Button label="Mostrar ticket" icon="pi pi-print" severity="secondary" outlined class="w-full !mt-4"
                @click="showTicket" />

            <Button label="Ver pedidos" icon="pi pi-truck" severity="secondary" outlined class="w-full !mt-2"
                @click="viewOrders" />

            <Button label="Nueva venta" icon="pi pi-plus" class="w-full !mt-2" @click="close" />
        </div>
    </Dialog>
</template>

<style scoped>
/* The check bounces in from the centre. */
@keyframes success-pop {
    0% {
        transform: scale(0.45);
        opacity: 0;
    }

    55% {
        transform: scale(1.08);
        opacity: 1;
    }

    100% {
        transform: scale(1);
        opacity: 1;
    }
}

/* A single highlight crossing the circle from left to right. */
@keyframes success-shine {
    0% {
        transform: translateX(-140%) skewX(-18deg);
        opacity: 0;
    }

    25% {
        opacity: 0.55;
    }

    100% {
        transform: translateX(240%) skewX(-18deg);
        opacity: 0;
    }
}

/* Soft ring pulsing around the check. */
@keyframes success-halo {
    0% {
        transform: scale(0.8);
        opacity: 0.6;
    }

    70%,
    100% {
        transform: scale(1.25);
        opacity: 0;
    }
}

.success-pop {
    animation: success-pop 520ms cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

.success-shine {
    position: absolute;
    top: -20%;
    left: 0;
    width: 40%;
    height: 140%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.85), transparent);
    animation: success-shine 900ms ease-in-out 260ms both;
    pointer-events: none;
}

.success-halo {
    animation: success-halo 1.8s ease-out 120ms infinite;
}

.success-halo--late {
    animation-delay: 1s;
}

/* Same rule the confetti composable follows: reduced motion means no celebration. */
@media (prefers-reduced-motion: reduce) {

    .success-pop,
    .success-shine,
    .success-halo {
        animation: none;
    }
}
</style>

