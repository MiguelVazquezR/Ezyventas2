<script setup>
import { ref, watch, computed, onMounted, defineAsyncComponent } from 'vue';
import { Head, useForm, router, usePage } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import PosLeftPanel from './Partials/PosLeftPanel.vue';
import MobileCart from './Partials/MobileCart.vue';
import ShoppingCart from './Partials/ShoppingCart.vue';
import StartSessionModal from '@/Components/StartSessionModal.vue';
import JoinSessionModal from '@/Components/JoinSessionModal.vue';
import CloseSessionModal from '@/Components/CloseSessionModal.vue';
import SessionHistoryModal from '@/Components/SessionHistoryModal.vue';
import PrintModal from '@/Components/PrintModal.vue';
import PaymentModal from '@/Components/PaymentModal.vue';
import OrderFormModal from './Partials/OrderFormModal.vue';
import OrderCreatedModal from './Partials/OrderCreatedModal.vue';
import GiftCardSaleModal from './Partials/GiftCardSaleModal.vue';
import GiftCardCreatedModal from './Partials/GiftCardCreatedModal.vue';
import VirtualNumpad from '@/Components/VirtualNumpad.vue';
import ProductTour from '@/Components/Onboarding/ProductTour.vue';
import { consumePosTourPending } from '@/Composables/posTour';
import { usePosVoice } from '@/Composables/voice/usePosVoice';
import { DEFAULT_PRODUCT_IMAGE } from '@/Support/catalog/productImage.js';
import { v4 as uuidv4 } from 'uuid';

const props = defineProps({
    products: Object,
    categories: Array,
    customers: Array,
    defaultCustomer: Object,
    filters: Object,
    activePromotions: Array,
    activeSession: Object,
    availableCashRegisters: Array,
    availableTemplates: Array,
    joinableSessions: Array,
    userBankAccounts: Array,
    hasOnlineStore: Boolean,
    // Online store orders nobody has reviewed yet and the private channel that
    // announces the new ones in real time (null without the store module).
    pendingOnlineOrders: { type: Number, default: 0 },
    onlineOrdersChannel: { type: String, default: null },
    // Weighing (bulk products). Null when the scale is disabled for the business.
    scale: Object,
    // Gift card entry points, gated by the permissions of the cashier.
    canSellGiftCards: { type: Boolean, default: true },
    canRedeemGiftCards: { type: Boolean, default: true },
    // Logo and name the gift card wears while it is being sold.
    business: { type: Object, default: () => ({}) },
    // Artwork of the gift card: palette, ornament and background of the template.
    giftCardDesign: { type: Object, default: null },
});

const page = usePage();
const toast = useToast();

const cartItems = ref([]);
const selectedClient = ref(null);
const isPaymentModalVisible = ref(false);

// --- Guided tour of the sale (the dashboard hands it over with a session flag) ---
// Small screens show the catalogue inside a drawer, so the steps open it by hand
// instead of pointing at a node that is not on screen yet.
const posTourVisible = ref(false);
const posTour = ref(null);

// Snapshots of what the merchant already had when a step started (cart, client,
// drawers): a guided step only moves on with the change made from then on.
const cartSignature = () => cartItems.value
    .map(item => `${item.cartItemId}:${item.quantity}`)
    .join('|');
const tourCartBaseline = ref('');
const tourClientBaseline = ref(null);
// The last step is closed by the sale itself: confirming the payment is the only
// way to finish the walk.
const tourSaleCompleted = ref(false);
const isCatalogDrawerOpen = ref(false);

const watchCartStep = () => { tourCartBaseline.value = cartSignature(); };
const watchClientStep = () => { tourClientBaseline.value = selectedClient.value?.id ?? null; };
const cartChanged = () => cartSignature() !== tourCartBaseline.value;
const clientChanged = () => (selectedClient.value?.id ?? null) !== tourClientBaseline.value;

const posTourSteps = [
    {
        target: '[data-tour="pos-mobile-search"]',
        icon: 'pi pi-search',
        title: 'Abre el catálogo',
        description: 'Toca esta barra para buscar productos, escanear un código o filtrar por categoría.',
        placement: 'bottom',
        interactive: true,
        advanceOn: () => isCatalogDrawerOpen.value,
    },
    {
        target: '[data-tour="pos-products"]',
        icon: 'pi pi-th-large',
        title: 'Toca un producto',
        description: 'Cada toque agrega el producto al carrito; si tiene variantes o precios por mayoreo, se abre su ficha.',
        wait: true,
        waitText: 'Toca la barra de búsqueda para abrir el catálogo y continúa aquí.',
        interactive: true,
        onEnter: watchCartStep,
        advanceOn: cartChanged,
    },
    {
        target: '[data-tour="pos-mobile-view-cart"]',
        icon: 'pi pi-shopping-cart',
        title: 'Vuelve a la venta',
        description: 'Toca "Ver carrito" para regresar a la orden con los productos que ya agregaste.',
        wait: true,
        waitText: 'Abre el catálogo y agrega un producto para continuar.',
        interactive: true,
        advanceOn: () => !isCatalogDrawerOpen.value,
    },
    {
        target: '[data-tour="pos-mobile-cart"]',
        icon: 'pi pi-list',
        title: 'Tu orden',
        description: 'Cada producto aparece aquí con su cantidad. Ajusta la cantidad con los botones + y − para continuar.',
        // The card drops to the bottom so the article rows stay reachable.
        placement: 'bottom',
        interactive: true,
        onEnter: watchCartStep,
        advanceOn: cartChanged,
    },
    {
        target: '[data-tour="pos-customer-mobile"]',
        icon: 'pi pi-user',
        title: 'Asocia un cliente',
        description: 'Toca el buscador y verás a tus cinco clientes con más ventas. También puedes buscar por nombre o teléfono o crear uno nuevo.',
        // The spotlight grows with the options panel the selector opens.
        include: '[data-tour="pos-customer-options"]',
        interactive: true,
        onEnter: watchClientStep,
        advanceOn: clientChanged,
    },
    {
        target: '[data-tour="pos-mobile-checkout"]',
        icon: 'pi pi-arrow-right',
        title: 'Finaliza la venta',
        description: 'Toca "Finalizar" para abrir el resumen con el total y el botón de cobro.',
        placement: 'top',
        interactive: true,
        advanceOn: () => isSummaryDrawerVisible.value,
    },
    {
        target: '[data-tour="pos-checkout"]',
        icon: 'pi pi-wallet',
        title: 'Cobra la venta',
        description: 'Toca "Cobrar" para abrir el cobro.',
        wait: true,
        waitText: 'Toca "Finalizar" para abrir el resumen de la venta.',
        interactive: true,
        advanceOn: () => isPaymentModalVisible.value,
    },
    {
        target: '[data-tour="payment-types"]',
        icon: 'pi pi-credit-card',
        title: 'Tipo de venta',
        description: 'Elige cómo registrar la venta: al contado, a crédito o en apartado.',
        wait: true,
        waitText: 'Toca "Cobrar" en el resumen para abrir el cobro.',
        interactive: true,
        // The payment processor only mounts after a type is chosen.
        advanceOn: '[data-tour="payment-confirm"]',
    },
    {
        target: '[data-tour="payment-methods"]',
        icon: 'pi pi-credit-card',
        title: 'Forma de pago',
        description: 'Selecciona efectivo, tarjeta o transferencia y captura el monto recibido.',
        wait: true,
        interactive: true,
        // The registered payments list appears as soon as a method is picked.
        advanceOn: '[data-tour="payment-added"]',
    },
    {
        target: '[data-tour="payment-confirm"]',
        icon: 'pi pi-check-circle',
        title: 'Finaliza el cobro',
        description: 'Revisa el total y confirma. La venta queda registrada con su ticket listo para imprimir. ¡Listo!',
        wait: true,
        interactive: true,
        // The walk ends with the sale: the step closes once the payment goes through.
        advanceOn: () => tourSaleCompleted.value,
    },
];

/** Confirming the payment closes the walk: the sale is already the last step. */
const finishPosTour = () => {
    if (!posTourVisible.value) return;

    posTour.value?.finish();
};

/** Starts the tour only once the register is open: without a session there is no sale to explain. */
const startPosTourIfPending = () => {
    if (!props.activeSession) return;
    if (!consumePosTourPending()) return;

    posTourVisible.value = true;
};
const isOrderModalVisible = ref(false);
// Discount the cart carried when the order dialog was opened (see ShoppingCart).
const cartManualDiscount = ref(0);
// "Pago inmediato" of an order: the payment modal charges before the order exists.
const isOrderPaymentModalVisible = ref(false);
const pendingOrder = ref(null);
// The page drives the panel's internal modals (orders) through this ref.
const posLeftPanel = ref(null);

// Identifier of a comanda, typed in the main cart and reused by the checkout drawer.
const guestName = ref('');

// The checkout drawer only opens from the fixed "Finalizar" bar of the cart.
const isSummaryDrawerVisible = ref(false);

const isStartSessionModalVisible = ref(false);
const isJoinSessionModalVisible = ref(false);
const isCloseSessionModalVisible = ref(false);
const isHistoryModalVisible = ref(false);
const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

// --- Lógica de Modo POS (Retail vs Comandas) ---
const posMode = ref(localStorage.getItem('pos_mode') || 'retail');
watch(posMode, (newVal) => {
    localStorage.setItem('pos_mode', newVal);
});

watch(() => page.props.flash.print_data, (newPrintData) => {
    if (newPrintData) {
        printDataSource.value = newPrintData;
        isPrintModalVisible.value = true;
        page.props.flash.print_data = null;
    }
}, { immediate: true });

// --- Contra entrega orders: the success modal replaces the toast and the ticket ---
const isOrderCreatedModalVisible = ref(false);
const createdOrder = ref(null);
// The flash survives in page.props until the next response overwrites it, so the
// global listener could read it twice: only the first arrival opens the modal.
const handledOrderId = ref(null);

watch(() => page.props.flash.order_created, (order) => {
    if (!order) return;

    page.props.flash.order_created = null;

    if (handledOrderId.value === order.id) return;

    handledOrderId.value = order.id;
    createdOrder.value = order;
    isOrderCreatedModalVisible.value = true;
}, { immediate: true });

/** "Ver pedidos" hands the screen over to the orders modal the panel owns. */
const openOrdersFromOrderCreated = () => {
    isOrderCreatedModalVisible.value = false;
    createdOrder.value = null;
    posLeftPanel.value?.openOrders();
};

/** "Mostrar ticket" closes the celebration and opens the print dialog. */
const showTicketFromOrderCreated = () => {
    if (!createdOrder.value) return;

    isOrderCreatedModalVisible.value = false;
    printDataSource.value = { type: 'order', id: createdOrder.value.id };
    isPrintModalVisible.value = true;
};

// --- Gift cards: a sale of their own, paid in cash before the card exists ---
const isGiftCardSaleModalVisible = ref(false);
// Card data captured in the dialog and waiting for the money of the customer.
const pendingGiftCard = ref(null);
const isGiftCardPaymentModalVisible = ref(false);
const isGiftCardCreatedModalVisible = ref(false);
const createdGiftCard = ref(null);
// The flash survives until the next response overwrites it: only its first
// arrival opens the success modal.
const handledGiftCardId = ref(null);

watch(() => page.props.flash.gift_card, (giftCard) => {
    if (!giftCard) return;

    page.props.flash.gift_card = null;

    if (handledGiftCardId.value === giftCard.id) return;

    handledGiftCardId.value = giftCard.id;
    createdGiftCard.value = giftCard;
    isGiftCardCreatedModalVisible.value = true;
}, { immediate: true });

/** The cashier filled the gift card dialog: the payment modal goes next. */
const handleGiftCardSubmit = (giftCardData) => {
    if (!props.activeSession) {
        toast.add({ severity: 'error', summary: 'Caja cerrada', detail: 'Debes tener una sesión de caja activa para vender tarjetas de regalo.', life: 5000 });
        return;
    }

    pendingGiftCard.value = giftCardData;
    isGiftCardSaleModalVisible.value = false;
    isGiftCardPaymentModalVisible.value = true;
};

/** The payment modal closed without charging: no gift card is sold. */
const closeGiftCardPaymentModal = () => {
    isGiftCardPaymentModalVisible.value = false;

    if (!giftCardForm.processing) pendingGiftCard.value = null;
};

// --- PERSISTENCIA (LOCALSTORAGE) ---
const userBranchKey = computed(() => {
    const u = page.props.auth.user;
    return `pos_data_${u.id}_${u.branch_id}`;
});

onMounted(() => {
    const savedCart = localStorage.getItem(`${userBranchKey.value}_cart`);
    const savedClient = localStorage.getItem(`${userBranchKey.value}_client`);
    const savedPending = localStorage.getItem(`${userBranchKey.value}_pending`);

    if (savedCart) {
        try { cartItems.value = JSON.parse(savedCart); } catch (e) { console.error('Error restaurando carrito', e); }
    }
    if (savedClient) {
        try { selectedClient.value = JSON.parse(savedClient); } catch (e) { console.error('Error restaurando cliente', e); }
    }
    if (savedPending) {
        try { pendingCarts.value = JSON.parse(savedPending); } catch (e) { console.error('Error restaurando carritos pendientes', e); }
    }

    startPosTourIfPending();
});

// A closed register shows the "abrir caja" panel, so the tour waits for the session.
watch(() => props.activeSession, (session) => {
    if (session) startPosTourIfPending();
});

watch(cartItems, (newVal) => {
    localStorage.setItem(`${userBranchKey.value}_cart`, JSON.stringify(newVal));
}, { deep: true });

watch(selectedClient, (newVal) => {
    if (newVal) localStorage.setItem(`${userBranchKey.value}_client`, JSON.stringify(newVal));
    else localStorage.removeItem(`${userBranchKey.value}_client`);
});

const pendingCarts = ref([]);
watch(pendingCarts, (newVal) => {
    localStorage.setItem(`${userBranchKey.value}_pending`, JSON.stringify(newVal));
}, { deep: true });
// -----------------------------------

const getPriceForQuantity = (productData, quantity) => {
    const absoluteOriginalPrice = parseFloat(productData.selling_price);
    const basePriceAfterDirectPromo = parseFloat(productData.price);

    if (!productData.price_tiers || productData.price_tiers.length === 0 || quantity <= 1) {
        return {
            price: basePriceAfterDirectPromo,
            original_price_base: absoluteOriginalPrice,
            isTierPrice: false
        };
    }

    const sortedTiers = [...productData.price_tiers]
        .map(t => ({ ...t, min_quantity: parseInt(t.min_quantity, 10) }))
        .sort((a, b) => b.min_quantity - a.min_quantity);

    for (const tier of sortedTiers) {
        if (!isNaN(tier.min_quantity) && quantity >= tier.min_quantity) {
            const tierPrice = parseFloat(tier.price);
            return {
                price: tierPrice,
                original_price_base: absoluteOriginalPrice,
                isTierPrice: true
            };
        }
    }

    return {
        price: basePriceAfterDirectPromo,
        original_price_base: absoluteOriginalPrice,
        isTierPrice: false
    };
};

const addToCart = (data) => {
    const { product, variant, quantity } = data;
    const cartItemId = variant ? `prod-${product.id}-variant-${variant.id}` : `prod-${product.id}`;
    const existingItem = cartItems.value.find(item => item.cartItemId === cartItemId);
    const stock = variant ? variant.stock : product.stock;
    // Bulk products arrive with a decimal weight; everything else keeps adding 1.
    const quantityToAdd = Number(quantity) > 0 ? roundQuantity(Number(quantity)) : 1;
    const targetQuantity = existingItem ? roundQuantity(existingItem.quantity + quantityToAdd) : quantityToAdd;

    const productBaseDataForCalc = {
        selling_price: product.selling_price,
        price: product.price,
        price_tiers: product.price_tiers
    };
    const { price: calculatedPrice, original_price_base: baseOriginalPrice, isTierPrice } = getPriceForQuantity(productBaseDataForCalc, targetQuantity);

    if (existingItem) {
        if (targetQuantity <= stock || stock < 0) {
            existingItem.quantity = targetQuantity;
            if (!existingItem.isManualPrice) {
                const itemBaseDataForCalc = {
                    selling_price: existingItem.selling_price,
                    price: existingItem.price_qty_1_promo,
                    price_tiers: existingItem.price_tiers
                };
                const { price: updatedPrice, isTierPrice: updatedIsTier } = getPriceForQuantity(itemBaseDataForCalc, existingItem.quantity);

                let variantModifier = 0;
                if (existingItem.product_attribute_id) {
                    variantModifier = (existingItem.original_price ?? existingItem.selling_price) - existingItem.selling_price;
                }

                existingItem.price = updatedPrice + variantModifier;
                existingItem.isTierPrice = updatedIsTier;
            }
        } else {
            toast.add({ severity: 'warn', summary: 'Stock insuficiente', detail: `No puedes agregar más de ${stock} unidades.`, life: 3000 });
        }
    } else {
        const newItem = {
            ...product,
            cartItemId: cartItemId,
            quantity: quantityToAdd,
            selling_price: baseOriginalPrice,
            price_qty_1_promo: product.price,
            price: calculatedPrice,
            original_price: baseOriginalPrice,
            isTierPrice: isTierPrice,
            isManualPrice: false,
            ...(variant && {
                price: calculatedPrice + variant.price_modifier,
                original_price: baseOriginalPrice + variant.price_modifier,
                sku: `${product.sku}-${variant.sku_suffix}`,
                stock: variant.stock,
                selectedVariant: variant.attributes,
                product_attribute_id: variant.id,
                image: variant.image_url || product.image,
            })
        };
        if (variant) {
            newItem.original_price = baseOriginalPrice + variant.price_modifier;
        }

        cartItems.value.push(newItem);
        if (stock <= 0) {
            toast.add({ severity: 'warn', summary: 'Sin stock', detail: `El producto se agregó al carrito pero no tiene stock disponible.`, life: 6000 });
        }
    }
};

const updateCartQuantity = ({ itemId, quantity }) => {
    const item = cartItems.value.find(i => i.cartItemId === itemId);
    if (item) {
        const validQuantity = Math.max(1, quantity || 1);
        const oldQuantity = item.quantity;
        item.quantity = validQuantity;

        if (!item.isManualPrice) {
            const itemBaseDataForCalc = {
                selling_price: item.selling_price,
                price: item.price_qty_1_promo,
                price_tiers: item.price_tiers
            };

            if (typeof itemBaseDataForCalc.selling_price !== 'undefined' &&
                typeof itemBaseDataForCalc.price !== 'undefined') {

                const { price: updatedPrice, isTierPrice: updatedIsTier } = getPriceForQuantity(itemBaseDataForCalc, validQuantity);

                let variantModifier = 0;
                if (item.product_attribute_id) {
                    variantModifier = (item.original_price ?? item.selling_price) - item.selling_price;
                }

                item.price = updatedPrice + variantModifier;
                item.isTierPrice = updatedIsTier;
            } else {
                console.error("Faltan datos base en el item para recalcular precio:", item);
                item.quantity = oldQuantity;
                toast.add({ severity: 'error', summary: 'Error', detail: 'No se pudo recalcular el precio.', life: 3000 });
            }
        }
    }
};

const updateCartPrice = ({ itemId, price }) => {
    const item = cartItems.value.find(i => i.cartItemId === itemId);
    if (item) {
        item.price = Math.max(0, price || 0);
        item.isManualPrice = true;
        item.isTierPrice = false;
    }
};

const removeCartItem = (itemId) => {
    cartItems.value = cartItems.value.filter(i => i.cartItemId !== itemId);
};

const clearCart = () => {
    cartItems.value = [];
    selectedClient.value = null;
    isPaymentModalVisible.value = false;
    cartManualDiscount.value = 0;
    guestName.value = '';
    isSummaryDrawerVisible.value = false;
};

// --- Báscula (productos a granel) ---
// The panel and its settings are imported on demand, so the weighing code stays
// out of the initial POS bundle until it is rendered.
const scaleEnabled = computed(() => Boolean(props.scale?.enabled));
const canConfigureScale = computed(() => Boolean(props.scale?.can_configure));

// Async components: Vite emits a separate chunk and it is fetched only when the
// component is actually rendered.
const ScalePanel = defineAsyncComponent(() => import('./Scale/ScalePanel.vue'));
const ScaleSettingsModal = defineAsyncComponent(() => import('./Scale/ScaleSettingsModal.vue'));

const isScalePanelVisible = ref(false);
const isScaleSettingsVisible = ref(false);
const scaleProduct = ref(null);
const scaleProducts = ref([]);
const scaleProductsLoading = ref(false);

/** A product is weighable when it is bulk AND sold by weight (kg / grams). */
const isWeighableProduct = (product) => {
    if (!product?.is_bulk) return false;
    const unit = String(product.measure_unit ?? '').trim().toLowerCase();
    return ['kg', 'kgs', 'g', 'gr', 'grs', 'gramo', 'gramos'].includes(unit);
};

/** Money and weights use 2 and 3 decimals respectively across the POS. */
const roundQuantity = (value) => Math.round((Number(value) || 0) * 1000) / 1000;

const loadWeighableProducts = async (search = '') => {
    scaleProductsLoading.value = true;
    try {
        const { data } = await axios.get(route('pos.smart-checkout.scale.products'), {
            params: search ? { search } : {},
        });
        scaleProducts.value = Array.isArray(data?.data) ? data.data : [];
    } catch (error) {
        scaleProducts.value = [];
        toast.add({
            severity: 'error',
            summary: 'Báscula no disponible',
            detail: error?.response?.data?.message || 'No se pudieron cargar los productos a granel.',
            life: 4000,
        });
    } finally {
        scaleProductsLoading.value = false;
    }
};

const openScalePanel = async (product = null) => {
    scaleProduct.value = product;
    isScalePanelVisible.value = true;
    if (!product && !scaleProducts.value.length) await loadWeighableProducts();
};

/**
 * Single entry point for every "add to cart" in this page: bulk products go to
 * the scale first, everything else keeps the untouched POS behaviour.
 */
const handleAddToCart = (data) => {
    if (!data?.quantity && isWeighableProduct(data?.product)) {
        openScalePanel(data.product);
        return;
    }
    addToCart(data);
};

const handleScaleAdd = (payload) => {
    if (!payload?.product) return;
    if (payload.pick) {
        // Selected from the "granel" list: keep the panel open to weigh it.
        scaleProduct.value = payload.product;
        return;
    }
    // Same POS action the product cards use, now carrying the weighed quantity.
    addToCart({ product: payload.product, quantity: payload.quantity });
    toast.add({
        severity: 'success',
        summary: 'Producto agregado',
        detail: `${payload.product.name} · ${payload.quantity} ${payload.unit || payload.product.measure_unit || 'kg'}`,
        life: 2500,
    });
};

const openScaleSettings = () => {
    isScalePanelVisible.value = false;
    isScaleSettingsVisible.value = true;
};

// --- Dictado por voz de productos -------------------------------------------
// Same flow as the desktop terminal; the panel is imported on demand so the
// speech code stays out of the initial bundle of the phone.
const VoiceReviewPanel = defineAsyncComponent(() => import('./Voice/VoiceReviewPanel.vue'));

const {
    isPanelVisible: voicePanelVisible,
    isSupported: voiceSupported,
    isListening: voiceListening,
    isResolving: voiceResolving,
    interim: voiceInterim,
    transcript: voiceTranscript,
    rows: voiceRows,
    errorMessage: voiceError,
    buttonState: voiceButtonState,
    toggle: voiceToggle,
    stop: voiceStop,
    resume: voiceResume,
    choose: voiceChoose,
    reopen: voiceReopen,
    chooseVariant: voiceChooseVariant,
    setQuantity: voiceSetQuantity,
    dismiss: voiceDismiss,
    confirm: voiceConfirm,
    close: voiceClose,
} = usePosVoice({
    // Same cart entry the product cards use. A row with a variant arrives as the
    // very payload of the product sheet, so the cart sells the picked combination.
    onAdd: (payload) => handleAddToCart(payload),
});

const localCustomers = ref([...props.customers]);
const handleSelectCustomer = (customer) => selectedClient.value = customer;
watch(() => props.customers, (newCustomers) => { localCustomers.value = [...newCustomers]; });
const handleCustomerCreated = (newCustomer) => {
    localCustomers.value.push(newCustomer);
    selectedClient.value = newCustomer;
    toast.add({ severity: 'success', summary: 'Cliente creado', detail: 'El nuevo cliente ha sido seleccionado.', life: 3000 });
};

/**
 * The order may have saved the delivery address in the customer profile. The
 * local copy is refreshed so the next order prefills the same address without a
 * full page reload.
 */
const syncCustomerAddress = (orderData) => {
    const customer = selectedClient.value;

    if (!customer || !orderData.save_customer_address) return;

    const updatedCustomer = { ...customer, address: orderData.customer_address };

    selectedClient.value = updatedCustomer;
    localCustomers.value = localCustomers.value.map((item) => (
        item.id === updatedCustomer.id ? updatedCustomer : item
    ));
};

const saveCartToPending = (payload) => {
    if (cartItems.value.length === 0) return;
    pendingCarts.value.push({
        id: uuidv4(),
        client: selectedClient.value || props.defaultCustomer,
        items: JSON.parse(JSON.stringify(cartItems.value)),
        time: new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }),
        total: payload.total,
    });
    clearCart();
    isSummaryDrawerVisible.value = false;
    toast.add({ severity: 'success', summary: 'Carrito guardado', detail: 'El carrito actual se movió a la lista de espera.', life: 3000 });
};
const resumePendingCart = (cartId) => {
    const cartToResume = pendingCarts.value.find(c => c.id === cartId);
    if (!cartToResume) return;
    if (cartItems.value.length > 0) {
        pendingCarts.value.push({
            id: uuidv4(),
            client: selectedClient.value || props.defaultCustomer,
            items: JSON.parse(JSON.stringify(cartItems.value)),
            time: new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }),
            total: cartItems.value.reduce((acc, item) => acc + item.price * item.quantity, 0),
        });
    }

    cartItems.value = cartToResume.items;
    selectedClient.value = cartToResume.client.id === props.defaultCustomer.id ? null : cartToResume.client;
    pendingCarts.value = pendingCarts.value.filter(c => c.id !== cartId);
    isSummaryDrawerVisible.value = false;
};
const deletePendingCart = (cartId) => {
    pendingCarts.value = pendingCarts.value.filter(c => c.id !== cartId);
    toast.add({ severity: 'warn', summary: 'Carrito descartado', detail: 'Se ha eliminado un carrito de la lista de espera.', life: 3000 });
};

const handleRefreshSessionData = () => {
    router.reload({
        preserveState: true,
        preserveScroll: true,
    });
};

const handleProductCreatedAndAddToCart = (newProduct) => {
    const formattedProduct = {
        id: newProduct.id,
        name: newProduct.name,
        selling_price: parseFloat(newProduct.selling_price),
        price: parseFloat(newProduct.selling_price),
        original_price: parseFloat(newProduct.selling_price),
        stock: newProduct.current_stock || 0,
        category: 'Sin categoría',
        image: DEFAULT_PRODUCT_IMAGE,
        description: newProduct.description || '',
        sku: newProduct.sku || '',
        price_tiers: newProduct.price_tiers || [],
        variants: {},
        variant_combinations: [],
        promotions: [],
    };
    addToCart({ product: formattedProduct });
    router.reload({ preserveState: true, only: ['products'] });
};

const form = useForm({
    cartItems: [], customerId: null,
    subtotal: 0, total_discount: 0, total: 0,
    payments: [], use_balance: false,
    cash_register_session_id: null,
    layaway_expiration_date: null,
    is_order: false,
    contact_info: null,
    delivery_date: null,
    shipping_address: null,
    shipping_cost: 0,
    notes: null,
    customer_address: null,
    save_customer_address: false,
    guest_name: null
});

const mapCartItems = () => {
    return cartItems.value.map(item => ({
        id: item.id,
        product_attribute_id: item.product_attribute_id || null,
        quantity: item.quantity,
        unit_price: item.price,
        description: item.name + (item.selectedVariant ? ` (${Object.values(item.selectedVariant).join('/')})` : ''),
        discount: (item.original_price ?? item.price) - item.price,
        discount_reason: (() => {
            const originalPrice = item.original_price ?? item.price;
            if (item.isManualPrice) {
                return item.price < originalPrice ? 'Descuento manual' : (item.price > originalPrice ? 'Aumento manual' : null);
            }
            if (item.isTierPrice) {
                return 'Precio de mayoreo';
            }
            if (item.price < originalPrice) {
                return 'Promoción de producto';
            }
            return null;
        })()
    }));
};

/**
 * The cart owns the order level discount, so it sends the money value along when
 * the cashier opens the order dialog. The dialog preview and the submitted order
 * then charge the same total as the "Cobrar" button.
 *
 * @param {{ manualDiscount?: number }} payload
 */
const handleOpenOrderModal = (payload = {}) => {
    cartManualDiscount.value = Number(payload?.manualDiscount) || 0;
    isOrderModalVisible.value = true;
};

/**
 * Total the order will charge: the cart at list price minus every discount plus
 * the shipping cost. The dialog previews the same number and the server
 * recalculates it, so the cashier never under-charges a discounted line.
 *
 * @param {{ shipping_cost?: number | string }} orderData
 */
const buildOrderTotal = (orderData) => Math.max(
    cartSubtotal.value
        - (cartSubtotal.value - currentCartTotal.value)
        - cartManualDiscount.value
        + (Number(orderData?.shipping_cost) || 0),
    0,
);

/**
 * "Contra entrega" sends the order right away; "pago inmediato" opens the payment
 * modal first, because that money is collected at the counter.
 */
const handleOrderSubmit = (orderData) => {
    if (!props.activeSession) {
        toast.add({ severity: 'error', summary: 'Caja cerrada', detail: 'Debes tener una sesión de caja activa para registrar pedidos.', life: 5000 });
        return;
    }

    if (orderData.payment_type === 'immediate') {
        pendingOrder.value = { orderData, total: buildOrderTotal(orderData) };
        isOrderPaymentModalVisible.value = true;
        return;
    }

    submitOrder(orderData);
};

/** The cashier registered the money of a "pago inmediato" order. */
const handleOrderPaymentSubmit = (paymentData) => {
    if (!pendingOrder.value) return;

    submitOrder(pendingOrder.value.orderData, paymentData);
};

/** The payment modal closed without charging: the order is simply not created. */
const closeOrderPaymentModal = () => {
    isOrderPaymentModalVisible.value = false;

    if (!form.processing) pendingOrder.value = null;
};

/**
 * Posts the order. `paymentData` travels in the same request, so a paid order is
 * created and charged inside one server transaction (no orphan order if the
 * payment fails).
 */
const submitOrder = (orderData, paymentData = null) => {
    // Subtotal with the list price of every line and the discount of the cart:
    // the same rule ShoppingCart uses for a sale, so the three buttons charge
    // the same (the server recalculates it anyway).
    const currentSubtotal = cartSubtotal.value;
    const itemsDiscountTotal = cartSubtotal.value - currentCartTotal.value;
    const cartDiscount = cartManualDiscount.value;

    form.reset();
    form.cartItems = mapCartItems();
    form.customerId = selectedClient.value ? selectedClient.value.id : null;
    form.subtotal = currentSubtotal;
    form.total_discount = itemsDiscountTotal + cartDiscount;

    form.is_order = true;
    form.contact_info = {
        name: orderData.contact_name,
        phone: orderData.contact_phone,
        type: posMode.value === 'comandas' ? 'comanda' : 'pedido',
        fulfillment: orderData.fulfillment === 'pickup' ? 'pickup' : 'delivery'
    };
    form.delivery_date = orderData.delivery_date;
    form.shipping_address = orderData.shipping_address;
    form.shipping_cost = orderData.shipping_cost;
    form.notes = orderData.notes;
    form.customer_address = orderData.customer_address;
    form.save_customer_address = orderData.save_customer_address;
    form.cash_register_session_id = props.activeSession.id;
    form.total = buildOrderTotal(orderData);
    form.payments = paymentData?.payments ?? [];

    form.post(route('pos.store-order'), {
        onSuccess: () => {
            syncCustomerAddress(orderData);
            clearCart();
            isOrderModalVisible.value = false;
            isOrderPaymentModalVisible.value = false;
            pendingOrder.value = null;
            // The controller already reports the result through flash props (toast
            // for a paid order, success modal for a contra entrega one), so nothing
            // is toasted here and the follow-up reload must not repeat it.
            page.props.flash.success = null;
            router.reload({ only: ['products'], preserveState: true });
        },
        onError: (errors) => {
            console.error(errors);
            isOrderPaymentModalVisible.value = false;
            toast.add({ severity: 'error', summary: 'Error', detail: 'Revisa los datos del pedido.', life: 5000 });
        }
    });
};

const handleCheckout = (checkoutData) => {
    if (!props.activeSession) {
        toast.add({ severity: 'error', summary: 'Caja cerrada', detail: 'Debes tener una sesión de caja activa para registrar una venta.', life: 5000 });
        return;
    }

    form.reset();
    form.is_order = false;
    form.cartItems = mapCartItems();
    form.customerId = selectedClient.value ? selectedClient.value.id : null;
    form.subtotal = checkoutData.subtotal;
    form.total_discount = checkoutData.total_discount;
    form.total = checkoutData.total;
    form.cash_register_session_id = props.activeSession.id;
    form.payments = checkoutData.payments;
    form.use_balance = checkoutData.use_balance;
    form.layaway_expiration_date = checkoutData.layaway_expiration_date;
    form.guest_name = checkoutData.guest_name || null;

    let routeName;
    const transactionType = checkoutData.transactionType;

    switch (transactionType) {
        case 'contado':
        case 'credito':
            routeName = 'pos.checkout';
            break;
        case 'apartado':
            routeName = 'pos.layaway';
            break;
        default:
            return;
    }

    form.post(route(routeName), {
        onSuccess: () => {
            // The walk ends with the sale it just taught.
            tourSaleCompleted.value = true;
            finishPosTour();
            clearCart();
            page.props.flash.success = null;
            router.reload({ only: ['products'], preserveState: true });
        },
        onError: (errors) => {
            const errorMessage = errors.default || errors.message || Object.values(errors).flat().join(' ');
            toast.add({ severity: 'error', summary: 'Error al procesar', detail: errorMessage, life: 7000 });
        }
    });
};

// --- Venta de tarjeta de regalo ---
// The card is its own sale with its own folio; the form carries the data of the
// dialog plus the cash the customer handed over.
const giftCardForm = useForm({
    cash_register_session_id: null,
    amount: 0,
    recipient_name: null,
    recipient_phone: null,
    sender_name: null,
    message: null,
    expires_in_months: 6,
    payments: [],
});

const submitGiftCardSale = (paymentData) => {
    if (!pendingGiftCard.value) return;

    const card = pendingGiftCard.value;

    giftCardForm.cash_register_session_id = props.activeSession.id;
    giftCardForm.amount = card.amount;
    giftCardForm.recipient_name = card.recipient_name;
    giftCardForm.recipient_phone = card.recipient_phone;
    giftCardForm.sender_name = card.sender_name;
    giftCardForm.message = card.message;
    giftCardForm.expires_in_months = card.expires_in_months;
    giftCardForm.payments = paymentData.payments;

    giftCardForm.post(route('pos.gift-cards.store'), {
        onSuccess: () => {
            isGiftCardPaymentModalVisible.value = false;
            pendingGiftCard.value = null;
        },
        onError: (errors) => {
            const errorMessage = errors.default || errors.message || Object.values(errors).flat().join(' ');
            isGiftCardPaymentModalVisible.value = false;
            toast.add({ severity: 'error', summary: 'Error al vender la tarjeta', detail: errorMessage || 'Revisa los datos de la tarjeta de regalo.', life: 6000 });
        },
    });
};

const currentCartTotal = computed(() => {
    return cartItems.value.reduce((acc, item) => acc + (item.price * item.quantity), 0);
});

// Subtotal with list prices (what the cart and the server call `subtotal`).
const cartSubtotal = computed(() => {
    return cartItems.value.reduce((acc, item) => acc + ((item.original_price ?? item.price) * item.quantity), 0);
});

// What the order will really charge: the cart total minus the order level discount.
const orderableCartTotal = computed(() => Math.max(currentCartTotal.value - cartManualDiscount.value, 0));
</script>

<template>
    <Head title="Punto de venta" />
    <AppLayout>
        <!-- Altura exacta del terminal: viewport menos el relleno superior del layout
             (5rem / topbar) y el relleno inferior móvil (4.25rem + safe area). -->
        <div class="relative h-[calc(100dvh-148px-env(safe-area-inset-bottom))]">
            <template v-if="activeSession">

                <!-- TERMINAL MÓVIL: encabezado compacto, buscador y el carrito en el área principal -->
                <PosLeftPanel ref="posLeftPanel" :products="products" :categories="categories" :pending-carts="pendingCarts"
                    :filters="filters" :active-session="activeSession" :cart-items="cartItems"
                    :pos-mode="posMode" :has-online-store="hasOnlineStore" :bank-accounts="userBankAccounts"
                    :pending-online-orders="pendingOnlineOrders" :online-orders-channel="onlineOrdersChannel"
                    mobile-layout
                    @add-to-cart="handleAddToCart"
                    @resume-cart="resumePendingCart" @delete-cart="deletePendingCart"
                    @product-created-and-add-to-cart="handleProductCreatedAndAddToCart"
                    @refresh-session-data="handleRefreshSessionData" @open-history-modal="isHistoryModalVisible = true"
                    @open-close-session-modal="isCloseSessionModalVisible = true"
                    @open-scale="openScalePanel()"
                    :voice-state="voiceButtonState" @voice-toggle="voiceToggle"
                    :can-sell-gift-cards="canSellGiftCards"
                    @open-gift-card-modal="isGiftCardSaleModalVisible = true"
                    @update:posMode="posMode = $event" @catalog-drawer-toggled="isCatalogDrawerOpen = $event" class="h-full">
                    <!-- El carrito ocupa el lugar que en escritorio tiene el catálogo -->
                    <template #cart>
                        <MobileCart :items="cartItems" :client="selectedClient" :pos-mode="posMode" :guest-name="guestName"
                            @update-quantity="updateCartQuantity" @update-price="updateCartPrice"
                            @remove-item="removeCartItem" @clear-cart="clearCart" @save-cart="saveCartToPending"
                            @select-customer="handleSelectCustomer" @customer-created="handleCustomerCreated"
                            @open-summary="isSummaryDrawerVisible = true"
                            @update:pos-mode="posMode = $event" @update:guest-name="guestName = $event"
                            class="h-full" />
                    </template>
                </PosLeftPanel>

                <!-- CAJÓN DE COBRO: conceptos, total y botones de pago -->
                <Drawer v-model:visible="isSummaryDrawerVisible" position="bottom"
                    :pt="{
                        root: { class: '!h-auto !max-h-[94vh] !rounded-t-3xl' },
                        header: { class: '!px-4 !py-3' },
                        title: { class: '!text-lg !font-light !tracking-tight' },
                        content: { class: '!overflow-visible !p-0' }
                    }">
                    <template #header>
                        <h2 class="m-0 text-lg font-light tracking-tight text-gray-900 dark:text-white">Resumen de venta</h2>
                    </template>

                    <ShoppingCart
                        :items="cartItems"
                        :client="selectedClient"
                        :customers="localCustomers"
                        :default-customer="defaultCustomer"
                        :active-promotions="activePromotions"
                        :loading="form.processing"
                        :payment-modal-visible="isPaymentModalVisible"
                        :pos-mode="posMode"
                        :guest-name="guestName"
                        :show-items="false"
                        @update-quantity="updateCartQuantity"
                        @update-price="updateCartPrice"
                        @remove-item="removeCartItem"
                        @clear-cart="clearCart"
                        @select-customer="handleSelectCustomer"
                        @customer-created="handleCustomerCreated"
                        @save-cart="saveCartToPending"
                        @checkout="handleCheckout"
                        @open-payment-modal="isPaymentModalVisible = true"
                        @close-payment-modal="isPaymentModalVisible = false"
                        @open-order-modal="handleOpenOrderModal"
                        @update:guest-name="guestName = $event"
                        :can-redeem-gift-cards="canRedeemGiftCards"
                        class="h-full"
                    />
                </Drawer>

            </template>

            <template v-else>
                <!-- ESTADO VACÍO (ESTILO PANTALLA DE SISTEMA / TELEMETRÍA) -->
                <div class="flex items-center justify-center min-h-[80vh] px-4">
                    <div class="bg-white dark:bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] rounded-3xl p-8 max-w-md w-full text-center shadow-2xl relative overflow-hidden group">

                        <!-- Glow effect interactivo -->
                        <div class="absolute -top-32 -left-32 w-72 h-72 bg-primary-500/10 rounded-full blur-3xl group-hover:bg-primary-500/20 transition-all duration-700 pointer-events-none"></div>

                        <div class="relative z-10">
                            <div class="w-16 h-16 bg-gray-50 dark:bg-[#1a1a1a] rounded-full flex items-center justify-center mx-auto mb-6 border border-gray-100 dark:border-[#3a3a3a] shadow-inner">
                                <i class="pi" :class="(joinableSessions?.length || availableCashRegisters?.length) ? 'pi-desktop text-primary-500' : 'pi-lock text-gray-400'" style="font-size: 1.5rem;"></i>
                            </div>

                            <h2 class="text-2xl font-light text-gray-900 dark:text-white tracking-tight mb-3 m-0">
                                {{ (joinableSessions?.length || availableCashRegisters?.length) ? 'Terminal en espera' : 'Terminal bloqueada' }}
                            </h2>

                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-8 mx-auto leading-relaxed m-0">
                                <span v-if="joinableSessions?.length || availableCashRegisters?.length">
                                    El sistema requiere inicializar una sesión de caja para comenzar a procesar transacciones.
                                </span>
                                <span v-else>
                                    No hay cajas disponibles para operar en esta sucursal. Contacta al administrador de la red.
                                </span>
                            </p>

                            <div class="flex flex-col gap-3 justify-center">
                                <Button v-if="joinableSessions?.length"
                                    @click="isJoinSessionModalVisible = true"
                                    label="Vincular a sesión"
                                    icon="pi pi-link"
                                    class="w-full !uppercase !tracking-widest !text-xs !font-bold py-3" />

                                <Button v-if="availableCashRegisters?.length"
                                    @click="isStartSessionModalVisible = true"
                                    label="Inicializar caja"
                                    icon="pi pi-power-off"
                                    severity="contrast"
                                    class="w-full !uppercase !tracking-widest !text-xs !font-bold py-3" />
                            </div>

                            <div v-if="!joinableSessions?.length && !availableCashRegisters?.length"
                                class="mt-6 pt-5 border-t border-gray-100 dark:border-[#3a3a3a]">
                                <Button @click="$inertia.visit(route('cash-registers.create'))"
                                    label="Configurar caja"
                                    icon="pi pi-cog"
                                    text
                                    severity="secondary"
                                    class="!uppercase !tracking-widest !text-2xs !font-bold" />
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Modales -->
        <StartSessionModal :visible="isStartSessionModalVisible" :cash-registers="availableCashRegisters"
            :user-bank-accounts="userBankAccounts" @update:visible="isStartSessionModalVisible = $event" />
        <JoinSessionModal :visible="isJoinSessionModalVisible" :sessions="joinableSessions"
            @update:visible="isJoinSessionModalVisible = $event" />
        <CloseSessionModal v-if="activeSession" :visible="isCloseSessionModalVisible" :session="activeSession"
            @update:visible="isCloseSessionModalVisible = $event" />
        <SessionHistoryModal v-if="activeSession" :visible="isHistoryModalVisible" :session="activeSession"
            @update:visible="isHistoryModalVisible = $event" />
        <PrintModal v-if="printDataSource" v-model:visible="isPrintModalVisible" :data-source="printDataSource"
            :available-templates="availableTemplates" />

        <!-- Contra entrega: celebra el pedido con folio en lugar de un toast -->
        <OrderCreatedModal v-model:visible="isOrderCreatedModalVisible" :order="createdOrder"
            @view-orders="openOrdersFromOrderCreated" @show-ticket="showTicketFromOrderCreated" />


        <OrderFormModal
            v-model:visible="isOrderModalVisible"
            :cart-total="orderableCartTotal"
            :client="selectedClient"
            :loading="form.processing"
            @submit="handleOrderSubmit"
            @select-customer="handleSelectCustomer"
            @customer-created="handleCustomerCreated"
        />

        <!-- Pago inmediato del pedido: se cobra antes de crearlo, en la misma petición -->
        <PaymentModal :visible="isOrderPaymentModalVisible" @update:visible="closeOrderPaymentModal"
            :total-amount="pendingOrder?.total ?? 0" :client="selectedClient" :customers="localCustomers"
            :allow-credit="false" :allow-layaway="false" :loading="form.processing" payment-mode="flexible"
            @update:client="handleSelectCustomer" @customer-created="handleCustomerCreated"
            @submit="handleOrderPaymentSubmit" />

        <!-- Tarjeta de regalo: se vende como venta propia y se cobra en efectivo antes de emitirla -->
        <GiftCardSaleModal v-model:visible="isGiftCardSaleModalVisible" :loading="giftCardForm.processing"
            :business-name="business?.name ?? null" :business-logo-url="business?.logo_url ?? null"
            :design="giftCardDesign" @submit="handleGiftCardSubmit" />
        <PaymentModal :visible="isGiftCardPaymentModalVisible" @update:visible="closeGiftCardPaymentModal"
            :total-amount="pendingGiftCard?.amount ?? 0" :client="null" :customers="localCustomers"
            :allow-credit="false" :allow-layaway="false" :allowed-methods="['efectivo']"
            :loading="giftCardForm.processing" payment-mode="strict" @submit="submitGiftCardSale" />
        <GiftCardCreatedModal v-model:visible="isGiftCardCreatedModalVisible" :gift-card="createdGiftCard" />

        <!-- Báscula: el panel se monta (y descarga su código) la primera vez que se abre -->
        <component :is="ScalePanel" v-model:visible="isScalePanelVisible" :scale="scale"
            :product="scaleProduct" :products="scaleProducts" :loading-products="scaleProductsLoading"
            :user-id="page.props.auth?.user?.id" :branch-id="page.props.auth?.current_branch?.id"
            @add="handleScaleAdd" @open-settings="openScaleSettings" @search="loadWeighableProducts" />
        <component v-if="canConfigureScale" :is="ScaleSettingsModal" v-model:visible="isScaleSettingsVisible"
            :can-configure="canConfigureScale" />

        <!-- Dictado por voz: se monta (y descarga su código) la primera vez que se abre -->
        <component :is="VoiceReviewPanel" v-model:visible="voicePanelVisible"
            :supported="voiceSupported" :listening="voiceListening" :resolving="voiceResolving"
            :interim="voiceInterim" :transcript="voiceTranscript"
            :rows="voiceRows" :error-message="voiceError"
            @start="voiceResume" @stop="voiceStop" @confirm="voiceConfirm"
            @choose="({ row, product }) => voiceChoose(row, product)"
            @reopen="voiceReopen" @choose-variant="({ row, variant }) => voiceChooseVariant(row, variant)"
            @quantity="({ row, quantity }) => voiceSetQuantity(row, quantity)"
            @dismiss="voiceDismiss"
            @hide="voiceClose" />

        <VirtualNumpad />

        <!-- Recorrido guiado de la venta: catálogo, orden, cliente y cobro -->
        <ProductTour ref="posTour" v-model:visible="posTourVisible" :steps="posTourSteps" />
    </AppLayout>
</template>