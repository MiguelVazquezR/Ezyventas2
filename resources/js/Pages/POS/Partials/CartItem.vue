<script setup>
import { ref, watch, computed } from 'vue';
import { usePermissions } from '@/Composables';
import { FireIcon, StarIcon } from '@heroicons/vue/24/solid';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import axios from 'axios';

const props = defineProps({
    item: Object,
    appliedCartPromoNames: {
        type: Set,
        default: () => new Set(),
    }
});

const confirm = useConfirm();
const toast = useToast();
const emit = defineEmits(['updateQuantity', 'updatePrice', 'removeItem']);
const { hasPermission } = usePermissions();

const quantity = ref(props.item.quantity);
const price = ref(props.item.price);
const isEditingPrice = ref(false);

// --- ESTADOS PARA MODAL DE PRECIO PERMANENTE ---
const isUpdatePriceModalVisible = ref(false);
const pendingPriceChange = ref(null);
const isUpdatingPricePermanent = ref(false);

// Observador para emitir cambios de cantidad (Soporte para Venta a Granel)
watch(quantity, (newQuantity) => {
    // Si es a granel, el mínimo permitido es 0.001, si no, es 1.
    const minQty = props.item.is_bulk ? 0.001 : 1;
    const validQuantity = Math.max(minQty, Number(newQuantity) || minQty);

    if (validQuantity !== props.item.quantity) {
        emit('updateQuantity', { itemId: props.item.cartItemId, quantity: validQuantity });
    }

    if (newQuantity < minQty && quantity.value !== minQty) {
        quantity.value = minQty;
    }
});

// Minimum quantity allowed for this line: bulk items accept fractions, the
// rest are sold in whole units.
const minQuantity = computed(() => (props.item.is_bulk ? 0.001 : 1));

// True while the decrement button can still lower the quantity. Once the line
// sits on that floor the button turns into a trash can.
const canDecreaseQuantity = computed(() => Number(quantity.value) > minQuantity.value);

// The icon travels as a prop (not as a slot) so InputNumber re-renders it every
// time the quantity crosses the minimum: a minus while the line can still be
// lowered, a trash can once it sits on the floor.
const decrementIconClass = computed(() => (canDecreaseQuantity.value
    ? 'pi pi-minus !text-2xs'
    : 'pi pi-trash !text-2xs text-red-500 dark:text-red-400'));

// PrimeVue decrements on mousedown, so by the time the click event fires the
// quantity already sits on the floor even when the user pressed the minus to
// go from 2 to 1. The intent is captured on pointerdown (which the browser
// dispatches before mousedown) and consumed on click, so the line is only
// removed when the press started with the line already at the minimum.
const isRemovalIntent = ref(false);

const captureDecrementIntent = () => {
    isRemovalIntent.value = !canDecreaseQuantity.value;
};

const handleDecrementClick = (event) => {
    // Keyboard activation arrives as a click with detail 0 and does not go
    // through pointerdown, so the current state is used as the intent instead.
    const isKeyboardActivation = event?.detail === 0;
    const shouldRemove = isRemovalIntent.value
        || (isKeyboardActivation && !canDecreaseQuantity.value);

    isRemovalIntent.value = false;

    if (shouldRemove) {
        emit('removeItem', props.item.cartItemId);
    }
};

// PrimeVue flags the decrement button as `.p-disabled` (pointer-events: none)
// once the minimum is reached. The trash can must stay clickable, so this
// state re-enables pointer events and drops the dimmed opacity.
const decrementButtonPt = computed(() => ({
    class: [
        '!w-7 !h-7 !px-0 transition-colors',
        canDecreaseQuantity.value ? null : '!pointer-events-auto !opacity-100',
    ],
    title: canDecreaseQuantity.value ? 'Disminuir cantidad' : 'Quitar del carrito',
    onPointerdown: captureDecrementIntent,
    onClick: handleDecrementClick,
}));

// INTERCEPTAR EL CAMBIO DE PRECIO
const applyPriceChange = (closeCallback) => {
    const validPrice = Math.max(0, price.value || 0);

    // El Inplace se cierra antes de pedir el alcance del cambio de precio.
    closeCallback?.();

    if (validPrice !== props.item.price) {
        pendingPriceChange.value = validPrice;
        isUpdatePriceModalVisible.value = true;
    } else {
        price.value = props.item.price;
        isEditingPrice.value = false;
    }
};

const cancelPriceEdit = () => {
    price.value = props.item.price;
    isEditingPrice.value = false;
    isUpdatePriceModalVisible.value = false;
    pendingPriceChange.value = null;
}

const confirmPriceForThisSaleOnly = () => {
    emit('updatePrice', { itemId: props.item.cartItemId, price: pendingPriceChange.value });
    isUpdatePriceModalVisible.value = false;
    isEditingPrice.value = false;
    pendingPriceChange.value = null;
};

const confirmPricePermanent = async () => {
    isUpdatingPricePermanent.value = true;
    try {
        await axios.post(route('products.update-price-pos'), {
            product_id: props.item.id,
            product_attribute_id: props.item.product_attribute_id || null,
            new_price: pendingPriceChange.value
        });

        emit('updatePrice', { itemId: props.item.cartItemId, price: pendingPriceChange.value });

        toast.add({ severity: 'success', summary: 'Catálogo actualizado', detail: 'El precio se ha modificado permanentemente en la base de datos.', life: 4000 });
    } catch (error) {
        console.error(error);
        toast.add({ severity: 'error', summary: 'Error al actualizar', detail: 'No se pudo guardar en el catálogo. Se aplicará solo a esta venta.', life: 4000 });
        emit('updatePrice', { itemId: props.item.cartItemId, price: pendingPriceChange.value });
    } finally {
        isUpdatingPricePermanent.value = false;
        isUpdatePriceModalVisible.value = false;
        isEditingPrice.value = false;
        pendingPriceChange.value = null;
    }
};

watch(() => props.item.quantity, (newVal) => {
    if (quantity.value !== newVal) {
        quantity.value = newVal;
    }
});

watch(() => props.item.price, (newVal) => {
    if (!isEditingPrice.value && price.value !== newVal) {
        price.value = newVal;
    }
});

const isItemDiscountApplied = computed(() => props.item.original_price && props.item.price < props.item.original_price);
const isCartPromoAppliedToItem = computed(() => {
    if (!props.item.promotions || props.item.promotions.length === 0) return false;
    return props.item.promotions.some(p => props.appliedCartPromoNames.has(p.name));
});

const isPromoActive = computed(() => isItemDiscountApplied.value || isCartPromoAppliedToItem.value);
const isTierPriceActive = computed(() => props.item.isTierPrice === true);

const canEditPrice = computed(() => {
     if (hasPermission('pos.edit_prices')) return true;
     return isEditingPrice.value && props.item.isManualPrice;
});

const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN'
    }).format(value || 0);
};

const promoPopover = ref();
const togglePromoPopover = (event) => {
    promoPopover.value.toggle(event);
};

const getPromotionSummary = (promo) => {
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
            return `Compra ${rule.value} y llévate ${effect.value} gratis.`;
        }
        case 'BUNDLE_PRICE': {
            const effect = promo.effects.find(e => e.type === 'SET_PRICE');
             if (!effect || promo.rules.length === 0) return promo.description || 'Promoción de paquete.';
            const productCount = promo.rules.filter(r => r.type === 'REQUIRES_PRODUCT' && r.itemable).length;
            return `Paquete (${productCount} prod.) por ${formatCurrency(effect.value)}.`;
        }
        default:
            return promo.description || 'Promoción especial.';
    }
};

const confirmRemoveItem = (event, itemId) => {
    confirm.require({
        target: event.currentTarget,
        message: '¿Estás seguro de que quieres eliminar este artículo?',
        group: 'cart-item-delete',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
           emit('removeItem', itemId)
        }
    });
};
</script>

<template>
    <div class="relative overflow-hidden rounded-2xl border border-gray-100 bg-gray-50 transition-all group hover:border-gray-200 dark:border-[#3a3a3a] dark:bg-[#1a1a1a] dark:hover:border-gray-600">
        <!-- INFORMACIÓN DEL PRODUCTO -->
        <div class="flex gap-3 p-3">
            <!-- Imagen del Producto -->
            <div class="w-14 h-14 rounded-xl bg-product-image dark:bg-[#232323] border border-gray-100 dark:border-[#2a2a2a] p-1 flex items-center justify-center flex-shrink-0">
                <img :src="item.image" :alt="item.name" class="w-full h-full object-contain drop-shadow-sm">
            </div>

            <!-- Nombre, variantes y precio -->
            <div class="flex min-w-0 flex-grow flex-col justify-center gap-0.5 pr-6">
                <p class="font-medium text-sm leading-tight text-gray-900 dark:text-white m-0 line-clamp-2" :title="item.name">
                    {{ item.name }}
                </p>

                <!-- Mostrar Variantes Seleccionadas (Oculto si no tiene) -->
                <p class="text-3xs uppercase tracking-widest text-gray-400 dark:text-gray-500 m-0 truncate"
                    v-if="item.selectedVariant && Object.keys(item.selectedVariant).length > 0">
                    <span v-for="(value, key, index) in item.selectedVariant" :key="key">
                        <span class="font-bold">{{ key }}</span>: {{ value }}{{ index <
                            Object.keys(item.selectedVariant).length - 1 ? ' / ' : '' }} </span>
                </p>

                <!-- Precio unitario editable en sitio -->
                <Inplace v-if="hasPermission('pos.edit_prices')"
                    :disabled="isTierPriceActive && !item.isManualPrice"
                    @open="isEditingPrice = true"
                    @close="cancelPriceEdit"
                    :pt="{
                        root: { class: 'w-fit' },
                        display: { class: '!p-0 !bg-transparent' },
                        content: { class: '!p-0 !bg-transparent' }
                    }">
                    <template #display>
                        <span class="flex cursor-pointer items-center gap-1.5 text-xs tabular-nums"
                            v-tooltip.bottom="isTierPriceActive ? 'Editar precio (anula mayoreo)' : 'Editar precio unitario'">
                            <del v-if="isItemDiscountApplied" class="text-3xs text-gray-400">{{ formatCurrency(item.original_price) }}</del>
                            <span class="m-0"
                                :class="isItemDiscountApplied || isTierPriceActive ? 'font-bold text-gray-900 dark:text-gray-200' : 'text-gray-600 dark:text-gray-400'">
                                {{ formatCurrency(item.price) }}
                                <span v-if="item.is_bulk" class="text-3xs font-normal text-gray-400">/ {{ item.measure_unit || 'Ud' }}</span>
                            </span>
                            <StarIcon v-if="isTierPriceActive" class="size-3.5 text-amber-500" v-tooltip.bottom="'Precio de mayoreo aplicado'" />
                            <i class="pi pi-pencil !text-3xs text-gray-400"></i>
                        </span>
                    </template>

                    <template #content="{ closeCallback }">
                        <div class="mt-1 flex items-center gap-1">
                            <InputNumber placeholder="$0.00" v-model.number="price" mode="currency" currency="MXN"
                                locale="es-MX"
                                :pt="{ input: { root: { class: '!w-24 !h-8 !text-xs' } } }"
                                @keyup.enter="applyPriceChange(closeCallback)" @keyup.esc="closeCallback()" />
                            <Button icon="pi pi-check" rounded size="small" aria-label="Aplicar precio"
                                @click="applyPriceChange(closeCallback)" />
                            <Button icon="pi pi-times" rounded size="small" severity="secondary" aria-label="Cancelar"
                                @click="closeCallback()" />
                        </div>
                    </template>
                </Inplace>

                <!-- Precio de solo lectura (sin permiso de edición) -->
                <div v-else class="flex items-center gap-1.5 text-xs tabular-nums">
                    <del v-if="isItemDiscountApplied" class="text-3xs text-gray-400">{{ formatCurrency(item.original_price) }}</del>
                    <span class="m-0"
                        :class="isItemDiscountApplied || isTierPriceActive ? 'font-bold text-gray-900 dark:text-gray-200' : 'text-gray-600 dark:text-gray-400'">
                        {{ formatCurrency(item.price) }}
                        <span v-if="item.is_bulk" class="text-3xs font-normal text-gray-400">/ {{ item.measure_unit || 'Ud' }}</span>
                    </span>
                    <StarIcon v-if="isTierPriceActive" class="size-3.5 text-amber-500" v-tooltip.bottom="'Precio de mayoreo aplicado'" />
                </div>
            </div>
        </div>

        <!-- SEPARADOR: CANTIDAD, PROMOCIONES Y TOTAL (fondo blanco) -->
        <div class="flex items-center justify-between gap-2 border-t border-gray-200 bg-white px-3 py-2 dark:border-[#3a3a3a] dark:bg-[#232323]">
            <!-- Input de Cantidad (Estilo Integrado) -->
            <div class="flex items-center gap-1.5 flex-shrink-0">
                <InputNumber v-model="quantity" fluid showButtons buttonLayout="horizontal"
                    :min="minQuantity"
                    :maxFractionDigits="item.is_bulk ? 3 : 0"
                    :step="item.is_bulk ? 0.25 : 1"
                    incrementIcon="pi pi-plus !text-2xs"
                    :decrementIcon="decrementIconClass"
                    :pt="{
                        root: { class: 'h-7 max-w-[8.5rem] flex-shrink-0' },
                        input: { root: { class: 'min-w-0 !w-8 md:!w-10 !h-7 !text-center !text-2xs !font-bold !p-0' } },
                        incrementButton: { class: '!w-7 !h-7 !px-0 transition-colors' },
                        decrementButton: decrementButtonPt
                    }"
                />
                <span v-if="item.is_bulk" class="text-3xs font-bold text-gray-500 uppercase tracking-widest">
                    {{ item.measure_unit || 'UD' }}
                </span>
            </div>

            <!-- Total de Línea y Promociones -->
            <div class="flex items-center gap-2">
                <div v-if="item.promotions && item.promotions.length > 0">
                    <button @click="togglePromoPopover($event)" class="bg-transparent border-none p-0 cursor-pointer flex items-center justify-center" v-tooltip.bottom="'Ver promociones activas'">
                        <FireIcon class="size-4"
                            :class="isPromoActive ? 'text-red-500 animate-pulse' : 'text-gray-400 dark:text-gray-600'" />
                    </button>
                    <Popover ref="promoPopover">
                        <div class="p-4 w-60">
                            <h4 class="font-medium text-sm mb-3 border-b border-gray-100 dark:border-[#3a3a3a] pb-2 m-0 text-gray-900 dark:text-white tracking-tight">Promociones disponibles</h4>
                            <div class="space-y-3 max-h-48 overflow-y-auto custom-scrollbar pr-1">
                                <div v-for="promo in item.promotions" :key="promo.name">
                                    <p class="text-2xs font-bold uppercase tracking-widest text-gray-800 dark:text-gray-200 m-0 mb-1">{{ promo.name }}</p>
                                    <p class="text-xs text-gray-600 dark:text-gray-400 m-0 leading-tight">{{ getPromotionSummary(promo) }}</p>
                                </div>
                            </div>
                        </div>
                    </Popover>
                </div>
                <!-- Total en la partida -->
                <p class="font-light tracking-tight text-lg text-gray-900 dark:text-white m-0 leading-none">
                    {{ formatCurrency(item.price * quantity) }}
                </p>
            </div>
        </div>

        <!-- Botón Eliminar (Integrado y discreto) -->
        <button @click="confirmRemoveItem($event, item.cartItemId)"
            class="absolute top-2 right-2 w-7 h-7 rounded-full bg-white dark:bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 hover:border-red-200 dark:hover:border-red-900/50 transition-all duration-300 flex items-center justify-center shadow-sm"
            aria-label="Eliminar artículo" v-tooltip.left="'Quitar'">
            <i class="pi pi-times !text-2xs"></i>
        </button>
    </div>

    <!-- Modales Globales del Componente -->
    <ConfirmPopup group="cart-item-delete" />

    <!-- DIALOGO: ALCANCE DE EDICIÓN DE PRECIO -->
    <Dialog v-model:visible="isUpdatePriceModalVisible" modal header="Cambio de precio"
        class="w-full max-w-sm"
        @hide="cancelPriceEdit"
        :pt="{
            root: { class: 'overflow-hidden' },
            header: { class: 'px-6 py-5' },
            title: { class: 'text-xl font-light tracking-tight m-0' },
            content: { class: 'px-6 py-5' }
        }">

        <div class="mb-6 bg-blue-50 dark:bg-blue-900/10 p-4 rounded-2xl border border-blue-100 dark:border-blue-900/30">
            <p class="text-sm text-blue-800 dark:text-blue-200 m-0 leading-relaxed text-center">
                Nuevo precio: <strong class="text-2xl font-light block mt-1">{{ formatCurrency(pendingPriceChange) }}</strong>
            </p>
        </div>

        <p class="text-sm text-gray-600 dark:text-gray-400 mb-6 text-center">
            ¿Deseas aplicar este precio solo para esta venta o actualizar el catálogo de forma permanente?
        </p>

        <div class="flex flex-col gap-3">
            <Button label="Solo para esta venta" icon="pi pi-receipt" severity="primary" @click="confirmPriceForThisSaleOnly" class="!uppercase !tracking-widest !text-2xs !font-bold !py-3" />

            <Button
                v-if="hasPermission('products.edit')"
                label="Actualizar catálogo permanente"
                icon="pi pi-database"
                severity="secondary"
                @click="confirmPricePermanent"
                :loading="isUpdatingPricePermanent"
                class="!uppercase !tracking-widest !text-2xs !font-bold !py-3"
            />

            <Button label="Cancelar" severity="secondary" text @click="cancelPriceEdit" class="!uppercase !tracking-widest !text-2xs !font-bold" />
        </div>

        <p v-if="!hasPermission('products.edit')" class="text-2xs uppercase tracking-widest text-orange-500 text-center mt-4 mb-0 flex items-center justify-center gap-1">
            <i class="pi pi-lock !text-3xs"></i> Sin permisos de edición maestra
        </p>
    </Dialog>
</template>