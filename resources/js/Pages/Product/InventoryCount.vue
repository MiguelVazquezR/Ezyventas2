<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';
import ProductTour from '@/Components/Onboarding/ProductTour.vue';
import { inputPt } from '@/Components/Tables/pt';
import { hasSeenInventoryCountTour, markInventoryCountTourSeen } from '@/Composables/inventoryCountTour';
import { useConfirm } from 'primevue/useconfirm';

defineProps({
    branchName: { type: String, default: '' },
});

const confirm = useConfirm();

const searchQuery = ref('');
const searchResults = ref([]);
const isSearching = ref(false);
const notFoundQuery = ref('');
const isScannerVisible = ref(false);

// Products added to the sheet. A null quantity means "not counted yet", so a
// product can be opened without forcing a zero into its stock on save.
const entries = ref([]);

// Quick capture dialog: the product just added opens with its quantity field
// focused, so scanning and typing the count is a single round trip.
const isCountDialogVisible = ref(false);
const countDialogTarget = ref(null);
const autofocusVariantId = ref(null);

// --- Guided tour of the count (four short steps: what it is for and how to use it) ---
// It opens by itself the first time the merchant lands here and can be replayed
// from the button above the sheet, so the section never has to be discovered.
const isTourVisible = ref(false);

const tourSteps = [
    {
        target: '[data-tour="inventory-count-intro"]',
        icon: 'pi pi-clipboard',
        title: 'Para qué sirve',
        description: 'Compara lo que hay en tu sucursal contra lo que dice el sistema y corrige la diferencia al guardar.',
    },
    {
        target: '[data-tour="inventory-count-search"]',
        icon: 'pi pi-search',
        title: 'Escanea o busca',
        description: 'Escanea el código, usa la cámara o busca por nombre. Cada producto que agregues abre su captura de cantidad.',
    },
    {
        target: '[data-tour="inventory-count-list"]',
        icon: 'pi pi-calculator',
        title: 'Captura y compara',
        description: 'Escribe lo que contaste: la diferencia contra el sistema aparece al instante, por producto o por variante.',
    },
    {
        target: '[data-tour="inventory-count-save"]',
        icon: 'pi pi-check-circle',
        title: 'Guarda el conteo',
        description: 'Con todo contado, guarda y el stock de la sucursal queda con tus cantidades.',
        placement: 'bottom',
    },
];

const startTour = () => {
    isTourVisible.value = true;
};

/** Walking or skipping the tour marks it as seen: it only opens by itself once. */
const closeTour = () => {
    markInventoryCountTourSeen();

    if (!isCountDialogVisible.value) {
        focusSearch();
    }
};

onMounted(() => {
    if (hasSeenInventoryCountTour()) return;

    nextTick(() => {
        isTourVisible.value = true;
    });
});

const entryImage = (entry) => entry.image
    || (entry.variants ?? []).find((variant) => variant.image)?.image
    || null;

/** Thumbnail of a search match: the scanned variant when it has its own photo. */
const matchImage = (match) => {
    if (match.matched_variant_id) {
        const variant = (match.variants ?? []).find((item) => item.id === match.matched_variant_id);

        if (variant?.image_url) return variant.image_url;
    }

    return match.image_url || null;
};

const form = useForm({ items: [] });

const formError = computed(() => Object.values(form.errors)[0] ?? '');

const isCounted = (value) => value !== null && value !== undefined && value !== '';

const formatQuantity = (value) => new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 3,
}).format(Number(value) || 0);

const differenceFor = (counted, systemStock) => {
    if (!isCounted(counted)) return null;

    return Math.round((Number(counted) - Number(systemStock || 0)) * 1000) / 1000;
};

const differenceLabel = (difference) => {
    if (difference === null) return '';
    if (difference === 0) return 'Igual';

    const absolute = formatQuantity(Math.abs(difference));

    return difference > 0 ? `+${absolute}` : `-${absolute}`;
};

const differenceBadgeClass = (difference) => {
    if (difference === null) return '';

    if (difference > 0) {
        return 'bg-accent-green-soft text-accent-green-strong';
    }

    if (difference < 0) {
        return 'bg-accent-orange-soft text-accent-orange-strong';
    }

    return 'bg-gray-100 text-gray-600 dark:bg-[#1a1a1a] dark:text-gray-400';
};

const countedRows = computed(() => {
    let total = 0;

    entries.value.forEach((entry) => {
        if (entry.hasVariants) {
            total += entry.variants.filter((variant) => isCounted(variant.counted)).length;

            return;
        }

        if (isCounted(entry.counted)) {
            total += 1;
        }
    });

    return total;
});

const countedUnits = computed(() => {
    let total = 0;

    entries.value.forEach((entry) => {
        if (entry.hasVariants) {
            entry.variants.forEach((variant) => {
                if (isCounted(variant.counted)) {
                    total += Number(variant.counted) || 0;
                }
            });

            return;
        }

        if (isCounted(entry.counted)) {
            total += Number(entry.counted) || 0;
        }
    });

    return total;
});

const focusSearch = () => {
    nextTick(() => document.getElementById('inventory-count-search')?.focus());
};

/** Product behind the quick capture dialog. */
const activeEntry = computed(() => entries.value.find(
    (entry) => entry.productId === countDialogTarget.value?.productId
) ?? null);

const activeVariant = computed(() => (activeEntry.value?.variants ?? []).find(
    (variant) => variant.id === autofocusVariantId.value
) ?? null);

/** Photo of the dialog header: the variant being counted, else the product. */
const dialogImage = computed(() => activeVariant.value?.image
    || (activeEntry.value ? entryImage(activeEntry.value) : null));

/**
 * The dialog focuses the field of the scanned variant (or the only field when
 * the product has no variants). PrimeVue focuses the first `[autofocus]`
 * element of the overlay once its enter transition ends.
 */
const quantityInputPt = (variantId = null, large = false) => ({
    pcInputText: {
        root: {
            autofocus: autofocusVariantId.value === variantId,
            class: large
                ? 'w-full min-w-0 !py-3 !text-2xl !font-light transition-colors'
                : 'w-full min-w-0 !py-2.5 !text-lg !font-light transition-colors',
        },
    },
});

let searchTimer = null;
let latestRequest = 0;

const fetchMatches = async (query) => {
    const requestId = ++latestRequest;
    isSearching.value = true;

    try {
        const { data } = await axios.get(route('products.inventory-count.search'), {
            params: { query },
        });

        if (requestId === latestRequest) {
            searchResults.value = data;
        }

        return data;
    } catch (error) {
        console.error('Error buscando productos para el conteo:', error);

        if (requestId === latestRequest) {
            searchResults.value = [];
        }

        return [];
    } finally {
        if (requestId === latestRequest) {
            isSearching.value = false;
        }
    }
};

watch(searchQuery, (value) => {
    clearTimeout(searchTimer);
    notFoundQuery.value = '';

    const query = String(value ?? '').trim();

    if (query.length < 2) {
        searchResults.value = [];
        isSearching.value = false;

        return;
    }

    searchTimer = setTimeout(() => {
        void fetchMatches(query);
    }, 300);
});

onBeforeUnmount(() => clearTimeout(searchTimer));

const highlight = (productId) => {
    const entry = entries.value.find((item) => item.productId === productId);

    if (!entry) return;

    entry.highlighted = true;
    setTimeout(() => {
        entry.highlighted = false;
    }, 1200);
};

/**
 * Adds the match to the sheet (or reuses the row already there) and returns the
 * reactive entry, so the dialog writes straight into the counted list.
 */
const addMatch = (match) => {
    let entry = entries.value.find((item) => item.productId === match.id);
    let created = false;

    if (!entry) {
        created = true;
        entries.value.unshift({
            productId: match.id,
            name: match.name,
            sku: match.sku,
            image: match.image_url || null,
            hasVariants: Boolean(match.has_variants),
            systemStock: Number(match.current_stock) || 0,
            reservedStock: Number(match.reserved_stock) || 0,
            counted: null,
            highlighted: false,
            variants: (match.variants ?? []).map((variant) => ({
                id: variant.id,
                label: variant.label,
                sku: variant.sku,
                image: variant.image_url || match.image_url || null,
                systemStock: Number(variant.current_stock) || 0,
                reservedStock: Number(variant.reserved_stock) || 0,
                counted: null,
            })),
        });

        // Reading it back from the array returns the reactive proxy: mutating the
        // original object would not notify the template.
        entry = entries.value.find((item) => item.productId === match.id);
    }

    highlight(entry.productId);

    return { entry, created };
};

const openCountDialog = (match) => {
    const { entry, created } = addMatch(match);

    countDialogTarget.value = { productId: entry.productId, created };
    autofocusVariantId.value = match.matched_variant_id
        ?? (entry.hasVariants ? entry.variants[0]?.id ?? null : null);
    isCountDialogVisible.value = true;
};

const entryHasCount = (entry) => (entry.hasVariants
    ? entry.variants.some((variant) => isCounted(variant.counted))
    : isCounted(entry.counted));

const closeCountDialog = () => {
    const target = countDialogTarget.value;
    const entry = target
        ? entries.value.find((item) => item.productId === target.productId)
        : null;

    // A row added just now and left empty is dropped, so a mis-scan does not
    // leave a product in the sheet without a count.
    if (target?.created && entry && !entryHasCount(entry)) {
        removeEntry(target.productId);
    }

    isCountDialogVisible.value = false;
    searchQuery.value = '';
    searchResults.value = [];
    notFoundQuery.value = '';
};

/** The dialog keeps its content while the leave transition runs, then resets. */
const onCountDialogHide = () => {
    countDialogTarget.value = null;
    autofocusVariantId.value = null;
    focusSearch();
};

const selectMatch = (match) => {
    openCountDialog(match);
};

const submitSearch = async () => {
    const query = searchQuery.value.trim();

    if (!query) return;

    clearTimeout(searchTimer);

    const matches = await fetchMatches(query);

    if (!matches.length) {
        notFoundQuery.value = query;
        searchResults.value = [];
        focusSearch();

        return;
    }

    const exact = matches.find((match) => match.exact);

    if (exact) {
        selectMatch(exact);

        return;
    }

    if (matches.length === 1) {
        selectMatch(matches[0]);

        return;
    }

    searchResults.value = matches;
    focusSearch();
};

const handleScannedCode = async (code) => {
    isScannerVisible.value = false;

    const cleanCode = String(code ?? '').trim();

    if (!cleanCode) return;

    searchQuery.value = cleanCode;
    await submitSearch();
};

const removeEntry = (productId) => {
    entries.value = entries.value.filter((item) => item.productId !== productId);
};

const buildItems = () => entries.value
    .map((entry) => {
        const variants = entry.hasVariants
            ? entry.variants
                .filter((variant) => isCounted(variant.counted))
                .map((variant) => ({
                    id: variant.id,
                    counted_quantity: Number(variant.counted),
                }))
            : [];

        return {
            product_id: entry.productId,
            counted_quantity: entry.hasVariants || !isCounted(entry.counted)
                ? null
                : Number(entry.counted),
            variants,
        };
    })
    .filter((item) => item.counted_quantity !== null || item.variants.length > 0);

const save = () => {
    const items = buildItems();

    if (!items.length) return;

    form.items = items;
    form.post(route('products.inventory-count.store'), { preserveScroll: true });
};

const discard = () => {
    if (!countedRows.value) {
        entries.value = [];

        return;
    }

    confirm.require({
        message: '¿Descartar el conteo? Se perderán las cantidades capturadas.',
        header: 'Descartar conteo',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Descartar',
        rejectLabel: 'Seguir contando',
        accept: () => {
            entries.value = [];
        },
    });
};

const cancel = () => {
    if (!countedRows.value) {
        router.visit(route('products.index'));

        return;
    }

    confirm.require({
        message: 'Tienes cantidades capturadas. Si sales ahora se perderá el conteo.',
        header: 'Salir del conteo',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Salir sin guardar',
        rejectLabel: 'Seguir contando',
        accept: () => {
            router.visit(route('products.index'));
        },
    });
};

const matchLabel = (match) => {
    const variant = match.matched_variant_id
        ? (match.variants ?? []).find((item) => item.id === match.matched_variant_id)
        : null;

    if (variant) {
        return `${match.sku || 'Sin SKU'} · ${variant.label}`;
    }

    return match.sku || 'Sin SKU';
};
</script>

<template>
    <AppLayout title="Conteo de inventario">
        <FormActionBar title="Conteo de inventario" :dirty="countedRows > 0" :processing="form.processing"
            :submit-disabled="countedRows === 0" submit-label="Guardar conteo" data-tour="inventory-count-save"
            @submit="save" @cancel="cancel" />

        <div class="mx-auto flex w-full max-w-3xl flex-col gap-4 pb-12">
            <div class="flex items-center justify-between gap-2 px-1">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-accent-green animate-pulse" aria-hidden="true"></span>
                    <p class="m-0 truncate text-2xs uppercase tracking-widest font-bold text-gray-500">
                        Sucursal: {{ branchName || 'Actual' }}
                    </p>
                </div>

                <Button label="Ver recorrido" icon="pi pi-question-circle" text severity="secondary" size="small"
                    class="!shrink-0 !rounded-full !px-2 !text-2xs !font-bold !uppercase !tracking-widest"
                    @click="startTour" />
            </div>

            <FormSectionCard title="Escanear productos" data-tour="inventory-count-intro"
                description="Escanea el código o búscalo por nombre. Cada producto agregado se puede contar por variante.">
                <form class="flex flex-col gap-4" @submit.prevent="submitSearch">
                    <div class="flex items-center gap-2" data-tour="inventory-count-search">
                        <IconField iconPosition="left" class="min-w-0 flex-1">
                            <InputIcon class="pi pi-search !text-sm" />
                            <InputText id="inventory-count-search" v-model="searchQuery"
                                placeholder="Escanea un código o busca por nombre" autocomplete="off" autofocus
                                :pt="inputPt" class="!pl-10" />
                        </IconField>

                        <Button type="button" icon="pi pi-camera" severity="secondary" outlined
                            aria-label="Escanear con la cámara" v-tooltip.top="'Escanear con la cámara'"
                            @click="isScannerVisible = true" />

                        <Button type="submit" icon="pi pi-search" aria-label="Buscar producto"
                            :loading="isSearching" />
                    </div>

                    <p v-if="notFoundQuery" class="m-0 text-sm text-gray-600 dark:text-gray-400">
                        No encontramos un producto con «{{ notFoundQuery }}». Revisa el código o búscalo por nombre.
                    </p>

                    <div v-if="searchResults.length" class="flex flex-col gap-2">
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Resultados</p>

                        <button v-for="match in searchResults"
                            :key="`${match.id}-${match.matched_variant_id ?? 'product'}`" type="button"
                            class="flex w-full items-center justify-between gap-3 rounded-2xl border border-gray-200 p-3 text-left transition-colors hover:border-gray-300 hover:bg-gray-50 dark:border-[#3a3a3a] dark:hover:bg-[#1a1a1a]"
                            @click="selectMatch(match)">
                            <div class="flex min-w-0 items-center gap-3">
                                <div
                                    class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-product-image p-1 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                                    <img v-if="matchImage(match)" :src="matchImage(match)" :alt="match.name"
                                        class="h-full w-full object-contain" />
                                    <i v-else class="pi pi-image !text-sm text-gray-400"></i>
                                </div>

                                <div class="min-w-0">
                                    <p class="m-0 truncate text-sm font-medium text-gray-900 dark:text-white">
                                        {{ match.name }}
                                    </p>
                                    <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                        {{ matchLabel(match) }}
                                    </p>
                                </div>
                            </div>

                            <div class="shrink-0 text-right">
                                <p class="m-0 text-sm text-gray-700 dark:text-gray-300">
                                    Sistema {{ formatQuantity(match.current_stock) }}
                                </p>
                                <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                    {{ match.has_variants ? 'Con variantes' : 'Producto simple' }}
                                </p>
                            </div>
                        </button>
                    </div>
                </form>
            </FormSectionCard>

            <FormSectionCard title="Productos contados" data-tour="inventory-count-list"
                :description="entries.length ? `${entries.length} productos en la lista.` : ''">
                <template v-if="entries.length" #action>
                    <Button label="Descartar" icon="pi pi-trash" text severity="danger" size="small"
                        @click="discard" />
                </template>

                <p v-if="!entries.length" class="m-0 text-sm text-gray-600 dark:text-gray-400">
                    Aún no agregas productos. Escanea el primero para comenzar el conteo.
                </p>

                <div v-else class="flex flex-col gap-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Filas contadas</p>
                            <p class="m-0 text-2xl font-light tracking-tight text-gray-900 dark:text-white">
                                {{ countedRows }}
                            </p>
                        </div>
                        <div>
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Unidades contadas</p>
                            <p class="m-0 text-2xl font-light tracking-tight text-gray-900 dark:text-white">
                                {{ formatQuantity(countedUnits) }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3">
                        <article v-for="entry in entries" :key="entry.productId"
                            class="rounded-2xl border p-3 transition-colors"
                            :class="entry.highlighted
                                ? 'border-accent-orange bg-accent-orange-soft/30 dark:bg-accent-orange-soft/10'
                                : 'border-gray-200 dark:border-[#3a3a3a]'">
                            <header class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div
                                        class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-product-image p-1 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                                        <img v-if="entryImage(entry)" :src="entryImage(entry)" :alt="entry.name"
                                            class="h-full w-full object-contain" />
                                        <i v-else class="pi pi-image !text-sm text-gray-400"></i>
                                    </div>

                                    <div class="min-w-0">
                                        <h3 class="m-0 truncate text-sm font-semibold text-gray-900 dark:text-white">
                                            {{ entry.name }}
                                        </h3>
                                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                            {{ entry.sku || 'Sin SKU' }}
                                        </p>
                                    </div>
                                </div>

                                <Button icon="pi pi-times" text rounded severity="secondary" size="small"
                                    :aria-label="`Quitar ${entry.name} del conteo`"
                                    @click="removeEntry(entry.productId)" />
                            </header>

                            <div v-if="!entry.hasVariants" class="mt-3 flex items-end justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                        En el sistema
                                    </p>
                                    <p class="m-0 flex flex-wrap items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                        {{ formatQuantity(entry.systemStock) }}

                                        <span v-if="entry.reservedStock > 0" class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ formatQuantity(entry.reservedStock) }} apartados
                                        </span>

                                        <span v-if="differenceFor(entry.counted, entry.systemStock) !== null"
                                            class="rounded-full px-2 py-0.5 text-2xs font-bold uppercase tracking-widest"
                                            :class="differenceBadgeClass(differenceFor(entry.counted, entry.systemStock))">
                                            {{ differenceLabel(differenceFor(entry.counted, entry.systemStock)) }}
                                        </span>
                                    </p>
                                </div>

                                <div class="w-32 shrink-0">
                                    <label :for="`counted-${entry.productId}`"
                                        class="mb-1 block text-2xs uppercase tracking-widest font-bold text-gray-500">
                                        Contado
                                    </label>
                                    <InputNumber :inputId="`counted-${entry.productId}`" v-model="entry.counted"
                                        :min="0" :maxFractionDigits="3" showButtons fluid />
                                </div>
                            </div>

                            <div v-else class="mt-3 flex flex-col divide-y divide-gray-200 dark:divide-[#3a3a3a]">
                                <div v-for="variant in entry.variants" :key="variant.id"
                                    class="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div
                                            class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-product-image p-0.5 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                                            <img v-if="variant.image || entry.image"
                                                :src="variant.image || entry.image"
                                                :alt="variant.label || entry.name" class="h-full w-full object-contain" />
                                            <i v-else class="pi pi-image text-gray-400"></i>
                                        </div>

                                        <div class="min-w-0">
                                            <p class="m-0 truncate text-sm text-gray-700 dark:text-gray-300">
                                                {{ variant.label || 'Variante' }}
                                            </p>
                                            <p
                                                class="m-0 flex flex-wrap items-center gap-2 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                                <span>{{ variant.sku || entry.sku || 'Sin SKU' }}</span>
                                                <span>· Sistema {{ formatQuantity(variant.systemStock) }}</span>
                                                <span v-if="variant.reservedStock > 0">
                                                    · {{ formatQuantity(variant.reservedStock) }} apartados
                                                </span>
                                                <span v-if="differenceFor(variant.counted, variant.systemStock) !== null"
                                                    class="rounded-full px-2 py-0.5 font-bold"
                                                    :class="differenceBadgeClass(differenceFor(variant.counted, variant.systemStock))">
                                                    {{ differenceLabel(differenceFor(variant.counted, variant.systemStock)) }}
                                                </span>
                                            </p>
                                        </div>
                                    </div>

                                    <div class="w-32 shrink-0">
                                        <InputNumber v-model="variant.counted" :min="0" :maxFractionDigits="3"
                                            showButtons fluid
                                            :aria-label="`Cantidad contada de ${entry.name}${variant.label ? ' ' + variant.label : ''}`" />
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>

                <Message v-if="formError" severity="error" variant="simple" size="small" class="mt-4">
                    {{ formError }}
                </Message>
            </FormSectionCard>
        </div>

        <Dialog :visible="isCountDialogVisible" @update:visible="closeCountDialog"
            @after-hide="onCountDialogHide" modal :draggable="false" header="Registrar conteo"
            class="w-full max-w-lg" :breakpoints="{ '575px': '95vw' }" :pt="{
                root: { class: 'overflow-hidden' },
                header: { class: 'px-6 py-5' },
                title: { class: 'text-xl font-light tracking-tight m-0' },
                content: { class: 'px-6 py-5 max-h-[72vh] overflow-y-auto overscroll-contain' },
                footer: { class: 'px-6 py-4' },
            }">
            <div v-if="activeEntry" class="flex flex-col gap-5" @keydown.enter.prevent="closeCountDialog">
                <div class="flex items-center gap-4">
                    <div
                        class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-gray-200 bg-product-image p-1 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <img v-if="dialogImage" :src="dialogImage" :alt="activeEntry.name"
                            class="h-full w-full object-contain" />
                        <i v-else class="pi pi-image !text-xl text-gray-400"></i>
                    </div>

                    <div class="min-w-0">
                        <h3 class="m-0 truncate text-lg font-light tracking-tight text-gray-900 dark:text-white">
                            {{ activeEntry.name }}
                        </h3>
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                            {{ activeEntry.sku || 'Sin SKU' }}
                        </p>
                        <p v-if="activeVariant" class="m-0 truncate text-sm text-gray-700 dark:text-gray-300">
                            {{ activeVariant.label }}
                        </p>
                    </div>
                </div>

                <div v-if="!activeEntry.hasVariants" class="flex flex-col gap-2">
                    <label for="dialog-counted-quantity"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500">
                        Cantidad contada
                    </label>
                    <InputNumber inputId="dialog-counted-quantity" v-model="activeEntry.counted" :min="0"
                        :maxFractionDigits="3" placeholder="0" fluid :pt="quantityInputPt(null, true)" />

                    <div class="flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <span>En el sistema: {{ formatQuantity(activeEntry.systemStock) }}</span>
                        <span v-if="activeEntry.reservedStock > 0">
                            · {{ formatQuantity(activeEntry.reservedStock) }} apartados
                        </span>
                        <span v-if="differenceFor(activeEntry.counted, activeEntry.systemStock) !== null"
                            class="rounded-full px-2 py-0.5 text-2xs font-bold uppercase tracking-widest"
                            :class="differenceBadgeClass(differenceFor(activeEntry.counted, activeEntry.systemStock))">
                            {{ differenceLabel(differenceFor(activeEntry.counted, activeEntry.systemStock)) }}
                        </span>
                    </div>
                </div>

                <div v-else class="flex flex-col gap-3">
                    <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                        Cantidad por variante
                    </p>

                    <div v-for="variant in activeEntry.variants" :key="variant.id"
                        class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <div class="flex min-w-0 items-center gap-3">
                            <div
                                class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-product-image p-0.5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                                <img v-if="variant.image || activeEntry.image"
                                    :src="variant.image || activeEntry.image"
                                    :alt="variant.label || activeEntry.name" class="h-full w-full object-contain" />
                                <i v-else class="pi pi-image text-gray-400"></i>
                            </div>

                            <div class="min-w-0">
                                <p class="m-0 truncate text-sm text-gray-900 dark:text-white">
                                    {{ variant.label || 'Variante' }}
                                </p>
                                <p
                                    class="m-0 flex flex-wrap items-center gap-2 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                    <span>{{ variant.sku || activeEntry.sku || 'Sin SKU' }}</span>
                                    <span>· Sistema {{ formatQuantity(variant.systemStock) }}</span>
                                    <span v-if="variant.reservedStock > 0">
                                        · {{ formatQuantity(variant.reservedStock) }} apartados
                                    </span>
                                    <span v-if="differenceFor(variant.counted, variant.systemStock) !== null"
                                        class="rounded-full px-2 py-0.5 font-bold"
                                        :class="differenceBadgeClass(differenceFor(variant.counted, variant.systemStock))">
                                        {{ differenceLabel(differenceFor(variant.counted, variant.systemStock)) }}
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="w-28 shrink-0">
                            <InputNumber v-model="variant.counted" :min="0" :maxFractionDigits="3" fluid
                                :aria-label="`Cantidad contada de ${activeEntry.name} ${variant.label}`"
                                :pt="quantityInputPt(variant.id)" />
                        </div>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex items-center gap-2">
                    <span class="mr-auto text-xs text-gray-500 dark:text-gray-400">Enter para continuar</span>
                    <Button label="Cancelar" text severity="secondary" @click="closeCountDialog" />
                    <Button label="Listo" icon="pi pi-check" @click="closeCountDialog" />
                </div>
            </template>
        </Dialog>

        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedCode" />

        <!-- Short guided tour: what the sheet is for and how to walk it -->
        <ProductTour v-model:visible="isTourVisible" :steps="tourSteps" @finish="closeTour" @skip="closeTour" />
    </AppLayout>
</template>
