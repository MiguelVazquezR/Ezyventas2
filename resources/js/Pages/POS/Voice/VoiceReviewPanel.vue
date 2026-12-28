<script setup>
import { computed } from 'vue';
import { VOICE_ROW_ADDED, VOICE_ROW_DISMISSED, VOICE_ROW_RESOLVED } from '@/Support/voice/voiceReview.js';

/**
 * Confirmation panel of the voice product entry.
 *
 * Shows what the microphone heard, the product each line resolved to and, for
 * the ambiguous lines, the options of the deterministic matcher. Nothing reaches
 * the cart until the cashier confirms, so the panel is the single place where a
 * bad dictation can be fixed.
 */
const props = defineProps({
    visible: { type: Boolean, default: false },
    // Business preference: off by default, the panel is where it is turned on.
    enabled: { type: Boolean, default: false },
    // Whether this browser can dictate at all (Web Speech API).
    supported: { type: Boolean, default: true },
    listening: { type: Boolean, default: false },
    resolving: { type: Boolean, default: false },
    savingPreference: { type: Boolean, default: false },
    interim: { type: String, default: '' },
    transcript: { type: String, default: '' },
    rows: { type: Array, default: () => [] },
    errorMessage: { type: String, default: '' },
});

const emit = defineEmits([
    'update:visible',
    'start',
    'stop',
    'retry',
    'confirm',
    'choose',
    'reopen',
    'choose-variant',
    'dismiss',
    'enable',
    'disable',
]);

const isOpen = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

const money = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
const quantityFormat = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 3 });

const formatMoney = (value) => money.format(Number(value) || 0);

const quantityLabel = (row) => {
    const quantity = quantityFormat.format(Number(row.cantidad) || 0);

    return row.unidad ? `${quantity} ${row.unidad}` : quantity;
};

const productOf = (row) => (row.status === VOICE_ROW_RESOLVED ? row.chosenProduct : row.product);

const isAdded = (row) => row.status === VOICE_ROW_ADDED;
const isDismissed = (row) => row.status === VOICE_ROW_DISMISSED;
const isResolved = (row) => row.status === VOICE_ROW_RESOLVED;
const isTerminal = (row) => isAdded(row) || isDismissed(row);

/** Lines the confirm button would add right now. */
const addableCount = computed(() => props.rows.filter((row) => (
    (row.status === 'auto' || row.status === VOICE_ROW_RESOLVED) && productOf(row) !== null
)).length);

const confirmLabel = computed(() => (
    addableCount.value === 1
        ? 'Agregar 1 producto al carrito'
        : `Agregar ${addableCount.value} productos al carrito`
));

/** Whether the panel has anything to show besides the idle hint. */
const hasActivity = computed(() => props.listening
    || props.resolving
    || props.rows.length > 0
    || props.interim !== ''
    || props.errorMessage !== '');

const confidenceLabel = (confidence) => `${Math.round((Number(confidence) || 0) * 100)}%`;
</script>

<template>
    <Dialog v-model:visible="isOpen" modal :style="{ width: '640px', maxWidth: '96vw' }" :draggable="false"
        :pt="{
            header: { class: '!px-6 !pt-6 !pb-2' },
            content: { class: '!px-6 !pt-2 !pb-6' },
        }">
        <template #header>
            <div class="flex min-w-0 items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-primary-500/10 text-primary-500">
                    <i class="pi pi-microphone !text-lg" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Dictado por voz</p>
                    <h3 class="m-0 truncate text-lg font-semibold text-gray-800 dark:text-white">Confirma los productos</h3>
                </div>
            </div>
        </template>

        <!-- Feature off: the panel is the switch of the business -->
        <div v-if="!enabled" class="flex flex-col items-center gap-4 py-6 text-center">
            <div class="flex h-14 w-14 items-center justify-center rounded-full border border-gray-200 bg-gray-50 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <i class="pi pi-microphone !text-xl text-gray-400" aria-hidden="true"></i>
            </div>
            <div>
                <p class="m-0 text-base font-medium text-gray-900 dark:text-white">El dictado por voz está desactivado</p>
                <p class="m-0 mt-1 max-w-sm text-sm text-gray-500 dark:text-gray-400">
                    Actívalo para agregar productos al carrito hablando. El micrófono escucha en español de México
                    y tú confirmas cada producto antes de que llegue a la venta.
                </p>
            </div>
            <Button label="Activar dictado por voz" icon="pi pi-microphone" :loading="savingPreference"
                @click="emit('enable')" class="!rounded-full" />
        </div>

        <div v-else class="space-y-4">
            <Message v-if="!supported" severity="error" variant="simple" size="small">
                Este navegador no permite dictar por voz. Usa Chrome o Edge en una computadora o en Android.
            </Message>

            <!-- Microphone open -->
            <div v-if="listening"
                class="flex items-start gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-red-500 animate-pulse" aria-hidden="true"></span>
                <div class="min-w-0 flex-grow">
                    <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Escuchando</p>
                    <p class="m-0 text-sm text-gray-900 dark:text-white">
                        {{ interim || 'Di los productos y su cantidad…' }}
                    </p>
                </div>
                <Button label="Detener" icon="pi pi-stop" severity="secondary" size="small" @click="emit('stop')"
                    class="!rounded-full" />
            </div>

            <!-- Matching against the catalog -->
            <div v-else-if="resolving"
                class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <i class="pi pi-spin pi-spinner !text-base text-primary-500" aria-hidden="true"></i>
                <p class="m-0 text-sm text-gray-600 dark:text-gray-400">Buscando los productos en tu catálogo…</p>
            </div>

            <Message v-if="errorMessage" severity="error" variant="simple" size="small">{{ errorMessage }}</Message>

            <!-- What the microphone heard -->
            <div v-if="transcript && !listening"
                class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <i class="pi pi-volume-up !text-sm text-gray-400" aria-hidden="true"></i>
                <p class="m-0 min-w-0 truncate text-sm text-gray-600 dark:text-gray-400">{{ transcript }}</p>
            </div>

            <p v-if="!hasActivity" class="m-0 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                Toca «Volver a dictar» y di los productos con su cantidad. Por ejemplo:
                «dos cocas de 600 y un kilo de jitomate».
            </p>

            <!-- One row per dicted product -->
            <ul v-if="rows.length" class="m-0 max-h-[50vh] list-none space-y-3 overflow-y-auto p-0">
                <li v-for="row in rows" :key="row.key"
                    class="rounded-2xl border border-gray-200 p-4 transition-colors dark:border-[#3a3a3a]"
                    :class="isTerminal(row) ? 'opacity-70 bg-gray-50 dark:bg-[#1a1a1a]' : 'bg-white dark:bg-[#1a1a1a]'">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                {{ quantityLabel(row) }}
                            </p>
                            <p class="m-0 truncate text-sm font-medium text-gray-900 dark:text-white">{{ row.texto }}</p>
                        </div>
                        <span v-if="isAdded(row)"
                            class="flex shrink-0 items-center gap-1 text-2xs font-bold uppercase tracking-widest text-accent-green-strong">
                            <i class="pi pi-check !text-xs" aria-hidden="true"></i> Agregado
                        </span>
                        <span v-else-if="isDismissed(row)"
                            class="flex shrink-0 items-center gap-1 text-2xs font-bold uppercase tracking-widest text-gray-500">
                            <i class="pi pi-times !text-xs" aria-hidden="true"></i> Descartado
                        </span>
                    </div>

                    <!-- Ready (automatic match or option already chosen) -->
                    <div v-if="(row.status === 'auto' || isResolved(row)) && productOf(row)"
                        class="mt-3 flex items-center gap-3">
                        <img :src="productOf(row).image" :alt="productOf(row).name"
                            class="h-10 w-10 shrink-0 rounded-xl border border-gray-200 bg-white object-cover dark:border-[#3a3a3a]">
                        <div class="min-w-0 flex-grow">
                            <p class="m-0 truncate text-sm text-gray-900 dark:text-white">{{ productOf(row).name }}</p>
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                {{ formatMoney(productOf(row).price) }} · {{ productOf(row).sku }}
                            </p>
                        </div>
                        <Tag :value="isResolved(row) ? 'Elegido' : 'Listo'"
                            :severity="isResolved(row) ? 'info' : 'success'" class="!text-2xs shrink-0" />
                        <Button v-if="isResolved(row)" label="Cambiar" icon="pi pi-refresh" size="small"
                            severity="secondary" text @click="emit('reopen', row)" v-tooltip.bottom="'Elegir otro producto'"
                            class="!rounded-full shrink-0 !text-2xs !font-bold !uppercase !tracking-widest" />
                    </div>

                    <!-- Product sold by variants: the product sheet picks it -->
                    <div v-else-if="row.requiresVariant && row.product"
                        class="mt-3 flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-grow">
                            <p class="m-0 truncate text-sm text-gray-900 dark:text-white">{{ row.product.name }}</p>
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                Se vende por variantes
                            </p>
                        </div>
                        <Button label="Elegir variante" icon="pi pi-th-large" size="small"
                            @click="emit('choose-variant', row)" class="!rounded-full shrink-0" />
                    </div>

                    <!-- Ambiguous: up to three candidates of the matcher -->
                    <div v-else-if="row.status === 'review' && row.options.length" class="mt-3 space-y-2">
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">¿Cuál de estos?</p>
                        <Button v-for="option in row.options" :key="option.product.id" type="button"
                            severity="secondary" outlined
                            @click="emit('choose', { row, product: option.product })"
                            class="!w-full !justify-start !rounded-2xl !px-3 !py-2">
                            <div class="flex w-full items-center gap-3 text-left">
                                <img :src="option.product.image" :alt="option.product.name"
                                    class="h-9 w-9 shrink-0 rounded-xl border border-gray-200 bg-white object-cover dark:border-[#3a3a3a]">
                                <div class="min-w-0 flex-grow">
                                    <span class="block truncate text-sm font-medium text-gray-900 dark:text-white">
                                        {{ option.product.name }}
                                    </span>
                                    <span class="block text-2xs uppercase tracking-widest font-bold text-gray-500">
                                        {{ formatMoney(option.product.price) }} · {{ confidenceLabel(option.confidence) }}
                                    </span>
                                </div>
                                <i class="pi pi-angle-right !text-sm text-gray-400" aria-hidden="true"></i>
                            </div>
                        </Button>
                        <Button label="Descartar" icon="pi pi-times" size="small" severity="secondary" text
                            @click="emit('dismiss', row)" class="!rounded-full" />
                    </div>

                    <!-- Nothing close in the catalog -->
                    <div v-else-if="row.status === 'missing'" class="mt-3 flex items-center justify-between gap-3">
                        <p class="m-0 text-sm text-gray-600 dark:text-gray-400">
                            No se encontró un producto parecido en tu catálogo.
                        </p>
                        <Button label="Descartar" icon="pi pi-times" size="small" severity="secondary" text
                            @click="emit('dismiss', row)" class="!rounded-full shrink-0" />
                    </div>
                </li>
            </ul>
        </div>

        <template #footer>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <Button v-if="enabled" label="Desactivar" icon="pi pi-power-off" severity="secondary" text size="small"
                    :loading="savingPreference" @click="emit('disable')"
                    class="!mr-auto !rounded-full !text-2xs !font-bold !uppercase !tracking-widest" />

                <Button v-if="enabled && rows.length" label="Volver a dictar" icon="pi pi-microphone" severity="secondary"
                    text :disabled="listening || resolving" @click="emit('retry')" class="!rounded-full" />

                <Button v-if="enabled" :label="confirmLabel" icon="pi pi-shopping-cart" :disabled="addableCount === 0"
                    :loading="resolving" @click="emit('confirm')" class="!rounded-full" />

                <Button v-else label="Cerrar" severity="secondary" @click="isOpen = false" class="!rounded-full" />
            </div>
        </template>
    </Dialog>
</template>
