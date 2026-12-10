<script setup>
import { ref, computed, watch } from 'vue';
import { FireIcon } from '@heroicons/vue/24/solid';

const props = defineProps({
    product: Object,
    cartItems: { type: Array, default: () => [] } // <--- Nueva prop recibida
});

const emit = defineEmits(['showDetails', 'addToCart']);

const promoPopover = ref();
const togglePromoPopover = (event) => {
    promoPopover.value.toggle(event);
};

// --- Lógica para selección de variantes en la tarjeta ---
const cardSelectedVariants = ref({});
const displayPrice = ref(props.product.price);
const displayStock = ref(props.product.stock);
const displayReservedStock = ref(props.product.reserved_stock);
const hasVariants = computed(() => props.product.variants && Object.keys(props.product.variants).length > 0);

const isComposite = computed(() => props.product.components && props.product.components.length > 0);

const selectCardOption = (variantName, value) => {
    if (cardSelectedVariants.value[variantName] === value) {
        delete cardSelectedVariants.value[variantName];
    } else {
        cardSelectedVariants.value[variantName] = value;
    }
};

const isCardOptionSelected = (variantName, value) => {
    return cardSelectedVariants.value[variantName] === value;
};

const isCardOptionDisabled = (variantName, optionValue) => {
    if (!props.product || !props.product.variant_combinations) return false;

    const otherSelectedVariants = { ...cardSelectedVariants.value };
    delete otherSelectedVariants[variantName];

    if (Object.keys(otherSelectedVariants).length === 0) return false;

    const exists = props.product.variant_combinations.some(combo => {
        const matchesOtherSelected = Object.entries(otherSelectedVariants).every(
            ([key, value]) => combo.attributes[key] === value
        );
        return combo.attributes[variantName] === optionValue && matchesOtherSelected;
    });

    return !exists;
};

const cardSelectedCombination = computed(() => {
    if (!hasVariants.value) return null;
    const variantTypes = Object.keys(props.product.variants);
    if (Object.keys(cardSelectedVariants.value).length !== variantTypes.length) return null;

    return props.product.variant_combinations.find(combo =>
        variantTypes.every(name => combo.attributes[name] === cardSelectedVariants.value[name])
    );
});

// --- NUEVA LÓGICA: Cantidad en Carrito ---
const quantityInCart = computed(() => {
    if (!props.cartItems || props.cartItems.length === 0) return 0;

    // 1. Si el producto tiene variantes y el usuario ya seleccionó una combinación válida en la tarjeta
    if (hasVariants.value && cardSelectedCombination.value) {
        const item = props.cartItems.find(i =>
            i.id === props.product.id &&
            i.product_attribute_id === cardSelectedCombination.value.id
        );
        return item ? item.quantity : 0;
    }

    // 2. Si no tiene variantes (producto simple) O no ha seleccionado variante aún
    const items = props.cartItems.filter(i => i.id === props.product.id);
    return items.reduce((sum, i) => sum + i.quantity, 0);
});

// --- MEJORA: Imagen dinámica como propiedad computada ---
const displayImage = computed(() => {
    // 1. Prioridad: Imagen de la combinación completa
    if (cardSelectedCombination.value && cardSelectedCombination.value.image_url) {
        return cardSelectedCombination.value.image_url;
    }

    // 2. Prioridad: Imagen de cualquier opción seleccionada
    if (props.product.variant_combinations && Object.keys(cardSelectedVariants.value).length > 0) {
        const selectedKeys = Object.keys(cardSelectedVariants.value);
        for (let i = selectedKeys.length - 1; i >= 0; i--) {
            const variantName = selectedKeys[i];
            const optionValue = cardSelectedVariants.value[variantName];

            const comboWithImage = props.product.variant_combinations.find(
                combo => combo.attributes[variantName] === optionValue && combo.image_url
            );
            if (comboWithImage) {
                return comboWithImage.image_url;
            }
        }
    }

    // 3. Fallback: Imagen principal del producto
    return props.product.image;
});


watch(cardSelectedCombination, (combo) => {
    if (combo) {
        displayPrice.value = props.product.price + combo.price_modifier;
        displayStock.value = combo.stock;
        displayReservedStock.value = combo.reserved_stock;
    } else {
        displayPrice.value = props.product.price;
        displayStock.value = props.product.stock;
        displayReservedStock.value = props.product.reserved_stock;
    }
});

watch(() => props.product, () => {
    cardSelectedVariants.value = {};
    displayPrice.value = props.product.price;
    displayStock.value = props.product.stock;
    displayReservedStock.value = props.product.reserved_stock;
}, { deep: true });


const handlePrimaryAction = () => {
    if (hasVariants.value) {
        if (cardSelectedCombination.value) {
            emit('addToCart', { product: props.product, variant: cardSelectedCombination.value });
        } else {
            emit('showDetails', props.product);
        }
    } else {
        emit('addToCart', { product: props.product });
    }
};

/**
 * The whole card is the touch target, mirroring the list view: a plain product
 * goes straight to the cart and a product with variants opens the detail sheet.
 * Nested controls (variant pills, promo button, details button) keep their own
 * behaviour and never fall through to adding the product.
 */
const handleCardAction = (event) => {
    if (event.target.closest('button')) return;

    handlePrimaryAction();
};

const getPromotionSummary = (promo) => {
    const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);

    switch (promo.type) {
        case 'ITEM_DISCOUNT': {
            const effect = promo.effects[0];
            if (!effect) return promo.description || 'Descuento especial.';
            if (effect.type === 'PERCENTAGE_DISCOUNT') return `Aplica un ${effect.value}% de descuento.`;
            if (effect.type === 'FIXED_DISCOUNT') return `Aplica un descuento de ${formatCurrency(effect.value)}.`;
            if (effect.type === 'SET_PRICE') return `Precio especial de ${formatCurrency(effect.value)}.`;
            return promo.description || 'Descuento especial aplicado.';
        }
        case 'BOGO': {
            const rule = promo.rules.find(r => r.type === 'REQUIRES_PRODUCT_QUANTITY');
            const effect = promo.effects.find(e => e.type === 'FREE_ITEM');
            if (!rule || !effect || !rule.itemable || !effect.itemable) return promo.description || 'Promoción especial.';
            return `Compra ${rule.value} de "${rule.itemable.name}" y llévate ${effect.value} de "${effect.itemable.name}" gratis.`;
        }
        case 'BUNDLE_PRICE': {
            const effect = promo.effects.find(e => e.type === 'SET_PRICE');
            const productRules = promo.rules.filter(r => r.itemable && (r.type === 'REQUIRES_PRODUCT' || r.type === 'REQUIRES_PRODUCT'));

            if (!effect || productRules.length === 0) return promo.description || 'Promoción de paquete.';

            const productDetails = productRules.map(r => {
                const quantity = r.value || 1; // The rule value indicates the quantity
                return `${quantity} x ${r.itemable.name}`;
            }).join(' + ');

            return `Paquete (${productDetails}) por ${formatCurrency(effect.value)}.`;
        }
        default:
            return promo.description || 'Promoción especial.';
    }
};

const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN'
    }).format(value || 0);
};

// Formateador de stock (Hasta 3 decimales para granel, 0 para normales)
const formatStock = (stock, isBulkProduct) => {
    const num = Number(stock) || 0;
    if (isBulkProduct) {
        return new Intl.NumberFormat('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(num);
    }
    return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(Math.round(num));
};

// --- Presentation helpers -------------------------------------------------
// The template reads as a flat list of labels and values, so the card stays
// easy to scan and to restyle without touching the cart logic above.
const categoryName = computed(() => props.product.category?.name || props.product.category || 'General');

const unitLabel = computed(() => props.product.measure_unit || 'pieza');

const promotions = computed(() => props.product.promotions ?? []);

const hasPromoPrice = computed(() => Number(displayPrice.value) < Number(props.product.original_price));

const isOutOfStock = computed(() => Number(displayStock.value) <= 0);
</script>

<template>
    <div role="button" :tabindex="0" @click="handleCardAction" @keydown.enter.prevent="handleCardAction"
        @keydown.space.prevent="handleCardAction"
        class="group relative flex h-full cursor-pointer flex-col overflow-hidden rounded-3xl border border-gray-200 bg-white transition-colors duration-200 hover:border-gray-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/40 dark:border-[#3a3a3a] dark:bg-[#232323] dark:hover:border-[#4a4a4a]">

        <!-- Media: inner panel with the same border and radius as the form fields -->
        <div
            class="relative m-2 overflow-hidden rounded-2xl border border-gray-200 bg-product-image dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
            <div class="flex h-32 items-center justify-center p-3">
                <img v-if="displayImage" :src="displayImage" :alt="product.name" loading="lazy"
                    class="h-full w-full object-contain transition-transform duration-500 group-hover:scale-105" />

                <i v-else class="pi pi-image !text-2xl text-gray-400" aria-hidden="true"></i>
            </div>

            <!-- The card adds to the cart: this button opens the full sheet -->
            <Button type="button" icon="pi pi-expand" severity="secondary" text rounded
                aria-label="Ver detalles del producto" v-tooltip.bottom="'Ver detalles'"
                class="!absolute !right-1 !top-1 !h-7 !w-7 !text-gray-500 hover:!text-gray-900 dark:hover:!text-white"
                @click.stop="emit('showDetails', product)" />
        </div>

        <!-- Body: category, name and variants -->
        <div class="flex min-w-0 flex-1 flex-col gap-2 px-3.5 pb-3.5">

            <!-- Category, SKU and product flags -->
            <div class="flex items-start justify-between gap-2">
                <p
                    class="m-0 flex min-w-0 items-center gap-1.5 text-2xs font-bold uppercase tracking-widest text-gray-500">
                    <span class="truncate">{{ categoryName }}</span>
                    <span v-if="product.sku" class="truncate font-mono font-normal normal-case tracking-normal"
                        :title="product.sku">{{ product.sku }}</span>
                </p>

                <div class="flex shrink-0 items-center gap-1">
                    <span v-if="isComposite"
                        class="inline-flex items-center gap-1 rounded-full bg-accent-purple-soft px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-accent-purple-strong">
                        <i class="pi pi-link !text-3xs" aria-hidden="true"></i> Combo
                    </span>

                    <button v-if="promotions.length" type="button" @click.stop="togglePromoPopover"
                        class="flex h-6 w-6 items-center justify-center rounded-full text-accent-orange-strong transition-colors hover:bg-accent-orange-soft"
                        aria-label="Ver promociones del producto" v-tooltip.top="'Promociones activas'">
                        <FireIcon class="size-3.5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <h3 class="m-0 line-clamp-2 text-base font-medium leading-snug text-gray-900 dark:text-white">
                {{ product.name }}
            </h3>

            <!-- Variants: the card only sells once the combination is complete -->
            <div v-if="hasVariants" class="flex flex-col gap-1.5">
                <div v-for="(options, variantName) in product.variants" :key="variantName">
                    <p class="m-0 mb-1 text-2xs font-bold uppercase tracking-widest text-gray-500">{{ variantName }}</p>
                    <div class="flex flex-wrap gap-1.5">
                        <button v-for="option in options" :key="option.value || option" type="button"
                            @click.stop="selectCardOption(variantName, option.value || option)"
                            :disabled="isCardOptionDisabled(variantName, option.value || option)"
                            class="select-none rounded-full border px-2.5 py-0.5 text-2xs font-bold uppercase tracking-wider transition-colors disabled:cursor-not-allowed disabled:opacity-30"
                            :class="isCardOptionSelected(variantName, option.value || option)
                                ? 'border-gray-900 bg-gray-900 text-white dark:border-white dark:bg-white dark:text-gray-900'
                                : 'border-gray-200 text-gray-600 hover:border-gray-300 dark:border-[#3a3a3a] dark:text-gray-400 dark:hover:border-[#4a4a4a]'">
                            {{ option.value || option }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Price, cart and stock: two telemetry columns -->
            <div
                class="mt-auto flex items-end justify-between gap-2 border-t border-gray-200 pt-2.5 dark:border-[#3a3a3a]">
                <div class="min-w-0">
                    <p v-if="hasPromoPrice" class="m-0 text-2xs text-gray-500 line-through">
                        {{ formatCurrency(product.original_price) }}
                    </p>

                    <p class="m-0 text-xl font-light tracking-tight"
                        :class="hasPromoPrice ? 'text-accent-green-strong' : 'text-gray-900 dark:text-white'">
                        {{ formatCurrency(displayPrice) }}
                        <span class="ml-0.5 text-2xs font-normal tracking-normal text-gray-500">/ {{ unitLabel }}</span>
                    </p>

                    <p v-if="quantityInCart > 0"
                        class="m-0 mt-0.5 flex items-center gap-1 text-2xs font-bold uppercase tracking-widest text-accent-orange-strong">
                        <i class="pi pi-shopping-cart !text-3xs" aria-hidden="true"></i>
                        {{ formatStock(quantityInCart, product.is_bulk) }} en carrito
                    </p>
                </div>

                <div class="shrink-0 text-right">
                    <p class="m-0 flex items-center justify-end gap-1.5 text-2xs font-bold uppercase tracking-widest"
                        :class="isOutOfStock ? 'text-red-600 dark:text-red-400' : 'text-gray-500'">
                        <span class="h-1.5 w-1.5 rounded-full"
                            :class="isOutOfStock ? 'bg-red-500' : 'bg-accent-green animate-pulse'"
                            aria-hidden="true"></span>
                        {{ formatStock(displayStock, product.is_bulk) }} disp.
                    </p>
                    <p v-if="displayReservedStock > 0" class="m-0 text-2xs text-gray-500">
                        {{ formatStock(displayReservedStock, product.is_bulk) }} apart.
                    </p>
                </div>
            </div>
        </div>

        <Popover ref="promoPopover">
            <div class="w-64 p-4">
                <p class="m-0 mb-2 text-2xs font-bold uppercase tracking-widest text-gray-500">Promociones activas</p>

                <div class="flex max-h-48 flex-col gap-3 overflow-y-auto custom-scrollbar">
                    <div v-for="promo in promotions" :key="promo.name"
                        class="border-t border-gray-200 pt-3 first:border-0 first:pt-0 dark:border-[#3a3a3a]">
                        <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">{{ promo.name }}</p>
                        <p class="m-0 text-xs text-gray-500 dark:text-gray-400">{{ getPromotionSummary(promo) }}</p>
                    </div>
                </div>
            </div>
        </Popover>
    </div>
</template>
