<script setup>
import { ref, watch } from 'vue';
import ProductCard from './ProductCard.vue';
import ProductListRow from './ProductListRow.vue';

/**
 * Catalogue body. It is the same list for the desktop panel and for the mobile
 * drawer, so the infinite scroll, the grid/list switch and the empty state only
 * exist once.
 */
const props = defineProps({
    products: { type: Array, default: () => [] },
    productView: { type: String, default: 'grid' },
    cartItems: { type: Array, default: () => [] },
    loadingMore: { type: Boolean, default: false },
    // Grid layout: the mobile drawer is narrower than the desktop panel.
    gridClass: { type: String, default: 'grid-cols-2 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3 lg:gap-4' },
});

const emit = defineEmits(['addToCart', 'showDetails', 'loadMore']);

const container = ref(null);

/** Reaching the bottom asks the panel for the next page. */
const handleScroll = (event) => {
    const el = event.target;

    if (el.scrollHeight - el.scrollTop <= el.clientHeight + 200) {
        emit('loadMore');
    }
};

// A new search, filter or sale replaces the list: back to the top.
watch(() => props.products, () => {
    if (container.value) container.value.scrollTop = 0;
});
</script>

<template>
    <div ref="container" data-tour="pos-products" class="min-h-0 flex-grow overflow-y-auto custom-scrollbar -mx-2 px-2" @scroll="handleScroll">
        <template v-if="products.length > 0">
            <div v-if="productView === 'grid'" class="grid pb-6" :class="gridClass">
                <ProductCard v-for="product in products" :key="`${product.id}-${product.sku}`" :product="product"
                    :cart-items="cartItems" @showDetails="emit('showDetails', $event)"
                    @addToCart="emit('addToCart', $event)" />
            </div>

            <!-- List view: one row per product, separated only by a hairline border -->
            <div v-else class="flex flex-col divide-y divide-gray-100 dark:divide-[#3a3a3a] pb-6">
                <ProductListRow v-for="product in products" :key="`${product.id}-${product.sku}`" :product="product"
                    :cart-items="cartItems" @showDetails="emit('showDetails', $event)"
                    @addToCart="emit('addToCart', $event)" />
            </div>
        </template>

        <div v-else-if="!loadingMore" class="flex flex-col items-center justify-center h-full text-center py-12">
            <div class="w-16 h-16 bg-gray-50 dark:bg-[#1a1a1a] rounded-full flex items-center justify-center mb-4 border border-gray-100 dark:border-[#3a3a3a]">
                <i class="pi pi-box !text-2xl text-gray-400"></i>
            </div>
            <h3 class="text-xl font-light text-gray-900 dark:text-white tracking-tight m-0 mb-2">Sin resultados</h3>
            <p class="text-sm text-gray-500">No se encontraron productos con esos filtros.</p>
        </div>

        <div v-if="loadingMore" class="flex justify-center items-center py-8">
            <i class="pi pi-spin pi-spinner-dotted !text-3xl text-primary-500"></i>
        </div>
    </div>
</template>
