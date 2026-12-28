<script setup>
import { computed, ref, watch } from 'vue';
import {
    VOICE_ROW_ADDED,
    VOICE_ROW_DISMISSED,
    VOICE_ROW_RESOLVED,
    addableVoiceRows,
    rowQuantityFloor,
    rowVariant,
    variantLabel,
} from '@/Support/voice/voiceReview.js';

/**
 * Confirmation panel of the voice product entry.
 *
 * Shows what the microphone heard, the product each line resolved to and, for
 * the ambiguous lines, the options of the deterministic matcher. A product sold
 * in combinations lists its variants inside the row itself, so picking one never
 * leaves the panel. The dictation carries no amount: every row starts at one and
 * the cashier sets the quantity of the line right at its head. The list grows
 * while the session listens (a confident line lands ready to add, without any
 * click), newest on top, so the panel is the single place where a bad dictation
 * can be fixed and the single button that sends the whole list to the cart.
 */
const props = defineProps({
    visible: { type: Boolean, default: false },
    // Whether this browser can dictate at all (Web Speech API).
    supported: { type: Boolean, default: true },
    listening: { type: Boolean, default: false },
    resolving: { type: Boolean, default: false },
    interim: { type: String, default: '' },
    transcript: { type: String, default: '' },
    rows: { type: Array, default: () => [] },
    errorMessage: { type: String, default: '' },
});

const emit = defineEmits([
    'update:visible',
    'start',
    'stop',
    'confirm',
    'choose',
    'reopen',
    'choose-variant',
    'quantity',
    'dismiss',
]);

const isOpen = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

const money = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

const formatMoney = (value) => money.format(Number(value) || 0);

const productOf = (row) => (row.status === VOICE_ROW_RESOLVED ? row.chosenProduct : row.product);

// The dictation names the product only, so the cashier sets the amount in the
// row: whole pieces for the rest of the catalog, thousandths for a product sold
// in bulk — the very floor and step the cart applies when the line reaches it.
const isBulk = (row) => Boolean(productOf(row)?.is_bulk);
const unitOf = (row) => productOf(row)?.measure_unit || 'pieza';
const minQuantityOf = (row) => rowQuantityFloor(row);
const stepOf = (row) => (isBulk(row) ? 0.25 : 1);
const fractionDigitsOf = (row) => (isBulk(row) ? 3 : 0);

// A row resolved with a variant shows the combination, not the plain product:
// its own photo, its own price and its own SKU suffix.
const imageOf = (row) => rowVariant(row)?.image_url || productOf(row)?.image;
const priceOf = (row) => rowVariant(row)?.price ?? productOf(row)?.price;
const skuOf = (row) => {
    const variant = rowVariant(row);

    return variant ? `${productOf(row)?.sku ?? ''}-${variant.sku_suffix ?? ''}` : (productOf(row)?.sku ?? '');
};

const isAdded = (row) => row.status === VOICE_ROW_ADDED;
const isDismissed = (row) => row.status === VOICE_ROW_DISMISSED;
const isResolved = (row) => row.status === VOICE_ROW_RESOLVED;
const isTerminal = (row) => isAdded(row) || isDismissed(row);

// New lines land on top, so the list follows them: the cashier always sees the
// last thing the microphone heard, however long the list already is. A row that
// only changes its state (picked, dismissed, added) keeps the scroll position.
const listRef = ref(null);
let topSignature = '';

const signatureOf = (rows) => (
    rows.length ? `${rows.length}|${rows[0].key}|${rows[0].texto}` : ''
);

watch(() => props.rows, (rows) => {
    const signature = signatureOf(rows);

    if (signature === topSignature) {
        return;
    }

    topSignature = signature;
    listRef.value?.scrollTo({ top: 0, behavior: 'smooth' });
});

/** Lines the confirm button would add right now. */
const addableCount = computed(() => addableVoiceRows(props.rows).length);

const confirmLabel = computed(() => (
    addableCount.value === 1
        ? 'Agregar 1 producto al carrito'
        : `Agregar ${addableCount.value} productos al carrito`
));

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
                    <h3 class="m-0 truncate text-lg font-semibold text-gray-800 dark:text-white">Lista del dictado</h3>
                </div>
            </div>
        </template>

        <div class="space-y-4">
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
                        {{ interim || 'Di el nombre del producto…' }}
                    </p>
                </div>
                <Button label="Pausar" icon="pi pi-pause" severity="secondary" size="small" @click="emit('stop')"
                    class="!rounded-full" />
            </div>

            <!-- Matching against the catalog -->
            <div v-else-if="resolving"
                class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <i class="pi pi-spin pi-spinner !text-base text-primary-500" aria-hidden="true"></i>
                <p class="m-0 text-sm text-gray-600 dark:text-gray-400">Buscando los productos en tu catálogo…</p>
            </div>

            <!-- Microphone closed on purpose: the list stays for later -->
            <div v-else
                class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <div class="flex min-w-0 items-center gap-3">
                    <i class="pi pi-microphone !text-base text-gray-400" aria-hidden="true"></i>
                    <p class="m-0 text-sm text-gray-600 dark:text-gray-400">
                        {{ supported
                            ? 'Dictado en pausa. Reanúdalo para seguir agregando productos a la lista.'
                            : 'El dictado no está disponible en este navegador.' }}
                    </p>
                </div>
                <Button v-if="supported" label="Reanudar dictado" icon="pi pi-microphone" size="small"
                    @click="emit('start')" class="!rounded-full shrink-0" />
            </div>

            <Message v-if="errorMessage" severity="error" variant="simple" size="small">{{ errorMessage }}</Message>

            <!-- What the microphone heard -->
            <div v-if="transcript && !listening"
                class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <i class="pi pi-volume-up !text-sm text-gray-400" aria-hidden="true"></i>
                <p class="m-0 min-w-0 truncate text-sm text-gray-600 dark:text-gray-400">{{ transcript }}</p>
            </div>

            <!-- One row per dicted product -->
            <ul v-if="rows.length" ref="listRef" class="m-0 max-h-[50vh] list-none space-y-3 overflow-y-auto p-0">
                <li v-for="row in rows" :key="row.key"
                    class="rounded-2xl border border-gray-200 p-4 transition-colors dark:border-[#3a3a3a]"
                    :class="isTerminal(row) ? 'opacity-70 bg-gray-50 dark:bg-[#1a1a1a]' : 'bg-white dark:bg-[#1a1a1a]'">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <!-- Amount of the line: the dictation never brings one -->
                            <div v-if="productOf(row)" class="flex shrink-0 items-center gap-1.5">
                                <InputNumber :model-value="row.cantidad" showButtons buttonLayout="horizontal"
                                    :min="minQuantityOf(row)" :step="stepOf(row)"
                                    :max-fraction-digits="fractionDigitsOf(row)"
                                    :disabled="isTerminal(row)"
                                    increment-icon="pi pi-plus !text-2xs" decrement-icon="pi pi-minus !text-2xs"
                                    @update:model-value="(value) => emit('quantity', { row, quantity: value })"
                                    :pt="{
                                        root: { class: 'h-8 max-w-[6.5rem] shrink-0' },
                                        input: { root: { class: 'min-w-0 !w-11 !h-8 !p-0 !text-center !text-xs !font-bold tabular-nums', 'aria-label': 'Cantidad' } },
                                        incrementButton: { class: '!w-7 !h-8 !px-0 transition-colors' },
                                        decrementButton: { class: '!w-7 !h-8 !px-0 transition-colors' },
                                    }" />
                                <span v-if="isBulk(row)"
                                    class="text-2xs font-bold uppercase tracking-widest text-gray-500">
                                    {{ unitOf(row) }}
                                </span>
                            </div>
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

                    <!-- Ready (automatic match, picked option or picked variant) -->
                    <div v-if="(row.status === 'auto' || isResolved(row)) && productOf(row)"
                        class="mt-3 flex items-center gap-3">
                        <img :src="imageOf(row)" :alt="productOf(row).name"
                            class="h-10 w-10 shrink-0 rounded-xl border border-gray-200 bg-white object-cover dark:border-[#3a3a3a]">
                        <div class="min-w-0 flex-grow">
                            <p class="m-0 truncate text-sm text-gray-900 dark:text-white">{{ productOf(row).name }}</p>
                            <p v-if="rowVariant(row)"
                                class="m-0 truncate text-2xs uppercase tracking-widest font-bold text-accent-blue-strong">
                                {{ variantLabel(rowVariant(row)) }}
                            </p>
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                {{ formatMoney(priceOf(row)) }} · {{ skuOf(row) }}
                            </p>
                        </div>
                        <Tag :value="isResolved(row) ? 'Elegido' : 'Listo'"
                            :severity="isResolved(row) ? 'info' : 'success'" class="!text-2xs shrink-0" />
                        <Button v-if="isResolved(row)" label="Cambiar" icon="pi pi-refresh" size="small"
                            severity="secondary" text @click="emit('reopen', row)"
                            v-tooltip.bottom="rowVariant(row) ? 'Elegir otra variante' : 'Elegir otro producto'"
                            class="!rounded-full shrink-0 !text-2xs !font-bold !uppercase !tracking-widest" />
                    </div>

                    <!-- Product sold by variants: every combination is offered right here -->
                    <div v-else-if="row.requiresVariant && row.product" class="mt-3 space-y-2">
                        <div class="flex items-center gap-3">
                            <img :src="row.product.image" :alt="row.product.name"
                                class="h-9 w-9 shrink-0 rounded-xl border border-gray-200 bg-white object-cover dark:border-[#3a3a3a]">
                            <div class="min-w-0 flex-grow">
                                <p class="m-0 truncate text-sm text-gray-900 dark:text-white">{{ row.product.name }}</p>
                                <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                    Elige la variante
                                </p>
                            </div>
                        </div>

                        <div class="grid max-h-56 grid-cols-1 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                            <Button v-for="variant in row.product.variant_combinations" :key="variant.id"
                                type="button" severity="secondary" outlined
                                @click="emit('choose-variant', { row, variant })"
                                class="!w-full !justify-start !rounded-2xl !px-3 !py-2">
                                <div class="flex w-full items-center gap-3 text-left">
                                    <img :src="variant.image_url || row.product.image" :alt="variantLabel(variant)"
                                        class="h-9 w-9 shrink-0 rounded-xl border border-gray-200 bg-white object-cover dark:border-[#3a3a3a]">
                                    <div class="min-w-0 flex-grow">
                                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-white">
                                            {{ variantLabel(variant) }}
                                        </span>
                                        <span class="block text-2xs uppercase tracking-widest font-bold text-gray-500">
                                            {{ formatMoney(variant.price) }}
                                        </span>
                                    </div>
                                </div>
                            </Button>
                        </div>

                        <Button label="Descartar" icon="pi pi-times" size="small" severity="secondary" text
                            @click="emit('dismiss', row)" class="!rounded-full" />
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
                <Button :label="confirmLabel" icon="pi pi-shopping-cart" :disabled="addableCount === 0"
                    :loading="resolving" @click="emit('confirm')" class="!rounded-full" />
            </div>
        </template>
    </Dialog>
</template>
