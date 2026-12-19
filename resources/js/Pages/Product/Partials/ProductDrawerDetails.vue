<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

const props = defineProps({
    product: {
        type: Object,
        required: true,
    },
    canSeeDetails: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['goToDetails']);

const hasOnlineStore = computed(() => usePage().props.auth.active_modules?.includes('module_online_store'));

// --- FORMATTERS ---
const formatCurrency = (value) => {
    const num = Number(value);

    if (isNaN(num)) return '$0.00';

    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num);
};

// --- HELPER FUNCTIONS PARA STOCK Y VARIANTES ---
const getVariants = (product) => {
    if (!product) return [];

    return product.product_attributes || product.productAttributes || [];
};

const hasVariants = (product) => getVariants(product).length > 0;

const isComposite = (product) => Boolean(product.components && product.components.length > 0);

const isBulk = (product) => Boolean(product.is_bulk);

const getCalculatedStock = (product) => {
    if (!product) return 0;

    if (hasVariants(product)) {
        return getVariants(product).reduce((sum, variant) => sum + (Number(variant.current_stock) || 0), 0);
    }

    return Number(product.current_stock) || 0;
};

const getCalculatedReserved = (product) => {
    if (!product) return 0;

    if (hasVariants(product)) {
        return getVariants(product).reduce((sum, variant) => sum + (Number(variant.reserved_stock) || 0), 0);
    }

    return Number(product.reserved_stock) || 0;
};

const getAvailableStock = (product) => getCalculatedStock(product) - getCalculatedReserved(product);

const getVariantAvailable = (variant) => (Number(variant.current_stock) || 0) - (Number(variant.reserved_stock) || 0);

const getVariantPrice = (variant) => {
    const modifier = Number(variant.price_modifier ?? variant.selling_price_modifier ?? 0);

    return formatCurrency(Number(props.product.selling_price) + (isNaN(modifier) ? 0 : modifier));
};

// Helpers para extraer los datos de la relación polimórfica de los componentes
const getComponentName = (component) => {
    if (!component.componentable) return 'Componente no encontrado';

    if (component.componentable_type === 'App\\Models\\ProductAttribute') {
        const parentName = component.componentable.product?.name || 'Producto';
        const attrString = Object.values(component.componentable.attributes || {}).join(' ');

        return `${parentName} - ${attrString}`;
    }

    return component.componentable.name;
};

const getComponentSku = (component) => {
    if (!component.componentable) return 'N/A';

    if (component.componentable_type === 'App\\Models\\ProductAttribute') {
        return component.componentable.sku_suffix || component.componentable.product?.sku || 'N/A';
    }

    return component.componentable.sku || 'N/A';
};

// --- TESLA UI PASS-THROUGH (PT) ---
const tagPt = {
    root: { class: '!px-2 !py-0.5 !text-3xs !uppercase !tracking-widest !font-bold' },
    icon: { class: '!text-3xs !mr-1' },
};
</script>

<template>
    <div class="flex h-full flex-col">
        <!-- Contenedor scrolleable -->
        <div class="custom-scrollbar flex-1 space-y-4 overflow-y-auto p-4 pb-6 md:p-6">

            <!-- Identidad, visibilidad y precio -->
            <section class="rounded-3xl border border-gray-200 bg-white p-5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex gap-4">
                    <div class="flex h-28 w-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-gray-200 bg-product-image dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <img v-if="product.media && product.media.length > 0"
                            :src="product.media[0].original_url"
                            alt=""
                            class="h-full w-full object-cover" />
                        <i v-else class="pi pi-image !text-2xl text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                    </div>

                    <div class="min-w-0 flex-1">
                        <h3 class="m-0 truncate text-lg font-semibold leading-tight text-gray-900 dark:text-white" :title="product.name">
                            {{ product.name }}
                        </h3>

                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <Tag v-if="product.show_in_pos" severity="success" value="POS" icon="pi pi-shop" :pt="tagPt" v-tooltip.top="'Visible en punto de venta'" />
                            <Tag v-else severity="secondary" value="Insumo" icon="pi pi-eye-slash" :pt="tagPt" v-tooltip.top="'No visible en punto de venta'" />

                            <Tag v-if="hasOnlineStore && product.show_online" severity="success" value="En línea" icon="pi pi-globe" :pt="tagPt" v-tooltip.top="'Visible en tienda en línea'" />
                            <Tag v-if="hasOnlineStore && product.is_featured" severity="warn" value="Destacado" icon="pi pi-star-fill" :pt="tagPt" v-tooltip.top="'Destacado en tienda en línea'" />

                            <Tag v-if="isComposite(product)" severity="contrast" value="Kit / combo" icon="pi pi-link" :pt="tagPt" />
                            <Tag v-else-if="isBulk(product)" severity="warning" value="Venta a granel" :pt="tagPt" />
                        </div>

                        <dl class="m-0 mt-4 grid grid-cols-1 gap-x-4 gap-y-3 border-t border-gray-200 pt-4 dark:border-[#3a3a3a] sm:grid-cols-2">
                            <div class="min-w-0">
                                <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Código / SKU</dt>
                                <dd class="m-0 mt-1 truncate font-mono text-sm text-gray-900 dark:text-white">{{ product.sku || 'N/A' }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Categoría</dt>
                                <dd class="m-0 mt-1 truncate text-sm text-gray-900 dark:text-white" :title="product.category?.name">
                                    {{ product.category?.name || 'N/A' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <div class="mt-5 flex items-end justify-between gap-4 border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                    <div class="min-w-0">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Precio general</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <Tag v-for="branch in product.branches" :key="branch.id" :value="branch.name" severity="info" :pt="tagPt" />
                        </div>
                    </div>
                    <p class="m-0 shrink-0 text-3xl font-light leading-none tracking-tight text-gray-900 dark:text-white">
                        {{ formatCurrency(product.selling_price) }}
                    </p>
                </div>

                <!-- Precio en línea (solo cuando difiere del precio en sucursal) -->
                <div v-if="hasOnlineStore && product.show_online && product.online_price && Number(product.online_price) !== Number(product.selling_price)"
                    class="mt-4 flex items-end justify-between gap-4 border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                    <div class="min-w-0">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Precio en línea</p>
                        <p class="m-0 mt-1 flex items-center gap-1 text-xs text-accent-green-strong">
                            <i class="pi pi-globe !text-2xs" aria-hidden="true"></i> Tienda en línea
                        </p>
                    </div>
                    <p class="m-0 shrink-0 text-2xl font-light leading-none tracking-tight text-accent-green-strong">
                        {{ formatCurrency(product.online_price) }}
                    </p>
                </div>
            </section>


            <!-- Producto compuesto: componentes del kit -->
            <FormSectionCard v-if="isComposite(product)"
                title="Componentes del kit"
                description="Al venderse se descuenta el stock de estos artículos.">
                <ul class="m-0 flex list-none flex-col gap-2 p-0">
                    <li v-for="component in product.components" :key="component.id"
                        class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <div class="min-w-0 flex-1">
                            <p class="m-0 truncate text-sm font-medium leading-tight text-gray-900 dark:text-white">{{ getComponentName(component) }}</p>
                            <p class="m-0 mt-1 truncate font-mono text-2xs text-gray-500 dark:text-gray-400">SKU: {{ getComponentSku(component) }}</p>
                        </div>
                        <span class="shrink-0 text-lg font-semibold leading-none text-accent-orange-strong">x{{ component.quantity }}</span>
                    </li>
                </ul>
            </FormSectionCard>

            <!-- Producto simple o con variantes: inventario local -->
            <template v-else>
                <FormSectionCard title="Inventario local"
                    :description="hasVariants(product) ? 'Suma de existencias de todas las variantes.' : 'Existencias registradas en la sucursal actual.'">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Stock físico</p>
                            <p class="m-0 mt-1 text-2xl font-light leading-none tracking-tight text-gray-900 dark:text-white">{{ getCalculatedStock(product) }}</p>
                        </div>
                        <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Disponible</p>
                            <p class="m-0 mt-1 text-2xl font-light leading-none tracking-tight text-accent-green-strong">{{ getAvailableStock(product) }}</p>
                        </div>
                        <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Apartados / reservas</p>
                            <p class="m-0 mt-1 text-2xl font-light leading-none tracking-tight text-accent-purple-strong">{{ getCalculatedReserved(product) }}</p>
                        </div>
                        <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Ubicación (pasillo)</p>
                            <p class="m-0 mt-2 truncate text-sm font-medium text-gray-900 dark:text-white" :title="product.location">
                                {{ hasVariants(product) ? 'Múltiples' : (product.location || 'No asignada') }}
                            </p>
                        </div>
                    </div>
                </FormSectionCard>


                <FormSectionCard v-if="hasVariants(product)"
                    title="Variantes registradas"
                    description="Precio final y existencias por combinación.">
                    <template #action>
                        <span class="rounded-full bg-accent-blue-soft px-2.5 py-1 text-2xs font-bold uppercase tracking-widest text-accent-blue-strong">
                            {{ getVariants(product).length }}
                        </span>
                    </template>

                    <ul class="custom-scrollbar m-0 flex max-h-96 list-none flex-col gap-2 overflow-y-auto p-0 pr-1">
                        <li v-for="variant in getVariants(product)" :key="variant.id"
                            class="rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <Tag v-for="(val, key) in variant.attributes" :key="key"
                                    :value="`${key}: ${val}`" severity="secondary" :pt="tagPt" />
                            </div>

                            <div class="mt-3 flex items-end justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="m-0 text-base font-medium leading-none tracking-tight text-gray-900 dark:text-white">
                                        {{ getVariantPrice(variant) }}
                                    </p>
                                    <p class="m-0 mt-2 truncate font-mono text-2xs text-gray-500 dark:text-gray-400">
                                        SKU: {{ variant.sku || variant.sku_suffix || 'N/A' }}
                                    </p>
                                    <p v-if="variant.location" class="m-0 mt-1 flex items-center gap-1 truncate text-2xs text-gray-500 dark:text-gray-400">
                                        <i class="pi pi-map-marker !text-3xs" aria-hidden="true"></i>{{ variant.location }}
                                    </p>
                                </div>

                                <dl class="m-0 flex shrink-0 items-end gap-4">
                                    <div class="text-right">
                                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Físico</dt>
                                        <dd class="m-0 mt-1 font-mono text-sm text-gray-900 dark:text-white">{{ variant.current_stock || 0 }}</dd>
                                    </div>
                                    <div class="text-right">
                                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Disp.</dt>
                                        <dd class="m-0 mt-1 font-mono text-sm font-semibold"
                                            :class="getVariantAvailable(variant) > 0 ? 'text-accent-green-strong' : 'text-red-600 dark:text-red-400'">
                                            {{ getVariantAvailable(variant) }}
                                        </dd>
                                    </div>
                                    <div v-if="variant.reserved_stock > 0" class="text-right">
                                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Reser.</dt>
                                        <dd class="m-0 mt-1 font-mono text-sm text-accent-purple-strong">{{ variant.reserved_stock }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </li>
                    </ul>
                </FormSectionCard>
            </template>
        </div>

        <!-- Acciones fijas del drawer -->
        <div class="border-t border-gray-200 bg-white p-4 dark:border-[#3a3a3a] dark:bg-[#232323] md:p-6">
            <Button label="Ver detalles completos"
                icon="pi pi-eye"
                rounded
                fluid
                :disabled="!canSeeDetails"
                @click="$emit('goToDetails', product.id)" />
        </div>
    </div>
</template>

