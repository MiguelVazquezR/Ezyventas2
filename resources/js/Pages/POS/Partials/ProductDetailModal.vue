<script setup>
/**
 * Detail sheet of the point of sale: the cashier reviews the photo, the options
 * and the price before sending the product to the cart. The options come first
 * because they are the only decision the cashier takes at the counter, and the
 * reference data (stock, description) stays folded so the sheet opens compact.
 * Headings, labels and cards follow the new product form.
 */
import { computed, ref, watch } from 'vue';

const props = defineProps({
    product: { type: Object, default: null },
    visible: { type: Boolean, default: false },
});

const emit = defineEmits(['update:visible', 'addToCart']);

// Values owned by the current selection, never by the product itself: opening
// another product must never keep the price or the stock of the previous one.
const selectedVariants = ref({});
const currentPrice = ref(0);
const currentStock = ref(0);
const currentReservedStock = ref(0);
const currentSku = ref('');
const currentImage = ref('');
const originalPrice = ref(0);

// Stock and description are reference data: they start folded so the sheet
// opens on the options and the price the cashier works with all day.
const expandedSections = ref([]);

const dialogVisible = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

const variantNames = computed(() => (props.product?.variants ? Object.keys(props.product.variants) : []));

const hasVariants = computed(() => variantNames.value.length > 0);

const isComposite = computed(() => (props.product?.components?.length ?? 0) > 0);

const generalImages = computed(() => props.product?.general_images ?? []);

const unitLabel = computed(() => props.product?.measure_unit || 'pieza');

const promotions = computed(() => props.product?.promotions ?? []);

// Volume prices arrive unsorted: the ladder has to read from the smallest order.
const priceTiers = computed(() => {
    if (!Array.isArray(props.product?.price_tiers)) {
        return [];
    }

    return [...props.product.price_tiers].sort((a, b) => a.min_quantity - b.min_quantity);
});

// -1 means the photo on screen belongs to the chosen combination, so no
// thumbnail of the gallery is highlighted.
const activeImageIndex = computed(() => generalImages.value.indexOf(currentImage.value));

const hasPromoPrice = computed(() => Number(currentPrice.value) < Number(originalPrice.value));

const isOutOfStock = computed(() => Number(currentStock.value) <= 0);

// Every value the sheet shows is reset, so a product never inherits the stock,
// the price or the SKU of the one that was opened before.
watch(() => props.product, (newProduct) => {
    selectedVariants.value = {};
    expandedSections.value = [];

    if (!newProduct) {
        return;
    }

    currentPrice.value = newProduct.price;
    originalPrice.value = newProduct.original_price;
    currentStock.value = newProduct.stock;
    currentReservedStock.value = newProduct.reserved_stock;
    currentSku.value = newProduct.sku;
    currentImage.value = newProduct.general_images?.[0] ?? newProduct.image;
}, { deep: true });

const selectImage = (index) => {
    currentImage.value = generalImages.value[index];
};

const isSectionOpen = (key) => expandedSections.value.includes(key);

const toggleSection = (key) => {
    expandedSections.value = isSectionOpen(key)
        ? expandedSections.value.filter((item) => item !== key)
        : [...expandedSections.value, key];
};

// Options arrive either as plain values or as { value, stock } objects.
const optionValue = (option) => (option !== null && typeof option === 'object' ? option.value : option);

const optionStock = (option) => (
    option !== null && typeof option === 'object' && typeof option.stock === 'number' ? option.stock : null
);

/**
 * A value is disabled when it shares no sellable combination with the values
 * already picked: the cashier can only walk towards a combination that exists.
 */
const isOptionDisabled = (variantName, optionValue) => {
    if (!props.product?.variant_combinations) {
        return false;
    }

    const otherSelections = { ...selectedVariants.value };
    delete otherSelections[variantName];

    if (Object.keys(otherSelections).length === 0) {
        return false;
    }

    const exists = props.product.variant_combinations.some((combination) => {
        const matchesOthers = Object.entries(otherSelections).every(
            ([key, value]) => combination.attributes[key] === value,
        );

        return combination.attributes[variantName] === optionValue && matchesOthers;
    });

    return !exists;
};

const selectOption = (variantName, value) => {
    if (isOptionDisabled(variantName, value)) {
        return;
    }

    // Tapping the chosen value again clears it, so a wrong tap is undone with
    // the same gesture that caused it.
    if (selectedVariants.value[variantName] === value) {
        delete selectedVariants.value[variantName];

        return;
    }

    selectedVariants.value[variantName] = value;
};

const isOptionSelected = (variantName, value) => selectedVariants.value[variantName] === value;

const selectedCombination = computed(() => {
    if (!props.product || variantNames.value.length === 0) {
        return null;
    }

    if (Object.keys(selectedVariants.value).length !== variantNames.value.length) {
        return null;
    }

    return props.product.variant_combinations?.find((combination) =>
        variantNames.value.every((name) => combination.attributes[name] === selectedVariants.value[name]),
    ) ?? null;
});

const isSelectionComplete = computed(
    () => hasVariants.value && Object.keys(selectedVariants.value).length === variantNames.value.length,
);

const isCombinationInvalid = computed(() => isSelectionComplete.value && !selectedCombination.value);

// A partial selection already changes the photo: the most recent value that
// owns one wins, so the cashier sees the colour before finishing the combination.
watch(selectedVariants, (selections) => {
    if (selectedCombination.value) {
        return;
    }

    const selectionKeys = Object.keys(selections);
    let foundImageUrl = null;

    for (let index = selectionKeys.length - 1; index >= 0; index -= 1) {
        const variantName = selectionKeys[index];
        const optionValue = selections[variantName];
        const combinationWithImage = props.product?.variant_combinations?.find(
            (combination) => combination.attributes[variantName] === optionValue && combination.image_url,
        );

        if (combinationWithImage) {
            foundImageUrl = combinationWithImage.image_url;

            break;
        }
    }

    currentImage.value = foundImageUrl ?? generalImages.value[0] ?? props.product?.image ?? '';
}, { deep: true });

// The finished combination owns the price, the stock, the SKU and the photo.
watch(selectedCombination, (combination) => {
    if (!props.product) {
        return;
    }

    if (!combination) {
        currentPrice.value = props.product.price;
        originalPrice.value = props.product.original_price;
        currentStock.value = props.product.stock;
        currentReservedStock.value = props.product.reserved_stock;
        currentSku.value = props.product.sku;

        return;
    }

    currentPrice.value = props.product.price + combination.price_modifier;
    originalPrice.value = props.product.original_price + combination.price_modifier;
    currentStock.value = combination.stock;
    currentReservedStock.value = combination.reserved_stock;
    currentSku.value = `${props.product.sku ?? ''}-${combination.sku_suffix ?? ''}`;

    if (combination.image_url) {
        currentImage.value = combination.image_url;
    }
});

// The cart is only reachable when the combination is complete: a product with
// options and no combination to sell keeps the button disabled.
const requiresCombination = computed(
    () => hasVariants.value && (props.product?.variant_combinations?.length ?? 0) > 0,
);

const canAddToCart = computed(
    () => Boolean(props.product) && (!requiresCombination.value || Boolean(selectedCombination.value)),
);

const closeModal = () => emit('update:visible', false);

const addProductToCart = () => {
    if (!canAddToCart.value) {
        return;
    }

    const variant = hasVariants.value ? selectedCombination.value : null;

    if (hasVariants.value && !variant) {
        return;
    }

    emit('addToCart', variant ? { product: props.product, variant } : { product: props.product });

    closeModal();
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

// Bulk products sell fractions (0.250 kg); everything else counts whole pieces.
const formatStock = (value) => {
    const amount = Number(value) || 0;
    const isBulk = Boolean(props.product?.is_bulk);

    return new Intl.NumberFormat('es-MX', {
        minimumFractionDigits: 0,
        maximumFractionDigits: isBulk ? 3 : 0,
    }).format(isBulk ? amount : Math.round(amount));
};

const formatQuantity = (value) => new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 3,
}).format(Number(value) || 0);

const getPromotionSummary = (promotion) => {
    switch (promotion.type) {
        case 'ITEM_DISCOUNT': {
            const effect = promotion.effects[0];

            if (!effect) {
                return promotion.description || 'Descuento especial.';
            }

            if (effect.type === 'PERCENTAGE_DISCOUNT') {
                return `Aplica ${effect.value}% de descuento.`;
            }

            if (effect.type === 'FIXED_DISCOUNT') {
                return `Aplica un descuento de ${formatCurrency(effect.value)}.`;
            }

            if (effect.type === 'SET_PRICE') {
                return `Precio especial de ${formatCurrency(effect.value)}.`;
            }

            return promotion.description || 'Descuento especial aplicado.';
        }
        case 'BOGO': {
            const rule = promotion.rules.find((item) => item.type === 'REQUIRES_PRODUCT_QUANTITY');
            const effect = promotion.effects.find((item) => item.type === 'FREE_ITEM');

            if (!rule?.itemable || !effect?.itemable) {
                return promotion.description || 'Promoción especial.';
            }

            return `Compra ${rule.value} de «${rule.itemable.name}» y te llevas ${effect.value} de «${effect.itemable.name}» gratis.`;
        }
        case 'BUNDLE_PRICE': {
            const effect = promotion.effects.find((item) => item.type === 'SET_PRICE');
            const names = promotion.rules
                .filter((item) => item.type === 'REQUIRES_PRODUCT' && item.itemable)
                .map((item) => item.itemable.name);

            if (!effect || names.length === 0) {
                return promotion.description || 'Promoción de paquete.';
            }

            return `Paquete de ${names.join(' + ')} por ${formatCurrency(effect.value)}.`;
        }
        default:
            return promotion.description || 'Promoción especial.';
    }
};

</script>

<template>
    <Dialog v-model:visible="dialogVisible" modal :draggable="false" dismissableMask class="w-full max-w-2xl"
        :breakpoints="{ '900px': '95vw', '575px': '95vw' }" :pt="{
            root: { class: '!rounded-3xl !bg-white dark:!bg-[#232323] !border !border-gray-200 dark:!border-[#3a3a3a]' },
            header: { class: '!bg-transparent !border-0 !pb-0' },
            content: { class: '!bg-transparent !pt-3' },
            footer: { class: '!bg-transparent !border-0' },
        }">
        <template #header="{ headerId }">
            <div :id="headerId" class="min-w-0">
                <h2 class="m-0 truncate text-lg font-semibold text-gray-900 dark:text-white">
                    {{ product?.name || 'Detalles del producto' }}
                </h2>
                <p class="m-0 mt-0.5 flex min-w-0 flex-wrap items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400">
                    <span class="truncate">{{ product?.category || 'Sin categoría' }}</span>
                    <template v-if="product?.measure_unit">
                        <span aria-hidden="true">·</span>
                        <span class="truncate">Se vende por {{ unitLabel }}</span>
                    </template>
                </p>
            </div>
        </template>

        <div v-if="product" class="flex flex-col gap-6">
            <!-- Identidad del producto: la misma foto y los mismos datos que en el alta -->
            <section class="flex flex-col gap-3">
                <div class="flex gap-4">
                    <div
                        class="flex h-28 w-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-gray-200 bg-product-image dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <img v-if="currentImage" :src="currentImage" :alt="product.name"
                            class="h-full w-full object-contain p-2" />

                        <i v-else class="pi pi-image !text-2xl text-gray-400" aria-hidden="true"></i>
                    </div>

                    <div class="flex min-w-0 flex-1 flex-col justify-center gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span v-if="isComposite"
                                class="inline-flex items-center gap-1 rounded-full bg-accent-purple-soft px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-accent-purple-strong">
                                <i class="pi pi-link !text-3xs" aria-hidden="true"></i> Combo
                            </span>

                            <span v-if="product.is_bulk"
                                class="inline-flex items-center gap-1 rounded-full bg-accent-blue-soft px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-accent-blue-strong">
                                <i class="pi pi-percentage !text-3xs" aria-hidden="true"></i> A granel
                            </span>

                            <span v-if="hasVariants"
                                class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:bg-[#1a1a1a] dark:text-gray-400">
                                {{ variantNames.length }} {{ variantNames.length === 1 ? 'opción' : 'opciones' }}
                            </span>
                        </div>

                        <div class="min-w-0">
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Código</p>
                            <p class="m-0 mt-0.5 truncate font-mono text-sm text-gray-900 dark:text-white">
                                {{ currentSku || 'Sin SKU' }}
                            </p>
                        </div>
                    </div>
                </div>

                <div v-if="generalImages.length > 1" class="flex flex-wrap gap-2">
                    <button v-for="(image, index) in generalImages" :key="image" type="button"
                        class="h-12 w-12 overflow-hidden rounded-xl border bg-product-image transition-colors dark:bg-[#1a1a1a]"
                        :class="activeImageIndex === index
                            ? 'border-primary-500'
                            : 'border-gray-200 hover:border-gray-300 dark:border-[#3a3a3a] dark:hover:border-[#4a4a4a]'"
                        :aria-label="`Ver foto ${index + 1}`" :aria-pressed="activeImageIndex === index"
                        @click="selectImage(index)">
                        <img :src="image" alt="" class="h-full w-full object-cover" />
                    </button>
                </div>
            </section>

            <!-- Opciones: la decisión que toma el cajero, por eso van primero y en grande -->
            <section v-if="hasVariants" class="border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="m-0 text-base font-semibold text-gray-900 dark:text-white">Opciones</h3>
                        <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Toca una opción de cada lista para vender este producto.
                        </p>
                    </div>

                    <span v-if="isSelectionComplete && !isCombinationInvalid"
                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-accent-green-soft px-2.5 py-1 text-2xs font-bold uppercase tracking-widest text-accent-green-strong">
                        <i class="pi pi-check !text-3xs" aria-hidden="true"></i> Completa
                    </span>
                </div>

                <div class="mt-3 flex flex-col gap-4">
                    <div v-for="(options, variantName) in product.variants" :key="variantName">
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                            {{ variantName }}
                        </p>

                        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                            <button v-for="option in options" :key="optionValue(option)" type="button"
                                class="flex min-h-14 select-none items-center justify-between gap-2 rounded-2xl border-2 px-3.5 py-3 text-left transition-colors disabled:cursor-not-allowed disabled:border-gray-200 disabled:bg-gray-100 disabled:text-gray-400 dark:disabled:border-[#3a3a3a] dark:disabled:bg-[#1f1f1f] dark:disabled:text-gray-500"
                                :class="isOptionSelected(variantName, optionValue(option))
                                    ? 'border-gray-900 bg-gray-900 text-white dark:border-white dark:bg-white dark:text-gray-900'
                                    : 'border-gray-200 bg-white text-gray-900 hover:border-gray-400 dark:border-[#3a3a3a] dark:bg-[#1a1a1a] dark:text-white dark:hover:border-[#4a4a4a]'"
                                :disabled="isOptionDisabled(variantName, optionValue(option))"
                                :aria-pressed="isOptionSelected(variantName, optionValue(option))"
                                :title="optionStock(option) === null ? undefined : `${formatStock(optionStock(option))} disponibles`"
                                @click="selectOption(variantName, optionValue(option))">
                                <span class="min-w-0 text-sm font-semibold leading-tight line-clamp-2">
                                    {{ optionValue(option) }}
                                </span>

                                <span class="flex shrink-0 items-center gap-1.5">
                                    <span v-if="optionStock(option) !== null"
                                        class="text-2xs font-medium tabular-nums opacity-60">
                                        {{ formatStock(optionStock(option)) }}
                                    </span>

                                    <i v-if="isOptionSelected(variantName, optionValue(option))"
                                        class="pi pi-check !text-sm" aria-hidden="true"></i>
                                </span>
                            </button>
                        </div>
                    </div>

                    <Message v-if="isCombinationInvalid" severity="warn" variant="simple" size="small">
                        Esta combinación de opciones no está disponible.
                    </Message>
                </div>
            </section>

            <!-- Precios: precio vigente, escalones por volumen y promociones -->
            <section class="border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                <h3 class="m-0 text-base font-semibold text-gray-900 dark:text-white">Precios</h3>
                <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Este es el precio que se cobra en caja.
                </p>

                <div class="mt-3 rounded-2xl border border-gray-200 p-4 dark:border-[#3a3a3a]">
                    <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Precio de venta</p>
                    <p class="m-0 mt-1 flex flex-wrap items-baseline gap-2">
                        <span class="text-3xl font-light tracking-tight"
                            :class="hasPromoPrice ? 'text-accent-green-strong' : 'text-gray-900 dark:text-white'">
                            {{ formatCurrency(currentPrice) }}
                        </span>
                        <span class="text-sm text-gray-500 dark:text-gray-400">por {{ unitLabel }}</span>
                        <del v-if="hasPromoPrice" class="text-sm text-gray-500 dark:text-gray-400">
                            {{ formatCurrency(originalPrice) }}
                        </del>
                    </p>

                    <div v-if="priceTiers.length > 0" class="mt-3 border-t border-gray-200 pt-3 dark:border-[#3a3a3a]">
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                            Precio por volumen
                        </p>
                        <ul class="m-0 mt-2 flex list-none flex-col gap-1.5 p-0">
                            <li v-for="tier in priceTiers" :key="tier.min_quantity"
                                class="flex items-center justify-between gap-3 text-sm">
                                <span class="text-gray-600 dark:text-gray-400">
                                    Desde {{ formatStock(tier.min_quantity) }} {{ unitLabel }}
                                </span>
                                <span class="font-medium tabular-nums text-gray-900 dark:text-white">
                                    {{ formatCurrency(tier.price) }}
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="promotions.length > 0"
                        class="mt-3 flex flex-col gap-2 border-t border-gray-200 pt-3 dark:border-[#3a3a3a]">
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Promociones activas</p>

                        <div v-for="promotion in promotions" :key="promotion.name"
                            class="flex gap-2.5 rounded-2xl bg-gray-50 p-3 dark:bg-[#1a1a1a]">
                            <i class="pi pi-tag !text-sm mt-0.5 text-accent-orange-strong" aria-hidden="true"></i>

                            <div class="min-w-0">
                                <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">
                                    {{ promotion.name }}
                                </p>
                                <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                    {{ getPromotionSummary(promotion) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Inventario: dato de consulta, arranca colapsado para ganar espacio -->
            <section class="border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                <h3 class="m-0">
                    <button type="button" class="flex w-full items-center justify-between gap-3 text-left"
                        :aria-expanded="isSectionOpen('inventory')" @click="toggleSection('inventory')">
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="text-base font-semibold text-gray-900 dark:text-white">Inventario</span>

                            <span v-if="isOutOfStock && !isComposite"
                                class="shrink-0 rounded-full bg-red-50 px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-red-600 dark:bg-red-500/10 dark:text-red-400">
                                Agotado
                            </span>
                        </span>

                        <i class="pi !text-sm text-gray-500 transition-transform dark:text-gray-400"
                            :class="isSectionOpen('inventory') ? 'pi-angle-up' : 'pi-angle-down'"
                            aria-hidden="true"></i>
                    </button>
                </h3>

                <div v-if="isSectionOpen('inventory')" class="mt-2">
                    <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                        {{ isComposite
                            ? 'El stock se descuenta de cada componente del paquete.'
                            : 'Lo que tienes disponible en tu sucursal.' }}
                    </p>

                    <div v-if="!isComposite" class="mt-3 grid grid-cols-2 gap-3">
                        <div class="rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Disponible</p>
                            <p class="m-0 mt-1 flex items-center gap-1.5 text-sm font-medium tabular-nums"
                                :class="isOutOfStock ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'">
                                <span class="h-1.5 w-1.5 rounded-full"
                                    :class="isOutOfStock ? 'bg-red-500' : 'bg-accent-green animate-pulse'"
                                    aria-hidden="true"></span>
                                {{ formatStock(currentStock) }} {{ unitLabel }}
                            </p>
                        </div>

                        <div class="rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                            <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Apartado</p>
                            <p class="m-0 mt-1 text-sm font-medium tabular-nums text-gray-900 dark:text-white">
                                {{ formatStock(currentReservedStock) }} {{ unitLabel }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Contenido del paquete: solo para kits y combos -->
            <section v-if="isComposite" class="border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                <h3 class="m-0 text-base font-semibold text-gray-900 dark:text-white">Contenido del paquete</h3>
                <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Esto es lo que se entrega al cliente por cada venta.
                </p>

                <ul class="m-0 mt-3 flex list-none flex-col gap-2 p-0">
                    <li v-for="component in product.components" :key="component.id"
                        class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                        <span class="flex min-w-0 items-center gap-2 text-sm text-gray-900 dark:text-white">
                            <i class="pi pi-box !text-sm text-gray-500 dark:text-gray-400" aria-hidden="true"></i>
                            <span class="truncate">{{ component.name || 'Componente' }}</span>
                        </span>

                        <span class="shrink-0 text-sm font-medium tabular-nums text-gray-500 dark:text-gray-400">
                            × {{ formatQuantity(component.quantity) }}
                        </span>
                    </li>
                </ul>
            </section>

            <!-- Descripción: texto de referencia, arranca colapsada -->
            <section v-if="product.description" class="border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                <h3 class="m-0">
                    <button type="button" class="flex w-full items-center justify-between gap-3 text-left"
                        :aria-expanded="isSectionOpen('description')" @click="toggleSection('description')">
                        <span class="text-base font-semibold text-gray-900 dark:text-white">Descripción</span>

                        <i class="pi !text-sm text-gray-500 transition-transform dark:text-gray-400"
                            :class="isSectionOpen('description') ? 'pi-angle-up' : 'pi-angle-down'"
                            aria-hidden="true"></i>
                    </button>
                </h3>

                <!-- Rich text may carry long words, wide tables or oversized images: every
                     node is clamped to the column so the content never widens the dialog. -->
                <div v-if="isSectionOpen('description')"
                    class="mt-2 min-w-0 max-w-none overflow-hidden break-words text-sm leading-relaxed text-gray-600 dark:text-gray-400 [&_*]:max-w-full [&_a]:break-words [&_img]:h-auto [&_img]:rounded-xl [&_pre]:whitespace-pre-wrap [&_pre]:break-words [&_table]:block [&_table]:overflow-x-auto"
                    v-html="product.description"></div>
            </section>
        </div>

        <template #footer>
            <div v-if="product" class="flex flex-wrap items-center justify-between gap-3">
                <p class="m-0 flex items-baseline gap-1.5">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Precio</span>
                    <span class="text-lg font-light tracking-tight text-gray-900 dark:text-white">
                        {{ formatCurrency(currentPrice) }}
                    </span>
                </p>

                <div class="flex items-center gap-2">
                    <Button type="button" label="Cancelar" severity="secondary" text @click="closeModal" />
                    <Button type="button" label="Añadir al carrito" icon="pi pi-shopping-cart"
                        :disabled="!canAddToCart" @click="addProductToCart" />
                </div>
            </div>
        </template>
    </Dialog>
</template>

