<script setup>
import { ref, computed } from 'vue';
import { Head, router, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import ManageStockModal from './Partials/ManageStockModal.vue';
import AdjustLayawayStockModal from './Partials/AdjustLayawayStockModal.vue';
import PrintModal from '@/Components/PrintModal.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { usePermissions } from '@/Composables';

import ProductOverviewCard from './Partials/ProductOverviewCard.vue';
import ProductInventoryCard from './Partials/ProductInventoryCard.vue';
import ProductPromotionsCard from './Partials/ProductPromotionsCard.vue';
import ProductStockHistoryCard from './Partials/ProductStockHistoryCard.vue';

const props = defineProps({
    product: Object,
    activities: Array,
    promotions: Array,
    availableTemplates: Array,
    activeLayaways: Array,
});

const confirm = useConfirm();
const { hasPermission } = usePermissions();

const hasOnlineStore = computed(() => usePage().props.auth.active_modules?.includes('module_online_store'));

const showManageStockModal = ref(false);
const showAdjustLayawayModal = ref(false);

// --- Label printing modal ---
const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

const openPrintModal = () => {
    printDataSource.value = {
        type: 'product',
        id: props.product.id
    };
    isPrintModalVisible.value = true;
};

// --- Product type helpers ---
const isVariantProduct = computed(() => props.product.product_attributes && props.product.product_attributes.length > 0);
const isComposite = computed(() => props.product.components && props.product.components.length > 0);

// --- Action menu ---
const actionMenu = ref(null);

const actionItems = ref([
    { label: 'Crear nuevo', icon: 'pi pi-plus', command: () => router.get(route('products.create')), visible: hasPermission('products.create') },
    { label: 'Editar', icon: 'pi pi-pencil', command: () => router.get(route('products.edit', props.product.id)), visible: hasPermission('products.edit') },
    { label: 'Agregar promoción', icon: 'pi pi-percentage', command: () => router.get(route('products.promotions.create', props.product.id)), visible: hasPermission('products.manage_promos') },
    { separator: true },
    { label: 'Entrada/salida stock', icon: 'pi pi-box', class: 'text-green-600', command: () => showManageStockModal.value = true, visible: hasPermission('products.manage_stock') && !isComposite.value },
    { separator: true },
    { label: 'Imprimir etiqueta', icon: 'pi pi-print', command: openPrintModal, visible: hasPermission('pos.access') },
    { separator: true },
    { label: 'Eliminar producto', icon: 'pi pi-trash', class: 'text-red-500', command: () => deleteProduct(), visible: hasPermission('products.delete') },
]);

const toggleActionMenu = (event) => {
    actionMenu.value.toggle(event);
};

const deleteProduct = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar "${props.product.name}"? Esta acción no se puede deshacer.`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('products.destroy', props.product.id));
        }
    });
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
</script>

<template>
    <Head :title="`Producto: ${product.name}`" />
    <AppLayout>
        <div class="mx-auto max-w-6xl space-y-5 p-4 md:p-6 lg:p-8">
            <header
                class="flex flex-col gap-5 rounded-3xl border border-gray-200 bg-white p-5 md:flex-row md:items-center md:justify-between md:p-6 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent-orange-soft text-accent-orange-strong">
                        <i class="pi pi-box !text-xl" aria-hidden="true"></i>
                    </div>

                    <div class="min-w-0">
                        <h1 class="m-0 truncate text-3xl font-light tracking-tight text-gray-900 md:text-4xl dark:text-white">
                            {{ product.name }}
                        </h1>

                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
                            <p class="m-0 flex items-center gap-2 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                <span class="h-1.5 w-1.5 rounded-full"
                                    :class="product.show_in_pos ? 'animate-pulse bg-accent-green-strong' : 'bg-gray-400 dark:bg-gray-600'"></span>
                                {{ product.show_in_pos ? 'Visible en POS' : 'Insumo interno' }}
                            </p>

                            <div class="flex items-center gap-2">
                                <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">Categoría</span>
                                <span class="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {{ product.category?.name || 'Sin categoría' }}
                                </span>
                            </div>

                            <div v-if="hasOnlineStore && product.show_online" class="flex items-center gap-2">
                                <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">Tienda en línea</span>
                                <span class="flex items-center gap-1 text-sm font-medium text-accent-green-strong">
                                    <span class="h-1.5 w-1.5 rounded-full bg-accent-green-strong" />
                                    Visible
                                </span>
                            </div>

                            <div v-if="hasOnlineStore && product.is_featured" class="flex items-center gap-2">
                                <i class="pi pi-star-fill !text-xs text-yellow-500" aria-hidden="true"></i>
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Destacado</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row md:shrink-0">
                    <Link :href="route('products.index')"
                        class="flex items-center justify-center gap-2 rounded-full px-4 py-2 text-sm font-semibold text-gray-600 no-underline transition-colors hover:text-accent-orange-strong dark:text-gray-400">
                        <i class="pi pi-arrow-left !text-xs" aria-hidden="true"></i>
                        Volver al catálogo
                    </Link>

                    <Button label="Opciones" icon="pi pi-chevron-down" iconPos="right" severity="secondary"
                        outlined @click="toggleActionMenu" class="w-full !rounded-full sm:w-auto" />
                    <Menu ref="actionMenu" :model="actionItems" :popup="true" />
                </div>
            </header>

            <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-12 lg:gap-5">
                <div class="lg:col-span-4 xl:col-span-3">
                    <ProductOverviewCard :product="product" :isComposite="isComposite" :isVariantProduct="isVariantProduct"
                        :hasPosAccess="hasPermission('pos.access')"
                        :canSeeCostPrice="hasPermission('products.see_cost_price')" @print="openPrintModal" />
                </div>

                <div class="space-y-4 lg:col-span-8 lg:space-y-5 xl:col-span-9">
                    <FormSectionCard v-if="product.description" title="Descripción del producto"
                        description="Texto visible para el cliente en el punto de venta y la tienda en línea.">
                        <div class="prose prose-sm prose-gray max-w-none leading-relaxed text-gray-700 dark:prose-invert dark:text-gray-300"
                            v-html="product.description"></div>
                    </FormSectionCard>

                    <FormSectionCard v-if="hasOnlineStore && product.show_online" title="Tienda en línea"
                        description="Ajustes con los que este producto se publica en tu tienda en línea.">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div class="flex flex-col gap-1">
                                <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">Estado</span>
                                <span class="flex items-center gap-1.5 text-sm font-medium text-gray-900 dark:text-white">
                                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-accent-green-strong" />
                                    Visible
                                </span>
                            </div>

                            <div class="flex flex-col gap-1">
                                <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">Precio en línea</span>
                                <span class="text-sm font-semibold text-gray-900 dark:text-white">
                                    {{ product.online_price ? formatCurrency(product.online_price) : 'Igual que POS' }}
                                </span>
                            </div>

                            <div class="flex flex-col gap-1">
                                <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">Destacado</span>
                                <span class="flex items-center gap-1.5 text-sm font-medium text-gray-900 dark:text-white">
                                    <i :class="product.is_featured ? 'pi pi-star-fill text-yellow-500' : 'pi pi-star text-gray-400'"
                                        class="!text-xs" aria-hidden="true"></i>
                                    {{ product.is_featured ? 'Sí' : 'No' }}
                                </span>
                            </div>

                            <div class="flex flex-col gap-1">
                                <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">Slug</span>
                                <span class="font-mono text-sm text-gray-900 dark:text-white">{{ product.slug || '—' }}</span>
                            </div>
                        </div>
                    </FormSectionCard>

                    <ProductInventoryCard :product="product" :isComposite="isComposite" :isVariantProduct="isVariantProduct"
                        :activeLayaways="activeLayaways"
                        :hasManageStockPermission="hasPermission('products.manage_stock')"
                        @adjust-stock="showManageStockModal = true"
                        @adjust-layaways="showAdjustLayawayModal = true" />

                    <ProductPromotionsCard :promotions="promotions"
                        :hasManagePromosPermission="hasPermission('products.manage_promos')" />

                    <ProductStockHistoryCard :activities="activities" />
                </div>
            </div>
        </div>

        <!-- Page modals -->
        <ManageStockModal v-if="product" :visible="showManageStockModal" :products="[product]"
            @update:visible="showManageStockModal = false" />

        <AdjustLayawayStockModal v-if="product" :visible="showAdjustLayawayModal" :product="product"
            @update:visible="showAdjustLayawayModal = false" />

        <PrintModal v-if="printDataSource" v-model:visible="isPrintModalVisible" :data-source="printDataSource"
            :available-templates="availableTemplates" />
    </AppLayout>
</template>