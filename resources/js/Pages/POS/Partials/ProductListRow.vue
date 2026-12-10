<script setup>
import { computed } from 'vue';

const props = defineProps({
    product: { type: Object, required: true },
    cartItems: { type: Array, default: () => [] },
});

const emit = defineEmits(['showDetails', 'addToCart']);

const hasVariants = computed(() => Boolean(props.product.variants) && Object.keys(props.product.variants).length > 0);

/**
 * The whole row is one big touch target: a plain product goes straight to the
 * cart, while a product with variants needs the detail sheet to pick one.
 */
const handleRowClick = () => {
    if (hasVariants.value) {
        emit('showDetails', props.product);
        return;
    }

    emit('addToCart', { product: props.product });
};

const quantityInCart = computed(() => {
    return props.cartItems
        .filter((item) => item.id === props.product.id)
        .reduce((total, item) => total + item.quantity, 0);
});

const categoryName = computed(() => props.product.category?.name || props.product.category || 'General');

const hasPromoPrice = computed(() => Number(props.product.original_price) > Number(props.product.price));

const reservedStock = computed(() => Number(props.product.reserved_stock) || 0);

const isOutOfStock = computed(() => Number(props.product.stock) <= 0);

const unitLabel = computed(() => props.product.measure_unit || 'pieza');

const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN'
    }).format(value || 0);
};

// Up to 3 decimals for bulk products, none for the rest (same rule as the card).
const formatStock = (stock) => {
    const numeric = Number(stock) || 0;

    if (props.product.is_bulk) {
        return new Intl.NumberFormat('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(numeric);
    }

    return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(Math.round(numeric));
};
</script>

<template>
    <div role="button" :tabindex="0" @click="handleRowClick" @keydown.enter.prevent="handleRowClick"
        @keydown.space.prevent="handleRowClick"
        class="group flex cursor-pointer items-center gap-3 py-3 pr-1 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/40 dark:hover:bg-[#2a2a2a]">

        <!-- Thumbnail: hovering it reveals the shortcut to the detail sheet -->
        <button type="button" @click.stop="emit('showDetails', product)" aria-label="Ver detalles del producto"
            class="group/image relative h-16 w-16 shrink-0 overflow-hidden rounded-2xl border border-gray-100 bg-product-image dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
            <img v-if="product.image" :src="product.image" :alt="product.name" loading="lazy"
                class="h-full w-full object-contain p-1" />
            <i v-else class="pi pi-image absolute inset-0 m-auto !text-xl text-gray-300"></i>
            <span
                class="absolute inset-0 hidden items-center justify-center bg-black/40 text-white group-hover/image:flex">
                <i class="pi pi-expand !text-sm"></i>
            </span>
        </button>

        <!-- Category, name and price: the price sits right under the name -->
        <div class="min-w-0 flex-1">
            <p class="m-0 truncate text-2xs font-bold uppercase tracking-widest text-gray-400">{{ categoryName }}</p>
            <p class="m-0 truncate text-base font-medium leading-tight text-gray-900 dark:text-white">{{ product.name }}</p>

            <div class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <p class="m-0 text-lg font-light tracking-tight text-gray-900 dark:text-white">
                    {{ formatCurrency(product.price) }}
                    <span class="text-2xs font-normal text-gray-400">/ {{ unitLabel }}</span>
                </p>
                <p v-if="hasPromoPrice" class="m-0 text-xs text-gray-400 line-through">
                    {{ formatCurrency(product.original_price) }}
                </p>
                <span v-if="quantityInCart > 0"
                    class="rounded-full bg-primary-500/10 px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-primary-600 dark:text-primary-400">
                    {{ formatStock(quantityInCart) }} en carrito
                </span>
            </div>
        </div>

        <!-- Stock telemetry -->
        <div class="w-20 shrink-0 text-right">
            <p class="m-0 flex items-center justify-end gap-1.5 text-xs"
                :class="isOutOfStock ? 'text-red-500' : 'text-gray-500 dark:text-gray-400'">
                <span class="h-1.5 w-1.5 rounded-full"
                    :class="isOutOfStock ? 'bg-red-500' : 'bg-green-500 animate-pulse'"></span>
                {{ formatStock(product.stock) }} disp.
            </p>
            <p v-if="reservedStock > 0" class="m-0 text-2xs text-amber-500">
                {{ formatStock(product.reserved_stock) }} apart.
            </p>
        </div>
    </div>
</template>
