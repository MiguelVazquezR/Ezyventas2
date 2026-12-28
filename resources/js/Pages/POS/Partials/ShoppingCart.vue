<script setup>
import { ref, computed, watch } from 'vue';
import { useConfirm } from "primevue/useconfirm";
import CartItem from './CartItem.vue';
import CreateCustomerModal from '@/Components/CreateCustomerModal.vue';
import PaymentModal from '@/Components/PaymentModal.vue';
import CartDiscountModal from './CartDiscountModal.vue';
import GiftCardRedeemModal from '@/Components/GiftCards/GiftCardRedeemModal.vue';
import axios from 'axios';

const props = defineProps({
    items: Array,
    client: Object,
    customers: Array,
    defaultCustomer: Object,
    activePromotions: Array,
    loading: { type: Boolean, default: false },
    paymentModalVisible: { type: Boolean, default: false },
    posMode: { type: String, default: 'retail' },
    // Identifier of a comanda. The mobile terminal captures it in its own cart,
    // so the panel mirrors it and hands the edits back through `update:guestName`.
    guestName: { type: String, default: '' },
    // The mobile terminal already lists the lines in its own cart, so the summary
    // drawer only prints the concepts, the total and the payment buttons.
    showItems: { type: Boolean, default: true },
    // Gift card entry point: hidden when the cashier cannot redeem them.
    canRedeemGiftCards: { type: Boolean, default: true },
});

const emit = defineEmits([
    'updateQuantity', 'updatePrice', 'removeItem', 'clearCart',
    'selectCustomer', 'customerCreated', 'saveCart', 'checkout',
    'open-payment-modal', 'close-payment-modal',
    'open-order-modal', 'update:guestName'
]);

const confirm = useConfirm();

/**
 * The clear cart confirmation is anchored to whatever element triggered it, so
 * the trash button and the F10 shortcut land on the same popup.
 *
 * @param {HTMLElement|null} target
 */
const requireConfirmation = (target) => {
    if (!target) return;

    confirm.require({
        target,
        group: 'cart-actions',
        message: '¿Estás seguro de que quieres limpiar el carrito?',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, limpiar',
        rejectLabel: 'Cancelar',
        accept: () => emit('clearCart'),
    });
};

const clearCartButton = ref(null);
const customerSearch = ref(null);
const clearCustomerButton = ref(null);

const isCreateCustomerModalVisible = ref(false);
const isModeHelpVisible = ref(false);
const customerInfoPopover = ref(); // <--- Referencia para el Popover del cliente

const toggleCustomerInfo = (event) => {
    customerInfoPopover.value.toggle(event);
};

// --- Ficha rápida del cliente (saldos, apartados y pedidos) ---
// The popover reads a fresh snapshot every time it opens, so a sale or a
// layaway created somewhere else never leaves stale numbers on screen.
const customerSummary = ref(null);
const isLoadingCustomerSummary = ref(false);

const loadCustomerSummary = async () => {
    const customerId = props.client?.id;

    if (!customerId) return;

    isLoadingCustomerSummary.value = true;

    try {
        const { data } = await axios.get(route('pos.customers.summary', customerId));
        customerSummary.value = data;
    } catch (error) {
        console.error('Error cargando el resumen del cliente:', error);
        customerSummary.value = null;
    } finally {
        isLoadingCustomerSummary.value = false;
    }
};

// The snapshot belongs to a single customer: switching empties it so the
// popover never renders the numbers of the previous one.
watch(() => props.client?.id, () => {
    customerSummary.value = null;
});

const emptySummaryGroup = () => ({ count: 0, pending_amount: 0, next_expiration_date: null });

const layawaysSummary = computed(() => customerSummary.value?.layaways ?? emptySummaryGroup());
const counterOrdersSummary = computed(() => customerSummary.value?.counter_orders ?? emptySummaryGroup());
const customerBalance = computed(() => customerSummary.value?.balance ?? Number(props.client?.balance || 0));
const customerAvailableCredit = computed(() => customerSummary.value?.available_credit ?? Number(props.client?.available_credit || 0));

// --- Lógica de Modo Comandas ---
// The local ref stays the source of truth of the panel, but it mirrors the value
// the mobile terminal captured in its own cart, so both screens never disagree.
const guestName = ref(props.guestName || '');
const isEditingGuestName = ref(false);

watch(() => props.guestName, (value) => {
    if ((value || '') !== guestName.value) guestName.value = value || '';
});

watch(guestName, (value) => {
    if (value !== props.guestName) emit('update:guestName', value);
});

watch(() => props.items, (newItems) => {
    if (newItems.length === 0) {
        guestName.value = '';
        isEditingGuestName.value = false;
        resetDiscount();
        resetGiftCard();
    }
});

// --- Lógica de AutoComplete ---
const selectedCustomerModel = ref(props.client);
const filteredCustomers = ref([]);
const isSearchingCustomer = ref(false);
// True while the panel lists the regulars instead of a typed search, so the
// header can explain why those customers are on top.
const isListingTopCustomers = ref(false);

watch(() => props.client, (newVal) => {
    selectedCustomerModel.value = newVal;
}, { immediate: true });

const searchCustomer = async (event) => {
    const query = String(event.query ?? '').trim();
    isListingTopCustomers.value = query === '';
    isSearchingCustomer.value = true;
    try {
        const response = await axios.get(route('pos.customers.search'), { params: { query } });
        filteredCustomers.value = response.data;
    } catch (error) {
        console.error("Error buscando clientes:", error);
        filteredCustomers.value = [];
    } finally {
        isSearchingCustomer.value = false;
    }
};

/** "3 ventas" / "1 venta" under the customer name of the quick list. */
const salesLabel = (count) => `${count} ${Number(count) === 1 ? 'venta' : 'ventas'}`;

const onCustomerSelect = (event) => {
    emit('selectCustomer', event.value);
};

const clearCustomer = () => {
    selectedCustomerModel.value = null;
    emit('selectCustomer', null);
};

const displayedCustomer = computed(() => props.client || props.defaultCustomer);

const handleCustomerCreated = (newCustomer) => {
    emit('customerCreated', newCustomer);
    selectedCustomerModel.value = newCustomer;
};

// --- Cálculos del Carrito ---
const itemsDiscount = computed(() => {
    return props.items.reduce((total, item) => {
        const basePrice = item.original_price ?? item.price;
        const discountPerItem = basePrice - item.price;
        return total + (discountPerItem * item.quantity);
    }, 0);
});

const cartLevelDiscounts = computed(() => {
    const applied = [];
    if (!props.activePromotions || props.items.length === 0) return applied;

    props.activePromotions.forEach(promo => {
        if (promo.type === 'BOGO') {
            const rule = promo.rules.find(r => r.type === 'REQUIRES_PRODUCT_QUANTITY');
            const effect = promo.effects.find(e => e.type === 'FREE_ITEM');
            if (!rule || !effect) return;

            const itemInCart = props.items.find(i => i.id === rule.itemable_id);
            if (itemInCart && itemInCart.quantity >= parseInt(rule.value, 10)) {
                const freeItemInCart = props.items.find(i => i.id === effect.itemable_id);
                if (freeItemInCart) {
                    const timesApplied = Math.floor(itemInCart.quantity / parseInt(rule.value, 10));
                    const actualFreeQty = Math.min(timesApplied * parseInt(effect.value, 10), freeItemInCart.quantity);
                    if (actualFreeQty > 0) {
                        applied.push({ name: promo.name, amount: freeItemInCart.price * actualFreeQty });
                    }
                }
            }
        }
        if (promo.type === 'BUNDLE_PRICE') {
            const rules = promo.rules.filter(r => r.type === 'REQUIRES_PRODUCT');
            const effect = promo.effects.find(e => e.type === 'SET_PRICE');
            if (rules.length > 0 && effect) {
                const canApplyBundleTimes = rules.reduce((minTimes, rule) => {
                    const itemInCart = props.items.find(cartItem => cartItem.id === rule.itemable_id);
                    const requiredQty = parseInt(rule.value, 10);
                    if (!itemInCart || itemInCart.quantity < requiredQty) return 0;
                    return Math.min(minTimes, Math.floor(itemInCart.quantity / requiredQty));
                }, Infinity);

                if (canApplyBundleTimes > 0 && canApplyBundleTimes !== Infinity) {
                    const originalBundlePrice = rules.reduce((sum, rule) => {
                        const item = props.items.find(cartItem => cartItem.id === rule.itemable_id);
                        const basePrice = item.original_price ?? item.price;
                        return sum + basePrice * parseInt(rule.value, 10);
                    }, 0);
                    const bundleSetPrice = parseFloat(effect.value);
                    const discountAmountPerBundle = originalBundlePrice - bundleSetPrice;
                    if (discountAmountPerBundle > 0) {
                        applied.push({ name: promo.name, amount: discountAmountPerBundle * canApplyBundleTimes });
                    }
                }
            }
        }
    });
    return applied;
});

const appliedCartPromoNames = computed(() => new Set(cartLevelDiscounts.value.map(d => d.name)));
const cartDiscountAmount = computed(() => cartLevelDiscounts.value.reduce((sum, promo) => sum + promo.amount, 0));
const subtotal = computed(() => props.items.reduce((total, item) => total + ((item.original_price ?? item.price) * item.quantity), 0));

// --- Order level discount ---
// The cashier types either an amount or a percentage. A percentage is resolved
// against the live subtotal, so the money value follows the cart when a line is
// added or removed; either way it never exceeds the subtotal.
const isDiscountModalVisible = ref(false);
const discount = ref({ mode: 'amount', value: 0 });

const roundMoney = (amount) => Math.round((Number(amount) || 0) * 100) / 100;

const manualDiscount = computed(() => {
    const numeric = Number(discount.value.value) || 0;

    if (discount.value.mode === 'percent') {
        return Math.min(roundMoney(subtotal.value * (numeric / 100)), subtotal.value);
    }

    return Math.min(roundMoney(numeric), subtotal.value);
});

/** Reminder of what the cashier typed ("10 %"); the amount is already on screen. */
const discountLabel = computed(() => {
    if (discount.value.mode !== 'percent' || !Number(discount.value.value)) return '';

    return `${Number(discount.value.value)} %`;
});

/** Opens the discount dialog, never over an empty cart. */
const openDiscountModal = () => {
    if (!hasItems.value) return;

    isDiscountModalVisible.value = true;
};

const applyDiscount = (nextDiscount) => {
    discount.value = { mode: nextDiscount.mode, value: nextDiscount.value };
};

const resetDiscount = () => {
    discount.value = { mode: 'amount', value: 0 };
};

// --- Gift card ---
// The card is money the customer already paid for, so it discounts the sale
// like a payment. Like the cart discount, it is capped by what the cart still
// owes and the server recalculates the same amount on checkout.
const isGiftCardModalVisible = ref(false);
const giftCard = ref(null);

const resetGiftCard = () => {
    giftCard.value = null;
};

const openGiftCardModal = () => {
    if (!hasItems.value) return;

    isGiftCardModalVisible.value = true;
};

const applyGiftCard = (card) => {
    giftCard.value = card;
};

const totalDiscount = computed(() => itemsDiscount.value + cartDiscountAmount.value + manualDiscount.value);

// What the sale still owes before the gift card: the ceiling of the card.
const payableBeforeGiftCard = computed(() => Math.max(roundMoney(subtotal.value - totalDiscount.value), 0));

const giftCardDiscount = computed(() => {
    if (!giftCard.value) return 0;

    const available = Number(giftCard.value.applied_amount ?? giftCard.value.balance) || 0;

    return Math.min(roundMoney(available), payableBeforeGiftCard.value);
});

const total = computed(() => roundMoney(subtotal.value - totalDiscount.value - giftCardDiscount.value));

// True when the cart carries any discount, so the concepts block can render.
// Every concept is printed once: the cart discount the cashier created, the
// catalog level discounts and the automatic promotions.
const hasAppliedDiscounts = computed(() => {
    return manualDiscount.value > 0
        || itemsDiscount.value > 0
        || cartLevelDiscounts.value.length > 0
        || giftCardDiscount.value > 0;
});

const handlePaymentSubmit = (paymentData) => {
    emit('checkout', {
        ...paymentData,
        subtotal: subtotal.value,
        total: total.value,
        total_discount: totalDiscount.value,
        guest_name: guestName.value,
        gift_card_code: giftCard.value?.code ?? null
    });
};

const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value || 0);
};

/** Day and month of a `YYYY-MM-DD` date, as printed in the customer popover. */
const formatShortDate = (value) => {
    if (!value) return '';

    return new Intl.DateTimeFormat('es-MX', { day: '2-digit', month: '2-digit' })
        .format(new Date(`${value}T00:00:00`));
};

// --- Shortcuts API (F12, F8, F10 and F3) ---
//
// The POS page calls these through a template ref, so every shortcut runs the
// exact same code path as the button next to it.

const hasItems = computed(() => (props.items?.length ?? 0) > 0);

/** F12: opens the payment modal, never over an empty cart. */
const requestCheckout = () => {
    if (!hasItems.value) return;
    emit('open-payment-modal');
};

/** F8: holds the current sale using the same payload as the clock button. */
const requestHoldSale = () => {
    if (!hasItems.value) return;
    emit('saveCart', { total: total.value });
};

/** F10: asks for confirmation before wiping the cart. */
const requestClearCart = () => {
    if (!hasItems.value) return;
    requireConfirmation(clearCartButton.value?.$el ?? null);
};

/**
 * F3: focuses the customer selector. When a customer is already attached the
 * search box is not rendered, so it focuses the button that removes it.
 */
const focusCustomerSelector = () => {
    const searchInput = customerSearch.value?.querySelector('input');

    if (searchInput) {
        searchInput.focus();
        searchInput.select?.();

        return;
    }

    clearCustomerButton.value?.$el?.focus?.();
};

defineExpose({ requestCheckout, requestHoldSale, requestClearCart, focusCustomerSelector });
</script>

<template>
    <div class="h-full" data-tour="pos-cart">
        <ConfirmPopup group="cart-actions"></ConfirmPopup>

        <div class="bg-white dark:bg-[#232323] p-4 lg:px-5 lg:py-4 rounded-3xl shadow-sm border border-gray-100 dark:border-[#3a3a3a] h-full flex flex-col transition-colors">

            <!-- HEADER DEL CARRITO (Más compacto) — oculto en el cajón de resumen, ahí sólo van totales y cobro -->
            <div v-if="showItems" class="flex justify-between items-center pb-3 mb-2 border-b border-gray-100 dark:border-[#3a3a3a]">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-primary-50 dark:bg-primary-900/30 flex items-center justify-center text-primary-500">
                        <i class="pi" :class="posMode === 'retail' ? 'pi-shopping-cart !text-sm' : 'pi-receipt !text-sm'"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-light tracking-tight text-gray-900 dark:text-white m-0 leading-tight">
                            {{ posMode === 'retail' ? 'Carrito' : 'Comanda' }}
                        </h2>
                        <p class="text-3xs text-gray-400 uppercase tracking-widest m-0 flex items-center gap-1 cursor-pointer hover:text-primary-500 transition-colors" @click="isModeHelpVisible = true">
                            Modo activo <i class="pi pi-question-circle !text-3xs"></i>
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Button @click="$emit('saveCart', { total: total })" :disabled="items.length === 0"
                        icon="pi pi-clock" rounded severity="secondary"
                        v-tooltip.bottom="'Poner venta en espera (F8)'"
                        class="!w-8 !h-8" />
                    <Button @click="requireConfirmation($event.currentTarget)" :disabled="items.length === 0"
                        ref="clearCartButton"
                        icon="pi pi-trash" rounded severity="danger"
                        v-tooltip.bottom="'Limpiar carrito (F10)'"
                        class="!w-8 !h-8" />
                </div>
            </div>

            <!-- SELECTOR DE CLIENTE O COMANDA -->
            <div class="mb-3" data-tour="pos-customer">
                <template v-if="posMode === 'retail'">

                    <!-- Búsqueda si no hay cliente seleccionado -->
                    <div v-if="!client" ref="customerSearch" class="flex items-center gap-2 mb-1">
                        <IconField iconPosition="left" class="w-full">
                            <InputIcon v-if="!isSearchingCustomer" class="pi pi-user-plus"></InputIcon>
                            <InputIcon v-else class="pi pi-spin pi-spinner font-bold"></InputIcon>

                            <AutoComplete v-model="selectedCustomerModel" :suggestions="filteredCustomers"
                                @complete="searchCustomer" @option-select="onCustomerSelect" optionLabel="name" forceSelection
                                placeholder="Buscar cliente por nombre o teléfono" class="w-full" :delay="400"
                                :emptyMessage="isSearchingCustomer ? 'Cargando clientes…' : 'No se encontraron clientes'"
                                showEmptyMessage completeOnFocus fluid
                                :pt="{
                                    input: { root: { class: 'transition-colors !py-2 !pl-10 !text-sm' } },
                                    overlay: { 'data-tour': 'pos-customer-options' }
                                }">
                                <template #header>
                                    <p v-if="isListingTopCustomers && filteredCustomers.length > 0"
                                        class="m-0 px-3 pt-2 pb-1 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                        Clientes con más ventas
                                    </p>
                                </template>
                                <template #option="slotProps">
                                    <div class="flex flex-col py-1">
                                        <span class="font-medium text-sm text-gray-900 dark:text-gray-100 m-0">{{ slotProps.option.name }}</span>
                                        <span class="text-2xs text-gray-500 mt-0.5">
                                            {{ slotProps.option.phone }}
                                            <template v-if="Number(slotProps.option.sales_count) > 0"> · {{ salesLabel(slotProps.option.sales_count) }}</template>
                                        </span>
                                    </div>
                                </template>
                            </AutoComplete>
                        </IconField>

                        <Button @click="isCreateCustomerModalVisible = true" rounded icon="pi pi-plus"
                            severity="secondary" v-tooltip.bottom="'Nuevo cliente'" size="small"
                            />
                    </div>

                    <!-- Cliente Seleccionado: Tarjeta Ultra Compacta -->
                    <div v-if="displayedCustomer && client" class="bg-purple-50 dark:bg-purple-900/10 p-2 rounded-2xl border border-purple-100 dark:border-purple-900/30 flex items-center justify-between group">
                        <div class="flex items-center gap-2 overflow-hidden">
                            <Avatar :label="displayedCustomer.name.substring(0, 1)" shape="circle"
                                class="font-bold !w-7 !h-7 !text-xs !bg-accent-purple !text-white flex-shrink-0" />
                            <span class="font-medium text-sm text-gray-900 dark:text-gray-100 truncate m-0">{{ displayedCustomer.name }}</span>
                        </div>

                        <div class="flex items-center gap-1 flex-shrink-0">
                            <!-- Botón para ver información detallada (Popover) -->
                            <button @click="toggleCustomerInfo" class="text-2xs font-bold uppercase tracking-widest text-purple-600 dark:text-purple-400 bg-purple-100 dark:bg-purple-900/40 px-2 py-1.5 rounded-xl hover:bg-purple-200 dark:hover:bg-purple-900/60 transition-colors flex items-center gap-1">
                                Info <i class="pi pi-angle-down !text-3xs"></i>
                            </button>
                            <!-- Botón para remover cliente -->
                            <button @click="clearCustomer" ref="clearCustomerButton" class="w-7 h-7 rounded-full bg-white dark:bg-[#232323] text-gray-400 hover:text-red-500 border border-transparent group-hover:border-gray-200 dark:group-hover:border-[#3a3a3a] flex items-center justify-center transition-colors">
                                <i class="pi pi-times !text-2xs"></i>
                            </button>
                        </div>

                        <!-- Popover con Detalles Completos del Cliente -->
                        <Popover ref="customerInfoPopover" @show="loadCustomerSummary">
                            <div class="p-4 w-72">
                                <div class="mb-3 pb-2 border-b border-gray-100 dark:border-[#3a3a3a]">
                                    <p class="font-medium text-base text-gray-900 dark:text-white m-0">{{ displayedCustomer.name }}</p>
                                    <p class="text-xs text-gray-500 m-0 mt-0.5"><i class="pi pi-phone !text-2xs mr-1"></i>{{ displayedCustomer.phone }}</p>
                                </div>
                                <div class="space-y-3">
                                    <div class="flex justify-between items-end">
                                        <span class="text-2xs uppercase tracking-widest text-gray-500">Saldo a favor</span>
                                        <span class="font-light tracking-tight text-xl leading-none" :class="customerBalance >= 0 ? 'text-green-500' : 'text-red-500'">
                                            {{ formatCurrency(customerBalance) }}
                                        </span>
                                    </div>
                                    <div class="flex justify-between items-end">
                                        <span class="text-2xs uppercase tracking-widest text-gray-500">Crédito disp.</span>
                                        <span class="font-light tracking-tight text-xl leading-none text-blue-500">
                                            {{ formatCurrency(customerAvailableCredit) }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Trabajo abierto en la tienda: apartados y pedidos de mostrador -->
                                <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#3a3a3a] space-y-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="text-2xs uppercase tracking-widest text-gray-500 m-0">Apartados</p>
                                            <p class="text-3xs text-gray-500 m-0 mt-0.5">
                                                <template v-if="isLoadingCustomerSummary">Actualizando…</template>
                                                <template v-else-if="layawaysSummary.count > 0">
                                                    {{ formatCurrency(layawaysSummary.pending_amount) }} por pagar
                                                    <template v-if="layawaysSummary.next_expiration_date"> · vence {{ formatShortDate(layawaysSummary.next_expiration_date) }}</template>
                                                </template>
                                                <template v-else>Sin apartados activos</template>
                                            </p>
                                        </div>
                                        <i v-if="isLoadingCustomerSummary" class="pi pi-spin pi-spinner !text-2xs text-gray-400"></i>
                                        <span v-else class="font-light tracking-tight text-xl leading-none" :class="layawaysSummary.count > 0 ? 'text-orange-500' : 'text-gray-500'">
                                            {{ layawaysSummary.count }}
                                        </span>
                                    </div>

                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="text-2xs uppercase tracking-widest text-gray-500 m-0">Pedidos de mostrador</p>
                                            <p class="text-3xs text-gray-500 m-0 mt-0.5">
                                                <template v-if="isLoadingCustomerSummary">Actualizando…</template>
                                                <template v-else-if="counterOrdersSummary.count > 0">
                                                    {{ formatCurrency(counterOrdersSummary.pending_amount) }} por cobrar
                                                </template>
                                                <template v-else>Sin pedidos en curso</template>
                                            </p>
                                        </div>
                                        <i v-if="isLoadingCustomerSummary" class="pi pi-spin pi-spinner !text-2xs text-gray-400"></i>
                                        <span v-else class="font-light tracking-tight text-xl leading-none" :class="counterOrdersSummary.count > 0 ? 'text-purple-500' : 'text-gray-500'">
                                            {{ counterOrdersSummary.count }}
                                        </span>
                                    </div>
                                </div>

                                <div class="mt-4 pt-3 border-t border-gray-100 dark:border-[#3a3a3a]">
                                    <a :href="route('customers.show', client.id)" target="_blank" rel="noopener noreferrer"
                                        class="text-2xs text-primary-500 uppercase tracking-widest font-bold flex items-center gap-1 hover:underline w-fit">
                                        Ver perfil completo <i class="pi pi-arrow-up-right !text-3xs"></i>
                                    </a>
                                </div>
                            </div>
                        </Popover>
                    </div>
                </template>

                <template v-else>
                    <!-- MODO COMANDAS -->
                    <div v-if="!guestName || isEditingGuestName" class="mb-1 mt-1">
                        <IconField iconPosition="left" class="w-full">
                            <InputIcon class="pi pi-tag"></InputIcon>
                            <InputText v-model="guestName"
                             @focus="isEditingGuestName = true"
                                @blur="isEditingGuestName = false"
                                @keyup.enter="isEditingGuestName = false"
                                placeholder="Identificador (Ej. Mesa 3)..."
                                class="w-full transition-colors !py-2 !pl-10 !text-sm" />
                        </IconField>
                    </div>
                    <!-- Comanda Seleccionada: Tarjeta Ultra Compacta -->
                    <div v-else @click="isEditingGuestName = true" class="bg-orange-50 dark:bg-orange-900/10 p-2 rounded-2xl border border-orange-100 dark:border-orange-900/30 flex justify-between items-center group cursor-pointer hover:border-orange-300 dark:hover:border-orange-700 transition-colors" v-tooltip.top="'Clic para editar'">
                        <div class="flex items-center gap-2 overflow-hidden">
                            <div class="w-7 h-7 rounded-full bg-orange-200 dark:bg-orange-800 text-orange-700 dark:text-orange-300 flex items-center justify-center flex-shrink-0">
                                <i class="pi pi-receipt !text-xs"></i>
                            </div>
                            <span class="font-medium text-sm text-gray-900 dark:text-gray-100 truncate m-0">{{ guestName }}</span>
                        </div>
                        <button @click.stop="guestName = ''; isEditingGuestName = false" class="w-7 h-7 flex-shrink-0 rounded-full bg-white dark:bg-[#232323] text-gray-400 hover:text-red-500 border border-transparent group-hover:border-gray-200 dark:group-hover:border-[#3a3a3a] flex items-center justify-center transition-colors">
                            <i class="pi pi-times !text-2xs"></i>
                        </button>
                    </div>
                </template>
            </div>

            <!-- LISTA DE ITEMS (Ahora toma más espacio visual) -->
            <template v-if="showItems">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-2xs font-bold text-gray-400 uppercase tracking-widest m-0">Artículos en orden</span>
                    <Badge v-if="items.length > 0" :value="items.length" class="!text-2xs"></Badge>
                </div>

                <div class="flex-grow overflow-y-auto custom-scrollbar space-y-2 pr-1 -mr-1">
                    <div v-if="items.length === 0" class="flex flex-col items-center justify-center h-full text-center py-10 opacity-50">
                        <i class="pi pi-shopping-cart !text-4xl text-gray-300 dark:text-gray-600 mb-3"></i>
                        <p class="text-sm text-gray-500 dark:text-gray-400 m-0">Tu orden está vacía.</p>
                    </div>
                    <!-- El componente CartItem mantendrá su propia lógica, pero vivirá dentro de este contenedor estilizado -->
                    <CartItem v-for="item in items" :key="item.cartItemId" :item="item"
                        :applied-cart-promo-names="appliedCartPromoNames" @update-quantity="$emit('updateQuantity', $event)"
                        @update-price="$emit('updatePrice', $event)" @remove-item="$emit('removeItem', $event)" />
                </div>
            </template>

            <!-- ZONA DE TOTALES Y PAGO -->
            <div class="pt-3 border-t border-gray-100 dark:border-[#3a3a3a] flex flex-col gap-1"
                :class="showItems ? 'mt-3' : 'mt-auto'">

                <div class="flex justify-between items-center">
                    <span class="text-2xs uppercase tracking-widest text-gray-500">Subtotal</span>
                    <span class="text-sm tabular-nums text-gray-700 dark:text-gray-300">{{ formatCurrency(subtotal) }}</span>
                </div>

                <!--
                    Applied discounts: every concept is one bounded card, printed once,
                    so the cashier can tell what was added on purpose. The cart discount
                    is created by the modal (editable, removable); the rest come from the
                    catalog and are read only.
                -->
                <div v-if="hasAppliedDiscounts" class="flex flex-col gap-1.5">

                    <!-- Cart discount: click the label to edit it, the x removes it -->
                    <div v-if="manualDiscount > 0"
                        class="flex items-center justify-between gap-2 rounded-2xl border border-red-200 bg-red-50/60 pl-3 pr-1.5 py-1.5 dark:border-red-900/50 dark:bg-red-900/10">
                        <button type="button" @click="openDiscountModal" v-tooltip.right="'Editar descuento'"
                            class="flex min-w-0 items-center gap-2 text-left">
                            <i class="pi pi-percentage !text-2xs text-red-500"></i>
                            <span class="min-w-0">
                                <span class="block truncate text-2xs font-bold uppercase tracking-widest text-red-600 dark:text-red-400 m-0">
                                    Descuento{{ discountLabel ? ` (${discountLabel})` : '' }}
                                </span>
                                <span class="block text-3xs uppercase tracking-widest text-gray-500 dark:text-gray-400 m-0">Del carrito</span>
                            </span>
                        </button>

                        <div class="flex shrink-0 items-center gap-1">
                            <span class="text-sm font-bold tabular-nums text-red-500">-{{ formatCurrency(manualDiscount) }}</span>
                            <button type="button" @click="resetDiscount" aria-label="Quitar descuento"
                                v-tooltip.left="'Quitar descuento'"
                                class="flex h-6 w-6 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-red-100 hover:text-red-500 dark:hover:bg-red-900/30">
                                <i class="pi pi-times !text-3xs"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Gift card applied as a discount of the sale -->
                    <div v-if="giftCardDiscount > 0"
                        class="flex items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50/60 pl-3 pr-1.5 py-1.5 dark:border-emerald-900/50 dark:bg-emerald-900/10">
                        <span class="flex min-w-0 items-center gap-2 text-left">
                            <i class="pi pi-gift !text-2xs text-emerald-600 dark:text-emerald-400"></i>
                            <span class="min-w-0">
                                <span class="block truncate text-2xs font-bold uppercase tracking-widest text-emerald-700 dark:text-emerald-400 m-0">
                                    Tarjeta de regalo
                                </span>
                                <span class="block truncate font-mono text-3xs uppercase tracking-widest text-gray-500 dark:text-gray-400 m-0">
                                    {{ giftCard?.code }}
                                </span>
                            </span>
                        </span>

                        <div class="flex shrink-0 items-center gap-1">
                            <span class="text-sm font-bold tabular-nums text-emerald-600 dark:text-emerald-400">-{{ formatCurrency(giftCardDiscount) }}</span>
                            <button type="button" @click="resetGiftCard" aria-label="Quitar tarjeta de regalo"
                                v-tooltip.left="'Quitar tarjeta de regalo'"
                                class="flex h-6 w-6 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-emerald-100 hover:text-emerald-600 dark:hover:bg-emerald-900/30">
                                <i class="pi pi-times !text-3xs"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Line level discounts (volume prices, edited prices) -->
                    <div v-if="itemsDiscount > 0"
                        class="flex items-center justify-between gap-2 rounded-2xl border border-gray-100 bg-gray-50 px-3 py-1.5 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <span class="flex min-w-0 items-center gap-1.5 text-3xs uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            <i class="pi pi-tag !text-3xs"></i>
                            <span class="truncate">Descuento en artículos</span>
                        </span>
                        <span class="shrink-0 text-xs font-bold tabular-nums text-red-500">-{{ formatCurrency(itemsDiscount) }}</span>
                    </div>

                    <!-- Automatic promotions applied to the whole cart -->
                    <div v-for="promo in cartLevelDiscounts" :key="promo.name"
                        class="flex items-center justify-between gap-2 rounded-2xl border border-gray-100 bg-gray-50 px-3 py-1.5 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <span class="flex min-w-0 items-center gap-1.5 text-3xs uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            <i class="pi pi-sparkles !text-3xs"></i>
                            <span class="truncate">{{ promo.name }}</span>
                        </span>
                        <span class="shrink-0 text-xs font-bold tabular-nums text-red-500">-{{ formatCurrency(promo.amount) }}</span>
                    </div>
                </div>

                <!-- Entry point: hidden once the cart discount exists, its card replaces it -->
                <Button v-if="manualDiscount <= 0" type="button" severity="secondary" outlined @click="openDiscountModal"
                    :disabled="items.length === 0"
                    v-tooltip.top="'Agregar un descuento al carrito'"
                    class="group !flex !w-full !items-center !justify-between !gap-2 !px-3 !py-2 transition-colors disabled:!cursor-not-allowed disabled:!opacity-40">
                    <span class="m-0 flex items-center gap-2 text-2xs font-bold uppercase tracking-widest">
                        <i class="pi pi-percentage !text-2xs"></i>
                        Descuento
                    </span>
                    <span class="flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-3xs font-bold uppercase tracking-widest text-primary-500 shadow-sm transition-colors group-hover:bg-primary-500 group-hover:text-white dark:bg-[#232323]">
                        <i class="pi pi-plus !text-3xs"></i>
                        Agregar
                    </span>
                </Button>

                <!-- Entry point: the gift card pays like money, so it discounts the sale -->
                <Button v-if="canRedeemGiftCards && giftCardDiscount <= 0" type="button" severity="secondary" outlined
                    @click="openGiftCardModal" :disabled="items.length === 0"
                    v-tooltip.top="'Cobrar con una tarjeta de regalo'"
                    class="group !flex !w-full !items-center !justify-between !gap-2 !px-3 !py-2 transition-colors disabled:!cursor-not-allowed disabled:!opacity-40">
                    <span class="m-0 flex items-center gap-2 text-2xs font-bold uppercase tracking-widest">
                        <i class="pi pi-gift !text-2xs"></i>
                        Tarjeta de regalo
                    </span>
                    <span class="flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-3xs font-bold uppercase tracking-widest text-primary-500 shadow-sm transition-colors group-hover:bg-primary-500 group-hover:text-white dark:bg-[#232323]">
                        <i class="pi pi-plus !text-3xs"></i>
                        Aplicar
                    </span>
                </Button>

                <!-- Manual adjustment: a line ended up priced above its list price -->
                <div v-if="totalDiscount < 0"
                    class="flex items-center justify-between gap-2 rounded-2xl border border-orange-200 bg-orange-50/60 px-3 py-1.5 dark:border-orange-900/50 dark:bg-orange-900/10">
                    <span class="text-2xs uppercase tracking-widest font-bold text-orange-500">Ajuste manual</span>
                    <span class="text-sm font-bold tabular-nums text-orange-500">+{{ formatCurrency(-totalDiscount) }}</span>
                </div>

                <div class="flex justify-between items-end mt-1 pt-2 border-t border-gray-100 dark:border-[#3a3a3a]">
                    <span class="text-xs uppercase tracking-widest font-bold text-gray-400 mb-1">Total</span>
                    <span class="text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0 leading-none">
                        {{ formatCurrency(total) }}
                    </span>
                </div>

                <!-- BOTONES DE ACCIÓN -->
                <div class="flex gap-2 mt-4">
                    <Button
                        label="Pedido"
                        icon="pi pi-truck"
                        severity="secondary"
                        class="flex-1 transition-colors !text-xs !uppercase !tracking-widest !font-bold !py-3"
                        :disabled="items.length === 0"
                        @click="$emit('open-order-modal', { manualDiscount: manualDiscount })"
                    />

                    <Button
                        @click="$emit('open-payment-modal')"
                        data-tour="pos-checkout"
                        :disabled="items.length === 0"
                        :label="(client && total <= 0 && client.balance >= total) || total === 0 ? 'Finalizar' : 'Cobrar'"
                        icon="pi pi-arrow-right" iconPos="right"
                        class="flex-[2] !text-sm !uppercase !tracking-widest !font-bold !py-3"
                    />
                </div>
            </div>
        </div>

        <!-- MODALES EXTRAS -->
        <CartDiscountModal v-model:visible="isDiscountModalVisible" :subtotal="subtotal" :discount="discount"
            @apply="applyDiscount" />
        <GiftCardRedeemModal v-model:visible="isGiftCardModalVisible" :max-amount="payableBeforeGiftCard"
            @apply="applyGiftCard" />
        <CreateCustomerModal v-model:visible="isCreateCustomerModalVisible" @created="handleCustomerCreated" />
        <PaymentModal :visible="props.paymentModalVisible" @update:visible="$emit('close-payment-modal')"
            :total-amount="total" :client="client" :customers="customers" :allow-credit="true" :allow-layaway="true"
            :loading="props.loading" payment-mode="strict" @update:client="$emit('selectCustomer', $event)"
            @customer-created="handleCustomerCreated" @submit="handlePaymentSubmit" />

        <!-- MODAL DE AYUDA DE MODOS -->
        <Dialog v-model:visible="isModeHelpVisible" modal header="Modos de operación"
            class="w-full max-w-2xl"
            :breakpoints="{ '960px': '75vw', '640px': '90vw' }"
            :pt="{
                root: { class: 'overflow-hidden' },
                header: { class: 'px-8 py-6' },
                title: { class: 'text-xl md:text-2xl font-light tracking-tight m-0' },
                content: { class: 'px-8 py-6' },
                footer: { class: 'px-8 py-4' }
            }">

            <div class="space-y-4">
                <!-- Tarjeta Retail -->
                <div class="p-5 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] group hover:border-purple-500/50 transition-colors">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-full bg-white dark:bg-[#232323] text-purple-500 flex items-center justify-center shadow-sm">
                            <i class="pi pi-shop text-lg"></i>
                        </div>
                        <h3 class="font-medium text-lg text-gray-900 dark:text-white m-0 tracking-tight">Modo tienda (Retail)</h3>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mb-3 leading-relaxed">Configuración robusta ideal para tiendas físicas, boutiques o inventarios controlados.</p>
                    <ul class="text-xs uppercase tracking-wide space-y-2 text-gray-600 dark:text-gray-400 m-0 p-0 list-none">
                        <li class="flex items-center gap-2"><i class="pi pi-check-circle text-purple-500"></i> Búsqueda de perfiles de clientes</li>
                        <li class="flex items-center gap-2"><i class="pi pi-check-circle text-purple-500"></i> Uso de saldos a favor y créditos</li>
                        <li class="flex items-center gap-2"><i class="pi pi-check-circle text-purple-500"></i> Sistema de apartados activo</li>
                    </ul>
                </div>

                <!-- Tarjeta Comandas -->
                <div class="p-5 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] group hover:border-orange-500/50 transition-colors">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-full bg-white dark:bg-[#232323] text-orange-500 flex items-center justify-center shadow-sm">
                            <i class="pi pi-receipt text-lg"></i>
                        </div>
                        <h3 class="font-medium text-lg text-gray-900 dark:text-white m-0 tracking-tight">Modo comandas (Fast Food)</h3>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mb-3 leading-relaxed">Flujo de alta velocidad diseñado para comida rápida, cafeterías y servicios al paso.</p>
                    <ul class="text-xs uppercase tracking-wide space-y-2 text-gray-600 dark:text-gray-400 m-0 p-0 list-none">
                        <li class="flex items-center gap-2"><i class="pi pi-check-circle text-orange-500"></i> Sin registro obligatorio de datos</li>
                        <li class="flex items-center gap-2"><i class="pi pi-check-circle text-orange-500"></i> Uso de identificadores rápidos (Ej. "Mesa 3")</li>
                        <li class="flex items-center gap-2"><i class="pi pi-check-circle text-orange-500"></i> Impresión directa del identificador</li>
                    </ul>
                </div>

                <div class="flex items-start gap-3 p-4 bg-blue-50 dark:bg-blue-900/10 rounded-2xl mt-6 border border-blue-100 dark:border-blue-900/30">
                    <i class="pi pi-info-circle text-blue-500 text-lg mt-0.5"></i>
                    <p class="text-xs text-blue-800 dark:text-blue-300 m-0 leading-relaxed">
                        Puedes alternar entre estos modos al instante utilizando el botón de la parte superior del panel de productos.
                    </p>
                </div>
            </div>
            <template #footer>
                <div class="flex justify-end">
                    <Button label="Entendido" icon="pi pi-check" @click="isModeHelpVisible = false" autofocus class="!uppercase !tracking-widest !text-xs !font-bold px-8" />
                </div>
            </template>
        </Dialog>
    </div>
</template>