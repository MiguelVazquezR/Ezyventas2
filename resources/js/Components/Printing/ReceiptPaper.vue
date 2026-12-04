<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    preview: { type: Object, default: null },
    context: { type: Object, required: true },
    status: { type: String, default: 'idle' },
    loading: { type: Boolean, default: false },
    error: { type: String, default: null },
    // Printer that will receive the job, painted on the deck of the machine.
    printerName: { type: String, default: null },
    // Paper width of the selected template, so the deck never lies about it.
    paperWidth: { type: String, default: '80mm' },
    // The sheet only feeds once the dialog is fully on screen, so the animation
    // never starts while the window is still painting.
    armed: { type: Boolean, default: true },
});

/**
 * The dark block is the printer slot; the status lives there so the operator
 * reads "Todo listo / Imprimiendo / Impreso" without leaving the dialog.
 */
const STATUS_META = {
    idle: { label: 'Todo listo', led: 'bg-gray-400' },
    printing: { label: 'Imprimiendo…', led: 'bg-amber-400' },
    printed: { label: 'Impreso', led: 'bg-emerald-400' },
    error: { label: 'Revisar', led: 'bg-rose-400' },
};

const statusMeta = computed(() => STATUS_META[props.status] ?? STATUS_META.idle);
const isPrinting = computed(() => props.status === 'printing');

// The deck repeats the paper width of the template being printed.
const paperWidthLabel = computed(() => (props.paperWidth === '58mm' ? '58 mm' : '80 mm'));

// A 58 mm roll is visibly narrower than an 80 mm one, measured against the body
// of the machine so both widths keep their real proportion.
const paperWidthClass = computed(() => (props.paperWidth === '58mm'
    ? 'w-[72%]'
    : 'w-[92%]'));

// Without a printer the deck says so instead of showing a brand that prints nothing.
const printerLabel = computed(() => {
    const name = String(props.printerName ?? '').trim();

    return name || 'Sin impresora';
});

/**
 * Every reprint feeds the sheet out again: the key remounts the paper so the
 * feed animation starts from the slot instead of jumping to the end.
 */
const feedKey = ref(0);

watch(() => props.status, (status) => {
    if (status === 'printing') feedKey.value += 1;
});

const money = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value ?? 0));

const units = (value) => new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 2,
}).format(Number(value ?? 0));

const isPayment = computed(() => ['abono', 'order_payment'].includes(props.preview?.kind));

const amounts = computed(() => props.preview?.amounts ?? {});

// Units sold, so the summary carries the same figure as the cash register.
const productUnits = computed(() => (props.preview?.items ?? [])
    .reduce((total, item) => total + Number(item.quantity ?? 0), 0));

const hasProducts = computed(() => (props.preview?.items ?? []).length > 0);

// Mixed payments arrive grouped by method: one line per method.
const paymentRows = computed(() => (props.preview?.payments ?? []).map((payment) => ({
    label: payment.label ?? 'Pago',
    value: payment.amount ?? 0,
})));

const secondaryRows = computed(() => {
    const previousDue = Number(amounts.value.previousDue) > 0
        ? [{ label: 'Saldo anterior', value: amounts.value.previousDue }]
        : [];

    if (paymentRows.value.length > 0) {
        return [...previousDue, ...paymentRows.value];
    }

    if (Number(amounts.value.paid) > 0) {
        const method = props.preview?.extra?.payment_method;
        const base = isPayment.value ? 'Abonado' : 'Pagado';

        return [...previousDue, { label: method ? `${base} · ${method}` : base, value: amounts.value.paid }];
    }

    return previousDue;
});

const totalLabel = computed(() => (isPayment.value ? 'Total del documento' : 'Total'));

// The abono payload already arrives formatted (d/m/Y - H:i); the backend
// summary sends an ISO date, which is formatted here.
const formattedDate = computed(() => {
    const value = props.preview?.occurred_at;

    if (!value) {
        return '';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('es-MX', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
});
</script>


<template>
    <!-- Light body of the dialog: the machine sits on top and the sheet rests on it -->
    <div
        class="relative overflow-hidden rounded-3xl border border-gray-200 bg-gray-100 px-4 pb-5 pt-5 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]"
    >
        <!-- Upper housing: matte body with the black lid panel. It is never wider
             than a thermal printer, so the machine keeps its own proportions. -->
        <div class="printer-shell relative z-30 mx-auto w-full max-w-[27rem] rounded-t-2xl p-2">
            <!-- Lid: the dark inset where the machine reports its status -->
            <div class="printer-panel rounded-xl px-3 py-2.5">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 flex-col items-start">
                        <div class="flex min-w-0 items-center gap-2">
                            <span class="relative flex size-2 shrink-0 items-center justify-center">
                                <span
                                    class="absolute size-2 rounded-full opacity-60"
                                    :class="[statusMeta.led, isPrinting ? 'animate-ping' : '']"
                                />
                                <span class="relative size-1.5 rounded-full" :class="statusMeta.led" />
                            </span>
                            <p class="m-0 truncate text-sm font-semibold text-white">
                                {{ context.successTitle }}
                            </p>
                        </div>
                        <span
                            class="mt-1.5 inline-flex items-center rounded-full bg-white/10 px-2 py-0.5 text-3xs font-bold uppercase tracking-widest text-white/70"
                        >
                            {{ statusMeta.label }}
                        </span>
                    </div>

                    <div class="min-w-0 text-right">
                        <p class="m-0 text-3xs font-bold uppercase tracking-widest text-white/40">
                            {{ context.label }}
                        </p>
                        <p class="m-0 truncate text-xl font-bold leading-tight tracking-tight text-white tabular-nums">
                            {{ preview?.folio ?? '—' }}
                        </p>
                    </div>
                </div>

                <!-- Deck: printer name, vents and paper width -->
                <div class="mt-2 flex items-center justify-between gap-2 border-t border-white/5 pt-2">
                    <span class="min-w-0 flex-1 truncate text-3xs font-bold uppercase tracking-[0.2em] text-white/60">
                        {{ printerLabel }}
                    </span>
                    <span class="flex shrink-0 items-center gap-1" aria-hidden="true">
                        <span v-for="vent in 5" :key="vent" class="h-1 w-2.5 rounded-full bg-white/10" />
                    </span>
                    <span
                        class="shrink-0 rounded-md border border-white/15 px-1.5 py-0.5 text-3xs font-bold uppercase tracking-widest text-white/50"
                    >
                        {{ paperWidthLabel }}
                    </span>
                </div>
            </div>

            <!-- Recessed opening: as wide as the roll, so the sheet fills it -->
            <div class="printer-slot mx-auto mt-1.5" :class="paperWidthClass" aria-hidden="true" />
        </div>

        <!-- Lower lip of the body: it sits behind the sheet, so once the paper is
             out nothing of the machine shows under it -->
        <div
            class="printer-apron relative z-20 mx-auto w-full max-w-[27rem]"
            aria-hidden="true"
        />

        <!-- While the summary loads a short strip waits inside the slot -->
        <div
            v-if="loading"
            class="receipt-window relative z-40 mx-auto -mt-7 flex w-full max-w-[27rem] justify-center px-2"
            aria-hidden="true"
        >
            <div
                class="receipt-paper receipt-paper--waiting relative bg-white px-4 pb-3 pt-4 text-neutral-900"
                :class="paperWidthClass"
            >
                <span class="receipt-contact-shadow" />
                <div class="flex items-center justify-center gap-2 py-0.5">
                    <div class="h-1.5 w-16 animate-pulse rounded-full bg-neutral-200" />
                    <div class="h-1.5 w-8 animate-pulse rounded-full bg-neutral-100" />
                </div>
            </div>
        </div>

        <!-- Ticket feeding out of the slot -->
        <div
            v-else
            :key="feedKey"
            class="receipt-window relative z-40 mx-auto -mt-7 flex w-full max-w-[27rem] justify-center px-2"
        >
            <div
                class="receipt-paper receipt-paper--feeding relative bg-white px-4 pb-5 pt-5 text-neutral-900"
                :class="[paperWidthClass, armed ? 'receipt-paper--armed' : '']"
            >
                <!-- The lip keeps the light off the first millimetres of paper -->
                <span class="receipt-contact-shadow" aria-hidden="true" />

                <template v-if="preview">
                    <p class="m-0 truncate text-center text-xs font-bold uppercase tracking-[0.22em] text-neutral-900">
                        {{ preview.business_name ?? 'Mi negocio' }}
                    </p>
                    <p class="m-0 mt-1 text-center text-3xs uppercase tracking-widest text-neutral-600">
                        {{ preview.title ?? context.title }}
                    </p>

                    <div class="my-3 border-t border-dashed border-neutral-300" />

                    <div class="flex items-baseline justify-between gap-2 text-xs text-neutral-600">
                        <span class="min-w-0">{{ preview.folio ? `Folio ${preview.folio}` : 'Sin folio' }}</span>
                        <span class="shrink-0 tabular-nums">{{ formattedDate }}</span>
                    </div>

                    <p v-if="preview.customer?.name" class="m-0 mt-1 truncate text-3xs font-semibold text-neutral-700">
                        {{ preview.customer.name }}
                    </p>

                    <div class="my-3 border-t border-dashed border-neutral-300" />

                    <div class="space-y-1">
                        <div
                            v-if="hasProducts"
                            class="flex items-baseline justify-between gap-2 text-xs text-neutral-600"
                        >
                            <span>Productos</span>
                            <span class="tabular-nums">{{ units(productUnits) }}</span>
                        </div>

                        <div
                            v-for="row in secondaryRows"
                            :key="row.label"
                            class="flex items-baseline justify-between gap-2 text-xs text-neutral-600"
                        >
                            <span class="truncate">{{ row.label }}</span>
                            <span class="shrink-0 tabular-nums">{{ money(row.value) }}</span>
                        </div>
                    </div>


                    <div class="mt-2.5 flex items-end justify-between gap-3 border-t border-neutral-200 pt-2.5">
                        <span class="text-3xs font-bold uppercase tracking-widest text-neutral-500">
                            {{ totalLabel }}
                        </span>
                        <span class="text-3xl font-light leading-none tracking-tight text-neutral-900 tabular-nums">
                            {{ money(amounts.total) }}
                        </span>
                    </div>

                    <div
                        v-if="Number(amounts.change) > 0"
                        class="mt-2.5 flex items-center justify-between gap-2 rounded-xl bg-emerald-50 px-2.5 py-1.5"
                    >
                        <span class="text-3xs font-bold uppercase tracking-widest text-emerald-700">Cambio</span>
                        <span class="text-xs font-bold text-emerald-700 tabular-nums">{{ money(amounts.change) }}</span>
                    </div>

                    <div
                        v-if="Number(amounts.remaining) > 0"
                        class="mt-2.5 flex items-center justify-between gap-2 rounded-xl bg-amber-50 px-2.5 py-1.5"
                    >
                        <span class="text-3xs font-bold uppercase tracking-widest text-amber-700">Restante</span>
                        <span class="text-xs font-bold text-amber-700 tabular-nums">{{ money(amounts.remaining) }}</span>
                    </div>

                    <p
                        v-if="preview.extra?.status_label"
                        class="m-0 mt-3 text-center text-3xs font-bold uppercase tracking-widest text-neutral-500"
                    >
                        {{ preview.extra.status_label }}
                    </p>
                </template>

                <p v-else class="m-0 py-6 text-center text-xs leading-relaxed text-neutral-600">
                    {{ error ?? 'No hay datos para mostrar.' }}
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* --- Printer illustration ------------------------------------------------- */
/*
 * Matte graphite body. The top corners follow the dialog radius and the bottom
 * edge closes on the lower lip, so the sheet leaves an opening instead of
 * appearing from under the housing.
 */
.printer-shell {
    background: linear-gradient(180deg, #474747 0%, #3a3a3a 55%, #333333 100%);
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.16),
        inset 0 -1px 0 rgba(0, 0, 0, 0.45),
        0 10px 18px -14px rgba(0, 0, 0, 0.7);
}

/* Lid: the black inset of the machine, where the status is reported. */
.printer-panel {
    background: linear-gradient(180deg, #1b1b1b 0%, #141414 100%);
    box-shadow:
        inset 0 2px 6px rgba(0, 0, 0, 0.85),
        inset 0 -1px 0 rgba(255, 255, 255, 0.06);
}

/* Recessed opening: thin black gap right above the lower lip. */
.printer-slot {
    height: 10px;
    border-radius: 999px;
    background: linear-gradient(180deg, #000000 0%, #0a0a0a 65%, #232323 100%);
    /* The lower lip catches the light, so the opening reads in both themes. */
    box-shadow:
        inset 0 3px 6px rgba(0, 0, 0, 0.95),
        inset 0 -1px 0 rgba(255, 255, 255, 0.12);
}

/* Lower lip of the body: the sheet slides out from behind it, so the paper
 * looks like it is escaping a closed machine and not the housing edge. */
.printer-apron {
    height: 16px;
    background: linear-gradient(180deg, #3a3a3a 0%, #333333 60%, #2b2b2b 100%);
    /* The shadow spills onto the paper: that is the lip hiding the sheet. */
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.1),
        0 6px 8px -4px rgba(0, 0, 0, 0.5);
    border-bottom-left-radius: 16px;
    border-bottom-right-radius: 16px;
}

/* --- Paper ---------------------------------------------------------------- */
/* The sheet rests on the body of the dialog instead of floating flat on it. */
.receipt-paper {
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.14),
        0 6px 12px -8px rgba(0, 0, 0, 0.35),
        0 16px 28px -20px rgba(0, 0, 0, 0.45);
}

/* The strip waiting for the summary barely peeks out of the slot. */
.receipt-paper--waiting {
    box-shadow: 0 8px 16px -16px rgba(0, 0, 0, 0.5);
}

/* Window that hides the part of the sheet still inside the machine: only the
 * paper moves inside it, so the dialog behind never repaints or blinks. */
.receipt-window {
    overflow: hidden;
    /* Room for the torn edge and for the whole drop shadow of the sheet, which
       would otherwise be cut by the clipping edge. */
    padding-bottom: 26px;
}

/*
 * Ambient occlusion: the lip of the slot blocks the light, so the first
 * millimetres of paper that just came out are darker than the rest.
 */
.receipt-contact-shadow {
    position: absolute;
    inset-inline: 0;
    top: 0;
    height: 18px;
    pointer-events: none;
    background: linear-gradient(
        180deg,
        rgba(0, 0, 0, 0.32) 0%,
        rgba(0, 0, 0, 0.12) 42%,
        rgba(0, 0, 0, 0) 100%
    );
}

/* Torn bottom edge: one white tooth repeated across the width. */
.receipt-paper::after {
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    bottom: -7px;
    height: 8px;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M0 0h12L6 8z' fill='%23ffffff'/%3E%3C/svg%3E");
    background-repeat: repeat-x;
    background-size: 12px 8px;
    /* Micro shadow under the blade cut: the paper reads as freshly torn. */
    filter: drop-shadow(0 2px 1px rgba(0, 0, 0, 0.16));
}

/**
 * Stepper motor feed: the sheet leaves the slot in ticks (steps) with two short
 * pauses, the way a thermal printer pushes paper while it fills its buffer, and
 * stops dead when the tear line reaches the blade. Only the sheet moves inside
 * the clipping window, so the dialog background is never touched or repainted.
 *
 * The animation waits paused until the dialog is on screen (receipt-paper--armed),
 * so the window never shows the sheet half fed while it is still painting.
 */
.receipt-paper--feeding {
    animation: receipt-feed 1300ms 100ms both;
    animation-play-state: paused;
    will-change: transform;
}

.receipt-paper--feeding.receipt-paper--armed {
    animation-play-state: running;
}

@keyframes receipt-feed {
    /* Head of the ticket leaves the slot */
    0% {
        transform: translate3d(0, -100%, 0);
        animation-timing-function: steps(3, end);
    }

    28% {
        transform: translate3d(0, -64%, 0);
        animation-timing-function: steps(3, end);
    }

    /* Brief pause: the print head is waiting for the data buffer */
    34% {
        transform: translate3d(0, -64%, 0);
        animation-timing-function: steps(3, end);
    }

    66% {
        transform: translate3d(0, -26%, 0);
        animation-timing-function: steps(3, end);
    }

    /* Second tick pause before the last push */
    72% {
        transform: translate3d(0, -26%, 0);
        animation-timing-function: steps(3, end);
    }

    /* Last stretch and stop at the tear line */
    94%,
    100% {
        transform: translate3d(0, 0, 0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .receipt-paper--feeding {
        animation: none;
    }
}
</style>

