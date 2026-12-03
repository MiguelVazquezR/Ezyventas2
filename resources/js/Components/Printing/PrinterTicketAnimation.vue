<script setup>
import { computed } from 'vue';

const props = defineProps({
    preview: { type: Object, default: null },
    context: { type: Object, required: true },
    status: { type: String, default: 'idle' },
    loading: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const STATUS_META = {
    idle: { label: 'Listo', led: 'bg-gray-400', text: 'text-gray-500 dark:text-gray-400' },
    printing: { label: 'Imprimiendo…', led: 'bg-amber-400', text: 'text-amber-600 dark:text-amber-300' },
    printed: { label: 'Impreso', led: 'bg-emerald-400', text: 'text-emerald-600 dark:text-emerald-300' },
    error: { label: 'Error', led: 'bg-rose-500', text: 'text-rose-600 dark:text-rose-300' },
};

const statusMeta = computed(() => STATUS_META[props.status] ?? STATUS_META.idle);
const isActive = computed(() => props.status === 'printing');

const money = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value ?? 0));

const visibleItems = computed(() => (props.preview?.items ?? []).slice(0, 3));
const hiddenItems = computed(() => Math.max(0, (props.preview?.items?.length ?? 0) - visibleItems.value.length));

const isPayment = computed(() => ['abono', 'order_payment'].includes(props.preview?.kind));

const amountRows = computed(() => {
    const amounts = props.preview?.amounts ?? {};
    const rows = [];

    if (Number(amounts.previousDue) > 0) {
        rows.push({ label: 'Saldo anterior', value: amounts.previousDue });
    }

    rows.push({ label: 'Total', value: amounts.total ?? 0, strong: true });

    if (Number(amounts.paid) > 0) {
        rows.push({ label: isPayment.value ? 'Abonado' : 'Pagado', value: amounts.paid });
    }

    if (Number(amounts.change) > 0) {
        rows.push({ label: 'Cambio', value: amounts.change });
    }

    if (Number(amounts.remaining) > 0) {
        rows.push({ label: 'Restante', value: amounts.remaining });
    }

    return rows;
});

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
    <div
        class="relative overflow-hidden rounded-3xl border border-gray-100 bg-gray-50 px-4 pb-4 pt-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]"
    >
        <div class="mb-3 flex items-center justify-between gap-2">
            <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                {{ context.eyebrow }}
            </p>
            <span
                class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-2xs font-semibold dark:bg-[#232323]"
                :class="statusMeta.text"
            >
                <span
                    class="size-1.5 rounded-full"
                    :class="[statusMeta.led, isActive ? 'animate-pulse' : '']"
                />
                {{ statusMeta.label }}
            </span>
        </div>

        <!-- Ticket coming out of the printer -->
        <div
            class="ticket-sheet relative z-10 mx-auto w-full max-w-[19rem] rounded-t-lg rounded-b-sm bg-white px-4 pb-4 pt-3 font-mono text-gray-700 shadow-[0_16px_30px_-22px_rgba(0,0,0,0.55)]"
        >
            <div v-if="loading" class="space-y-2 py-4" aria-hidden="true">
                <div class="mx-auto h-2 w-24 rounded-full bg-gray-200" />
                <div class="mx-auto h-1.5 w-16 rounded-full bg-gray-100" />
                <div class="mt-4 h-1.5 w-full rounded-full bg-gray-100" />
                <div class="h-1.5 w-4/5 rounded-full bg-gray-100" />
                <div class="h-1.5 w-2/3 rounded-full bg-gray-100" />
            </div>

            <template v-else-if="preview">
                <p class="m-0 truncate text-center text-2xs font-bold uppercase tracking-[0.2em] text-gray-900">
                    {{ preview.business_name ?? 'Mi negocio' }}
                </p>
                <p class="m-0 mt-0.5 text-center text-3xs uppercase tracking-widest text-gray-400">
                    {{ preview.title ?? context.title }}
                </p>

                <div class="my-2 border-t border-dashed border-gray-300" />

                <div class="flex items-center justify-between gap-2 text-2xs text-gray-500">
                    <span class="truncate">{{ preview.folio ? `Folio ${preview.folio}` : 'Sin folio' }}</span>
                    <span class="shrink-0">{{ formattedDate }}</span>
                </div>

                <p v-if="preview.customer?.name" class="m-0 mt-1 truncate text-2xs text-gray-600">
                    {{ preview.customer.name }}
                </p>

                <template v-if="visibleItems.length">
                    <div class="my-2 border-t border-dashed border-gray-300" />
                    <ul class="m-0 list-none space-y-1 p-0">
                        <li
                            v-for="(item, index) in visibleItems"
                            :key="index"
                            class="flex items-baseline justify-between gap-2 text-2xs"
                        >
                            <span class="truncate">{{ item.quantity }}× {{ item.description }}</span>
                            <span class="shrink-0">{{ money(item.line_total) }}</span>
                        </li>
                    </ul>
                    <p v-if="hiddenItems > 0" class="m-0 mt-1 text-3xs text-gray-400">
                        y {{ hiddenItems }} más
                    </p>
                </template>

                <div class="my-2 border-t border-dashed border-gray-300" />

                <div class="space-y-0.5">
                    <div
                        v-for="row in amountRows"
                        :key="row.label"
                        class="flex items-baseline justify-between gap-2"
                        :class="row.strong ? 'text-gray-900' : 'text-gray-500'"
                    >
                        <span class="text-2xs uppercase tracking-wider">{{ row.label }}</span>
                        <span :class="row.strong ? 'text-sm font-semibold' : 'text-xs'">
                            {{ money(row.value) }}
                        </span>
                    </div>
                </div>

                <p
                    v-if="preview.extra?.payment_method"
                    class="m-0 mt-2 truncate text-3xs text-gray-400"
                >
                    {{ preview.extra.payment_method }}
                </p>
                <p
                    v-if="preview.extra?.status_label"
                    class="m-0 mt-1 text-center text-3xs uppercase tracking-widest text-gray-400"
                >
                    {{ preview.extra.status_label }}
                </p>
            </template>

            <p v-else class="m-0 py-6 text-center text-xs leading-relaxed text-gray-400">
                {{ error ?? 'No hay datos para mostrar.' }}
            </p>
        </div>

        <!-- Printer body -->
        <div class="relative z-20 mx-auto -mt-1 w-full max-w-[21rem]">
            <div class="rounded-2xl bg-gradient-to-b from-[#4b4b4b] to-[#292929] px-4 pb-3 pt-2.5">
                <div class="mx-auto mb-2 h-1.5 w-full rounded-full bg-black/60" aria-hidden="true" />
                <div class="flex items-center justify-between">
                    <span class="text-3xs font-bold uppercase tracking-widest text-white/35">Ezy print</span>
                    <span class="flex items-center gap-1.5 text-3xs font-bold uppercase tracking-widest text-white/45">
                        <span
                            class="size-1.5 rounded-full"
                            :class="[statusMeta.led, isActive ? 'animate-pulse' : '']"
                        />
                        {{ statusMeta.label }}
                    </span>
                </div>
            </div>
            <div class="mx-auto flex w-4/5 justify-between px-3" aria-hidden="true">
                <span class="h-1.5 w-8 rounded-b-lg bg-black/30 dark:bg-black/60" />
                <span class="h-1.5 w-8 rounded-b-lg bg-black/30 dark:bg-black/60" />
            </div>
        </div>
    </div>
</template>

<style scoped>
/* The ticket feeds out of the slot once, when the modal opens. */
.ticket-sheet {
    animation: ticket-feed 900ms cubic-bezier(0.22, 1, 0.36, 1) both;
    transform-origin: top center;
}

@keyframes ticket-feed {
    from {
        opacity: 0;
        transform: translateY(45%) scaleY(0.96);
    }

    to {
        opacity: 1;
        transform: translateY(0) scaleY(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .ticket-sheet {
        animation: none;
    }
}
</style>
