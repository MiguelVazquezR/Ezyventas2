<script setup>
import { ref, watch, computed, nextTick, onMounted, onUnmounted } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import debounce from 'lodash/debounce';
import { useConfirm } from "primevue/useconfirm";
import { useToast } from 'primevue/usetoast';
import { useVirtualNumpad } from '@/Composables/useVirtualNumpad';
import { shortcutDisplay } from '@/Composables/posShortcuts';
import { useOnlineOrderNotifications } from '@/Composables/useOnlineOrderNotifications';
import CatalogProducts from './CatalogProducts.vue';
import CategoryFilters from './CategoryFilters.vue';
import PendingCartsPopover from './PendingCartsPopover.vue';
import ProductDetailModal from './ProductDetailModal.vue';
import CreateProductModal from '@/Components/CreateProductModal.vue';
import CashMovementModal from '@/Components/CashMovementModal.vue';
import OrdersModal from './OrdersModal.vue';
import TutorialHelp from '@/Components/Tutorial/TutorialHelp.vue';
import KeyboardShortcutsModal from './KeyboardShortcutsModal.vue';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';
import VoiceButton from '../Voice/VoiceButton.vue';

const props = defineProps({
    products: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    pendingCarts: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    activeSession: { type: Object, default: null },
    cartItems: { type: Array, default: () => [] },
    posMode: { type: String, default: 'retail' },
    hasOnlineStore: { type: Boolean, default: false },
    // Bank accounts offered by the refund step of the orders modal.
    bankAccounts: { type: Array, default: () => [] },
    // Online store orders waiting for a review, as the POS page read them.
    pendingOnlineOrders: { type: Number, default: 0 },
    // Private broadcast channel that announces them in real time (null without
    // the online store module).
    onlineOrdersChannel: { type: String, default: null },
    // Browser fullscreen state of the terminal, owned by the POS page. The toggle
    // is only rendered when the hosting page supports it (desktop terminal).
    isFullscreen: { type: Boolean, default: false },
    isFullscreenSupported: { type: Boolean, default: false },
    // Mobile / tablet terminal: the catalogue moves into a bottom drawer and the
    // cart takes its place through the `cart` slot.
    mobileLayout: { type: Boolean, default: false },
    // State of the voice product entry (idle | listening | resolving), owned by
    // the POS page: the microphone button only renders it.
    voiceState: { type: String, default: 'idle' },
    // Gift card sale entry point: hidden when the cashier cannot sell them.
    canSellGiftCards: { type: Boolean, default: true },
});

const emit = defineEmits(['addToCart', 'resumeCart', 'deleteCart', 'productCreatedAndAddToCart', 'refreshSessionData', 'openCloseSessionModal', 'openHistoryModal', 'update:posMode', 'openScale', 'toggleFullscreen', 'catalogDrawerToggled', 'voiceToggle', 'openGiftCardModal']);
const confirm = useConfirm();
const toast = useToast();
const { isEnabled: numpadEnabled, toggle: toggleNumpad } = useVirtualNumpad();

// --- Lógica de Scroll simplificada ---
const loadedProducts = ref(props.products.data);
const nextCursor = ref(props.products.next_page_url);
const isLoadingMore = ref(false);

// MODIFICACIÓN CLAVE: Este watcher escucha los cambios reales en los props (cuando hay una venta o filtro nuevo)
// y reemplaza los productos cargados en memoria, forzando la actualización visual.
watch(() => props.products, (newProducts) => {
    // Si no estamos en medio de una carga por scroll infinito
    if (!isLoadingMore.value) {
        loadedProducts.value = newProducts.data;
        nextCursor.value = newProducts.next_page_url;
    }
}, { deep: true });

const loadMoreProducts = () => {
    if (!nextCursor.value || isLoadingMore.value) return;
    isLoadingMore.value = true;

    router.get(nextCursor.value, {}, {
        preserveState: true,
        preserveScroll: true,
        only: ['products'],
        onSuccess: (page) => {
            loadedProducts.value.push(...page.props.products.data);
            nextCursor.value = page.props.products.next_page_url;
            isLoadingMore.value = false;
        },
        onError: () => {
            isLoadingMore.value = false;
        },
    });
};

const cartItemCount = computed(() => (props.cartItems || []).reduce(
    (acc, item) => acc + (Number(item.quantity) || 0),
    0,
));

// --- Mobile / tablet: el catálogo vive en un cajón inferior ---
// On small screens the cart owns the main area, so the catalogue and its
// category filters open from the search row as a bottom drawer.
const isCatalogDrawerVisible = ref(false);

/**
 * Places the caret in the search box of the drawer. The panel mounts it when the
 * drawer opens, so the first frames are retried instead of losing the focus.
 */
const focusDrawerSearch = (attempt = 0) => {
    if (!isCatalogDrawerVisible.value) return;

    const input = document.querySelector('.pos-search-input');

    if (input) {
        input.focus();
        return;
    }

    if (attempt < 6) setTimeout(() => focusDrawerSearch(attempt + 1), 60);
};

const openCatalogDrawer = () => {
    isCatalogDrawerVisible.value = true;

    // The drawer opens with the caret already in its search box.
    nextTick(() => focusDrawerSearch());
};

const closeCatalogDrawer = () => {
    isCatalogDrawerVisible.value = false;
};

// The guided tour follows the drawer: it is the only way into the catalogue on
// a phone, so the page needs to know when it opened and closed.
watch(isCatalogDrawerVisible, (isOpen) => emit('catalogDrawerToggled', isOpen));

onMounted(() => {
    window.addEventListener('keydown', handleGlobalKeyDown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleGlobalKeyDown);
    clearTimeout(barcodeTimer);
});

// --- Lógica de Filtros ---
const searchTerm = ref(props.filters.search || '');
const selectedCategoryId = ref(props.filters.category || null);

/**
 * F2: puts the caret back in the barcode / search box so the cashier can scan
 * the next product without touching the mouse.
 */
const focusSearch = () => {
    const input = document.querySelector('.pos-search-input');
    if (input) input.focus();
};

const clearSearch = () => {
    searchTerm.value = '';
    focusSearch();
};

const applyFilters = () => {
    router.get(route('pos.index'), {
        search: searchTerm.value,
        category: selectedCategoryId.value,
    }, {
        preserveState: true,
        preserveScroll: false,
        replace: true,
        only: ['products']
        // El nuevo watch en props.products hará la actualización visual automáticamente
    });
};

watch(searchTerm, debounce(applyFilters, 300));

const handleCategoryFilter = (categoryId) => {
    if (selectedCategoryId.value === categoryId) return;
    selectedCategoryId.value = categoryId;
    applyFilters();
};

/**
 * Menú de categorías para tablet y móvil: en pantallas pequeñas los pills de
 * filtro robaban demasiado alto, así que se concentran en un menú emergente.
 */
const categoryMenu = ref();

// "Todos" ya viene en el listado (id null) como primera opción y selección por defecto.
const categoryMenuItems = computed(() => props.categories.map((category) => ({
    label: category.name,
    count: category.products_count,
    active: selectedCategoryId.value === category.id,
    command: () => handleCategoryFilter(category.id),
})));

// --- Lógica de Detección de Entidades (Ventas / Clientes) ---
const isCheckingEntity = ref(false);
const isSmartSearchHelpVisible = ref(false);

const sanitizeInput = (input) => {
    if (!input) return '';
    return input.replace(/'/g, '-').trim();
};

const checkAndRedirect = async (rawValue) => {
    const query = sanitizeInput(rawValue);
    if (!query || query.length < 3) return false;

    isCheckingEntity.value = true;

    try {
        const response = await axios.get(route('pos.check-entity'), { params: { query } });
        const result = response.data;

        if (result && result.found) {
            confirm.require({
                message: result.message,
                header: 'Entidad detectada',
                icon: 'pi pi-info-circle',
                acceptLabel: 'Ver detalles',
                rejectLabel: 'Cancelar',
                accept: () => {
                    let routeName = 'transactions.show';
                    if (result.type === 'customer') routeName = 'customers.show';
                    if (result.type === 'service_order') routeName = 'service-orders.show';

                    searchTerm.value = '';
                    window.open(route(routeName, result.id), '_blank');
                },
                reject: () => {
                    if (searchTerm.value !== query) {
                        searchTerm.value = query;
                    }
                }
            });
            return true;
        }
    } catch (error) {
        console.error("Error verificando entidad:", error);
    } finally {
        isCheckingEntity.value = false;
    }
    return false;
};

// --- Lógica para Lector de Código de Barras Global ---
let barcodeBuffer = '';
let barcodeTimer = null;

const handleGlobalKeyDown = async (event) => {
    const activeElement = document.activeElement;
    const isSearchInput = activeElement.classList.contains('pos-search-input');
    const isOtherInputFocused = ['INPUT', 'TEXTAREA'].includes(activeElement.tagName) && !isSearchInput;
    const isModalVisible = document.querySelector('.p-dialog-mask.p-component-overlay-enter');

    // The camera scanner owns the terminal while it is open.
    if (isOtherInputFocused || isModalVisible || isScannerVisible.value) {
        return;
    }

    // Alt / Ctrl / Meta combos are commands (toolbar shortcuts), never barcode input.
    if (event.altKey || event.ctrlKey || event.metaKey) {
        return;
    }

    if (event.key === 'Enter') {
        if (barcodeBuffer.length > 2) {
            event.preventDefault();
            const cleanQuery = sanitizeInput(barcodeBuffer);
            const handled = await checkAndRedirect(cleanQuery);
            if (!handled) {
                searchTerm.value = cleanQuery;
            }
            barcodeBuffer = '';
            return;
        }

        if (isSearchInput && searchTerm.value.length > 2) {
            event.preventDefault();
            await handleManualSearch();
            return;
        }
    }

    if (event.key.length > 1) return;

    barcodeBuffer += event.key;

    clearTimeout(barcodeTimer);
    barcodeTimer = setTimeout(() => {
        barcodeBuffer = '';
    }, 200);
};

const handleManualSearch = async () => {
    if (searchTerm.value.length > 2) {
        const cleanQuery = sanitizeInput(searchTerm.value);
        const handled = await checkAndRedirect(cleanQuery);
        if (!handled && searchTerm.value !== cleanQuery) {
            searchTerm.value = cleanQuery;
        }
    }
};

// --- Escáner por cámara (terminales móviles sin lector físico) ---
// Phones and tablets have no hardware scanner, so the search bar offers the
// device camera. The device test is the same one PrintModal uses.
const isTouchTerminal = (() => {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') return false;

    const mobileAgent = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);

    return mobileAgent || ('ontouchstart' in window && window.innerWidth < 1024);
})();

const isScannerVisible = ref(false);

/**
 * A code was read by the camera: it lands in the search box and follows exactly
 * the same path as the hardware scanner (folio/customer lookup first, then the
 * product filter).
 *
 * @param {string} code
 */
const handleScannedCode = async (code) => {
    isScannerVisible.value = false;

    const cleanQuery = sanitizeInput(code);
    if (!cleanQuery) return;

    searchTerm.value = cleanQuery;
    await handleManualSearch();
};

// --- Lógica del Menú de Sesión y Modales ---
const menu = ref();
const sessionTrigger = ref(null);

const cashBalance = computed(() => {
    if (!props.activeSession) return 0;
    const cashSales = props.activeSession.payments
        ? props.activeSession.payments
            .filter(p => p && p.payment_method === 'efectivo' && p.status === 'completado')
            .reduce((sum, p) => sum + parseFloat(p.amount), 0)
        : 0;
    const inflows = props.activeSession.cash_movements
        .filter(m => m.type === 'ingreso')
        .reduce((sum, m) => sum + parseFloat(m.amount), 0);
    const outflows = props.activeSession.cash_movements
        .filter(m => m.type === 'egreso')
        .reduce((sum, m) => sum + parseFloat(m.amount), 0);
    return (parseFloat(props.activeSession.opening_cash_balance) || 0) + cashSales + inflows - outflows;
});

const cardTotal = computed(() => props.activeSession?.totals?.card || 0);
const transferTotal = computed(() => props.activeSession?.totals?.transfer || 0);

/** Cash collected in the shift (without opening balance or movements). */
const cashSalesTotal = computed(() => props.activeSession?.payments
    ? props.activeSession.payments
        .filter(p => p && p.payment_method === 'efectivo' && p.status === 'completado')
        .reduce((sum, p) => sum + (parseFloat(p.amount) || 0), 0)
    : 0);

/** Amounts of the summary follow the shift audit format: es-MX with separators. */
const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value) || 0);

/** Payment method tones shared with the shift audit table (CloseSessionAuditTable). */
const methodTones = {
    cash: 'bg-[#F0FDF4] text-[#32A786] dark:bg-accent-green-soft dark:text-accent-green-strong',
    card: 'bg-[#EFF6FF] text-[#2563EB] dark:bg-accent-blue-soft dark:text-accent-blue-strong',
    transfer: 'bg-[#FFF7ED] text-[#F97F2A] dark:bg-accent-orange-soft dark:text-accent-orange-strong',
};

const sessionPaymentRows = computed(() => [
    { key: 'cash', label: 'Efectivo', icon: 'pi pi-money-bill', amount: cashSalesTotal.value },
    { key: 'card', label: 'Tarjeta', icon: 'pi pi-credit-card', amount: cardTotal.value },
    { key: 'transfer', label: 'Transferencia', icon: 'pi pi-arrows-h', amount: transferTotal.value },
]);

const isCashMovementModalVisible = ref(false);
const movementType = ref('ingreso');

/** Opens the cash movement dialog. `type` only preselects ingreso or retiro. */
const openCashMovementModal = (type = 'ingreso') => {
    movementType.value = type;
    isCashMovementModalVisible.value = true;
};

/**
 * The summary owns the single cash action: ingreso and retiro share the same
 * dialog, so the cashier picks the direction inside. The popup closes first so
 * the movement dialog never stacks over an open menu.
 */
const openCashMovementFromSummary = () => {
    menu.value?.hide();
    openCashMovementModal();
};

// --- Manual cash movements of the shift (ingresos / retiros) ---
const cashMovements = computed(() => props.activeSession?.cash_movements ?? []);

const movementsByType = (type) => cashMovements.value.filter(m => m && m.type === type);

const movementTotals = computed(() => [
    {
        key: 'ingreso',
        label: 'Ingresos',
        icon: 'pi pi-arrow-down-left',
        tone: 'bg-[#F0FDF4] text-[#32A786] dark:bg-accent-green-soft dark:text-accent-green-strong',
        amount: movementsByType('ingreso').reduce((sum, m) => sum + (parseFloat(m.amount) || 0), 0),
    },
    {
        key: 'egreso',
        label: 'Retiros',
        icon: 'pi pi-arrow-up-right',
        tone: 'bg-red-50 text-red-500 dark:bg-red-900/25 dark:text-red-400',
        amount: movementsByType('egreso').reduce((sum, m) => sum + (parseFloat(m.amount) || 0), 0),
    },
]);


const handleMovementSubmitted = () => {
    emit('refreshSessionData');
};

const op = ref();
const pendingCartsTrigger = ref(null);
const toggleOverlay = (event) => op.value.toggle(event);

/**
 * F4: opens the pending carts popover anchored to its toolbar button, so the
 * shortcut lands on the exact same panel as the click. Pressing it again closes
 * the panel, like the button does.
 */
const openPendingCarts = () => {
    if (!pendingCartsTrigger.value) return;
    op.value.toggle({ currentTarget: pendingCartsTrigger.value });
};

const isDetailModalVisible = ref(false);
const selectedProductForModal = ref(null);
const showProductDetails = (product) => {
    selectedProductForModal.value = product;
    isDetailModalVisible.value = true;
};
const isCreateProductModalVisible = ref(false);
const isOrdersModalVisible = ref(false);
const isKeyboardShortcutsModalVisible = ref(false);

// --- Online store orders in real time --------------------------------------
// Every new order of the store is announced on the channel of the business: the
// badge of the toolbar button counts the ones nobody has reviewed yet and the
// dialog refreshes in place while it is open, so the cashier never reloads.
const ordersToReview = ref(props.pendingOnlineOrders);
const ordersRefreshToken = ref(0);

const formatMoney = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);

/** The broadcast carries the fresh count, so the badge never drifts. */
const applyReviewCount = (payload) => {
    const count = Number(payload?.pending_review_count);

    if (Number.isFinite(count)) ordersToReview.value = count;
};

useOnlineOrderNotifications({
    channel: props.onlineOrdersChannel,
    onPlaced: (payload) => {
        applyReviewCount(payload);
        ordersRefreshToken.value += 1;

        toast.add({
            severity: 'info',
            summary: 'Nuevo pedido en línea',
            detail: `#${payload.order_number} · ${payload.customer_name} · ${formatMoney(payload.total)}. Revísalo en Pedidos.`,
            life: 8000,
        });
    },
    onStatusChanged: (payload) => {
        applyReviewCount(payload);
        ordersRefreshToken.value += 1;
    },
    onRemoved: (payload) => {
        // The store discarded an unpaid order: drop it from the board silently.
        applyReviewCount(payload);
        ordersRefreshToken.value += 1;
    },
});

// A page reload brings a fresh count straight from the server.
watch(() => props.pendingOnlineOrders, (value) => {
    ordersToReview.value = Number(value) || 0;
});

/** The dialog read the board: its count is the truth of this moment. */
const syncReviewCount = (count) => {
    ordersToReview.value = Number(count) || 0;
};

const handleProductCreated = (newProduct) => {
    emit('productCreatedAndAddToCart', newProduct);
};

// --- Product view: grid or list (remembered between shifts) ---
const PRODUCT_VIEW_STORAGE_KEY = 'pos.productView';

const readStoredProductView = () => {
    if (typeof window === 'undefined') return 'grid';

    return window.localStorage.getItem(PRODUCT_VIEW_STORAGE_KEY) === 'list' ? 'list' : 'grid';
};

const productView = ref(readStoredProductView());

watch(productView, (view) => {
    window.localStorage.setItem(PRODUCT_VIEW_STORAGE_KEY, view);
});

const toggleProductView = () => {
    productView.value = productView.value === 'grid' ? 'list' : 'grid';
};

// --- Toolbar actions ---
// Each one has a named entry point: the toolbar buttons and the keyboard
// shortcuts (Alt + letter, see Composables/posShortcuts.js) run the same code.
const openOrders = () => {
    isOrdersModalVisible.value = true;
};

const openCreateProduct = () => {
    isCreateProductModalVisible.value = true;
};

/** Gift card sale: the dialog and the payment live in the POS page. */
const openGiftCardModal = () => {
    emit('openGiftCardModal');
};

/** Opens the session summary anchored to its toolbar button, like F4 does. */
const openSessionSummary = () => {
    if (!sessionTrigger.value) return;
    menu.value.toggle({ currentTarget: sessionTrigger.value });
};

/**
 * Close register action: the modal lives in the POS page (it needs the active
 * session), so the panel only asks for it. The button and Alt + X share it.
 */
const openCloseSessionModal = () => {
    emit('openCloseSessionModal');
};

const togglePosMode = () => {
    emit('update:posMode', props.posMode === 'retail' ? 'food' : 'retail');
};

const openBulkProducts = () => {
    emit('openScale');
};

/**
 * Toolbar overflow: the actions a cashier changes once per shift (POS mode,
 * catalogue view, on-screen keyboard, bulk products and shortcuts) live here so
 * the bar keeps only the large touch targets.
 *
 * Every row carries the `shortcut` of its action so the `#item` slot can print
 * the key on the right, exactly like the help modal does.
 */
const moreOptionsMenu = ref();
const toggleMoreOptions = (event) => {
    moreOptionsMenu.value.toggle(event);
};

const moreOptionsItems = computed(() => [
    {
        label: props.posMode === 'retail' ? 'Cambiar a comandas' : 'Cambiar a retail',
        icon: props.posMode === 'retail' ? 'pi pi-receipt' : 'pi pi-shop',
        shortcut: shortcutDisplay('togglePosMode'),
        command: togglePosMode,
    },
    {
        label: productView.value === 'grid' ? 'Vista de lista' : 'Vista de cuadrícula',
        icon: productView.value === 'grid' ? 'pi pi-list' : 'pi pi-th-large',
        shortcut: shortcutDisplay('toggleProductView'),
        command: toggleProductView,
    },
    {
        label: numpadEnabled.value ? 'Desactivar teclado virtual' : 'Activar teclado virtual',
        icon: 'pi pi-mobile',
        shortcut: shortcutDisplay('toggleNumpad'),
        command: () => toggleNumpad(),
    },
    {
        label: 'Productos a granel',
        icon: 'pi pi-box',
        shortcut: shortcutDisplay('openScale'),
        command: openBulkProducts,
    },
    { separator: true },
    {
        label: 'Atajos de teclado',
        icon: 'pi pi-bolt',
        command: () => { isKeyboardShortcutsModalVisible.value = true; },
    },
]);

/**
 * Tooltip text with the key of the action appended: "Resumen de sesión (Alt + C)".
 * The key comes from the catalogue, so a tooltip can never advertise a combo
 * the terminal does not listen to.
 */
const withShortcut = (label, action) => {
    const shortcut = shortcutDisplay(action);

    return shortcut ? `${label} (${shortcut})` : label;
};

/** Session menu row: closes the popup and lets the POS page open the history. */
const openHistoryFromMenu = () => {
    menu.value?.hide();
    emit('openHistoryModal');
};

// The POS page orchestrates the keyboard shortcuts, so it drives these through a ref.
defineExpose({
    focusSearch,
    openPendingCarts,
    openOrders,
    openCreateProduct,
    openSessionSummary,
    togglePosMode,
    toggleVirtualNumpad: toggleNumpad,
    openBulkProducts,
    toggleProductView,
    openCloseSessionModal,
    openGiftCardModal,
});
</script>

<template>
    <div class="flex flex-col h-full bg-white dark:bg-[#232323] p-4 lg:p-6 rounded-3xl border border-gray-100 dark:border-[#3a3a3a] shadow-sm"
        :class="mobileLayout ? '!p-3' : ''">

        <!-- HEADER -->
        <div class="flex-shrink-0">
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center"
                :class="mobileLayout ? 'gap-2 mb-2' : 'gap-4 mb-6'">

                <div class="flex items-center gap-4">
                    <h1 class="hidden lg:block text-2xl md:text-3xl font-light tracking-tight text-gray-900 dark:text-white m-0">Registrar ventas</h1>

                    <!-- Videotutoriales del punto de venta (oculto si el módulo no tiene videos) -->
                    <TutorialHelp module="pos" />

                    <!-- Badge Caja Activa (Estilo Telemetría). En móvil vive en el resumen de caja: el terminal necesita cada píxel de alto. -->
                    <div v-if="activeSession && !mobileLayout" class="flex items-center gap-2 bg-gray-50 dark:bg-[#1a1a1a] px-3 py-1.5 rounded-full border border-gray-200 dark:border-[#3a3a3a] shadow-inner">
                        <span class="w-2 h-2 rounded-full bg-green-500 shadow-[0_0_8px_rgba(34,197,94,0.8)] animate-pulse"></span>
                        <span class="font-bold text-gray-600 dark:text-gray-300 tracking-widest uppercase m-0 text-2xs">
                            Caja: {{ activeSession.cash_register.name }}
                        </span>
                    </div>
                </div>

                <!-- Botones de Acción Superiores -->
                <div class="flex flex-wrap items-center gap-2"
                    :class="mobileLayout ? 'gap-1.5 [&_.p-button]:!w-9 [&_.p-button]:!h-9' : ''">
                    <!-- Gift card sale: the brand action of the toolbar, its own sale paid in cash -->
                    <Button v-if="canSellGiftCards" @click="openGiftCardModal" icon="pi pi-gift"
                        rounded v-tooltip.bottom="'Vender tarjeta de regalo'"
                        aria-label="Vender tarjeta de regalo"
                        class="!w-10 !h-10 !text-white transition-transform hover:!scale-105 !shadow-[0_10px_24px_-10px_rgba(254,106,18,0.95)]" />

                    <!-- Pedidos: el badge cuenta los pedidos en línea sin revisar -->
                    <div class="relative inline-flex">
                        <Button @click="openOrders" severity="secondary" icon="pi pi-truck" rounded
                            v-tooltip.bottom="withShortcut('Pedidos y saldos pendientes', 'orders')"
                            :aria-label="ordersToReview ? `Pedidos, ${ordersToReview} por revisar` : 'Pedidos'"
                            class="!w-10 !h-10 transition-colors" />
                        <Badge v-if="ordersToReview" :value="ordersToReview > 9 ? '9+' : ordersToReview" severity="danger"
                            class="absolute top-0 right-0 transform translate-x-1/4 -translate-y-1/4 !text-2xs pointer-events-none"
                            size="small" />
                    </div>

                    <Button @click="openCreateProduct" severity="secondary" icon="pi pi-plus" rounded
                        v-tooltip.bottom="withShortcut('Agregar producto', 'createProduct')"
                        class="!w-10 !h-10 transition-colors" />

                    <!-- The summary popup is anchored to this wrapper, so Alt + C opens it in place -->
                    <div ref="sessionTrigger" class="inline-flex">
                        <Button @click="openSessionSummary" severity="secondary" icon="pi pi-wallet" rounded
                            v-tooltip.bottom="withShortcut('Resumen de caja', 'sessionSummary')"
                            class="!w-10 !h-10 transition-colors" />
                    </div>

                    <!-- The summary popup is content-only: its actions live inside the cards -->
                    <Menu ref="menu" :model="[]" :popup="true"
                        :pt="{ root: { class: '!min-w-[22rem] !max-w-[24rem] !rounded-3xl !border-gray-200 dark:!border-[#3a3a3a]' } }">
                        <template #end>
                            <div class="px-4 py-3 m-2 space-y-4 max-h-[70vh] overflow-y-auto">
                                <!-- Caja de la sesión: en móvil el encabezado ya no lo muestra -->
                                <div v-if="activeSession"
                                    class="flex items-center gap-2 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] px-3 py-2">
                                    <span class="w-2 h-2 rounded-full bg-green-500 shadow-[0_0_8px_rgba(34,197,94,0.8)] animate-pulse"></span>
                                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Caja</span>
                                    <span class="ml-auto truncate text-sm font-medium text-gray-900 dark:text-white m-0">
                                        {{ activeSession.cash_register.name }}
                                    </span>
                                </div>

                                <!-- Efectivo en caja: el único monto que vive en el cajón + su acción -->
                                <div class="rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] p-3 space-y-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center shrink-0"
                                            :class="methodTones.cash">
                                            <i class="pi pi-wallet !text-sm"></i>
                                        </div>
                                        <div class="min-w-0">
                                            <span class="block text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Efectivo en caja</span>
                                            <p class="text-xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums whitespace-nowrap">
                                                {{ formatCurrency(cashBalance) }}
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Ingresos y retiros de la sesión: compactos, en dos columnas bajo el efectivo -->
                                    <div v-if="activeSession" class="grid grid-cols-2 gap-2">
                                        <div v-for="total in movementTotals" :key="total.key"
                                            class="min-w-0 rounded-xl border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#232323] px-2.5 py-2">
                                            <div class="flex items-center gap-1.5">
                                                <span class="w-6 h-6 rounded-lg flex items-center justify-center shrink-0" :class="total.tone">
                                                    <i :class="[total.icon, '!text-3xs']"></i>
                                                </span>
                                                <span class="truncate text-3xs uppercase tracking-widest font-bold text-gray-500 m-0">{{ total.label }}</span>
                                            </div>
                                            <p class="m-0 mt-1 truncate font-mono text-xs font-medium text-gray-900 dark:text-white tabular-nums">
                                                {{ formatCurrency(total.amount) }}
                                            </p>
                                        </div>
                                    </div>

                                    <Button label="Movimiento de caja" icon="pi pi-arrow-right-arrow-left"
                                        severity="secondary" outlined @click="openCashMovementFromSummary"
                                        class="w-full !rounded-full !text-2xs !uppercase !tracking-widest !font-bold !py-2" />
                                </div>

                                <!-- Ventas de la sesión por método de pago -->
                                <div class="space-y-2">
                                    <span class="block text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 px-1">Ventas (sesión)</span>

                                    <div v-for="row in sessionPaymentRows" :key="row.key"
                                        class="flex items-center gap-3 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] px-3 py-2.5">
                                        <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0"
                                            :class="methodTones[row.key]">
                                            <i :class="[row.icon, '!text-xs']"></i>
                                        </div>
                                        <span class="flex-grow min-w-0 truncate text-sm text-gray-700 dark:text-gray-200">{{ row.label }}</span>
                                        <span class="shrink-0 font-mono text-sm font-medium text-gray-900 dark:text-white tabular-nums whitespace-nowrap">
                                            {{ formatCurrency(row.amount) }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Historial de la sesión, dentro del resumen y debajo de los totales -->
                            <button type="button" @click="openHistoryFromMenu"
                                class="w-[calc(100%-2rem)] mx-4 mb-3 flex items-center gap-2 px-3 py-2.5 rounded-xl text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-[#2a2a2a] transition-colors">
                                <i class="pi pi-replay !text-xs"></i>
                                <span>Ver resumen</span>
                            </button>
                        </template>
                    </Menu>

                    <button ref="pendingCartsTrigger" @click="toggleOverlay" class="relative group">
                        <Button icon="pi pi-shopping-cart" severity="secondary" rounded aria-label="Carritos en espera" v-tooltip.bottom="withShortcut('Carritos en espera', 'pendingCarts')"
                            class="!w-10 !h-10 transition-colors" />
                        <Badge v-if="pendingCarts.length" :value="pendingCarts.length" severity="contrast"
                            class="absolute top-0 right-0 transform translate-x-1/4 -translate-y-1/4 !text-2xs" size="small">
                        </Badge>
                    </button>

                    <Button v-if="isFullscreenSupported" @click="$emit('toggleFullscreen')"
                        :icon="isFullscreen ? 'pi pi-window-minimize' : 'pi pi-expand'" severity="secondary" rounded
                        v-tooltip.bottom="isFullscreen ? 'Salir de pantalla completa (F11)' : 'Pantalla completa (F11)'"
                        class="!w-10 !h-10 transition-colors" />

                    <!-- More options: sales mode, virtual keypad, bulk scale and shortcuts -->
                    <Button @click="toggleMoreOptions" icon="pi pi-ellipsis-v" severity="secondary" rounded aria-haspopup="true"
                        v-tooltip.bottom="'Más opciones'"
                        class="!w-10 !h-10 transition-colors" />

                    <!-- The `#item` slot prints the shortcut on the right: PrimeVue 4 no longer renders `item.shortcut` on its own -->
                    <Menu ref="moreOptionsMenu" :model="moreOptionsItems" :popup="true"
                        >
                        <template #item="{ item, label, props }">
                            <div v-bind="props.action">
                                <div class="flex w-full items-center justify-between gap-4">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span v-bind="props.icon" />
                                        <span v-bind="props.label" class="truncate">{{ label }}</span>
                                    </span>
                                    <kbd v-if="item.shortcut"
                                        class="shrink-0 rounded-lg border border-gray-200 bg-gray-50 px-1.5 py-1 font-mono text-2xs leading-none text-gray-500 dark:border-[#3a3a3a] dark:bg-[#1a1a1a] dark:text-gray-400">
                                        {{ item.shortcut }}
                                    </kbd>
                                </div>
                            </div>
                        </template>
                    </Menu>

                    <Button @click="openCloseSessionModal" severity="danger" icon="pi pi-power-off" rounded
                        v-tooltip.bottom="withShortcut('Cerrar caja', 'closeSession')"
                        class="!w-10 !h-10 transition-all ml-2" />

                    <Popover ref="op">
                        <PendingCartsPopover :carts="pendingCarts" @resume-cart="$emit('resumeCart', $event)"
                            @delete-cart="$emit('deleteCart', $event)" />
                    </Popover>
                </div>
            </div>

            <!-- BARRA DE BÚSQUEDA INTEGRADA -->
            <div v-if="!mobileLayout"
                class="mb-6 flex flex-col md:flex-row gap-2 bg-gray-50 dark:bg-[#1a1a1a] p-2 rounded-3xl border border-gray-100 dark:border-[#3a3a3a] transition-colors focus-within:border-gray-300 dark:focus-within:border-[#4a4a4a]">
                <div class="flex flex-grow items-center gap-2">
                    <div class="relative flex-grow">
                        <IconField iconPosition="left" class="w-full">
                            <InputIcon v-if="!isCheckingEntity" class="pi pi-search" />
                            <InputIcon v-else class="pi pi-spin pi-spinner font-bold" />
                            <InputText v-model="searchTerm" @keydown.enter="handleManualSearch"
                                placeholder="Escanear o buscar producto..."
                                class="w-full pos-search-input !pl-10 !py-3"
                                :pt="{
                                    root: { class: '!border-0 !bg-transparent !shadow-none focus:!outline-none focus:!shadow-none' }
                                }" />
                        </IconField>

                        <button v-if="searchTerm" @click="clearSearch"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-red-500 transition-colors size-7 flex items-center justify-center rounded-full hover:bg-gray-200 dark:hover:bg-[#2a2a2a]"
                            type="button" aria-label="Limpiar búsqueda">
                            <i class="pi pi-times !text-xs font-bold"></i>
                        </button>
                    </div>

                    <!-- Escáner por cámara: los terminales móviles no tienen lector físico -->
                    <Button v-if="isTouchTerminal" @click="isScannerVisible = true" icon="pi pi-camera" rounded
                        aria-label="Escanear con la cámara" v-tooltip.bottom="'Escanear con la cámara'"
                        class="!w-11 !h-11 !shrink-0 transition-colors" />

                    <!-- Dictado por voz: la misma entrada que el atajo Alt + M -->
                    <VoiceButton :state="voiceState" @toggle="emit('voiceToggle')" />
                </div>

                <Button label="Búsqueda inteligente" severity="secondary" icon="pi pi-sparkles"
                    @click="isSmartSearchHelpVisible = true"
                    class="!text-xs !uppercase !tracking-widest !font-bold transition-all md:w-auto w-full" />
            </div>

            <!-- DISPARADOR DE BÚSQUEDA (móvil): abre el catálogo en un cajón inferior -->
            <div v-else class="mb-2 flex items-center gap-2">
                <button type="button" data-tour="pos-mobile-search" @click="openCatalogDrawer" aria-label="Buscar productos"
                    class="flex min-w-0 flex-grow items-center gap-2 rounded-full border border-gray-100 bg-gray-50 px-3 py-2 text-left transition-colors active:bg-gray-100 dark:border-[#3a3a3a] dark:bg-[#1a1a1a] dark:active:bg-[#2a2a2a]">
                    <i class="pi pi-search !text-sm text-gray-500"></i>
                    <span class="min-w-0 flex-grow truncate text-sm text-gray-500 dark:text-gray-400">
                        {{ searchTerm || 'Buscar o escanear producto' }}
                    </span>
                </button>

                <!-- Dictado por voz: la misma entrada que el atajo Alt + M -->
                <VoiceButton :state="voiceState" @toggle="emit('voiceToggle')" />
            </div>

            <!-- FILTROS DE CATEGORÍA -->
            <CategoryFilters v-if="!mobileLayout" :categories="categories" :active-category-id="selectedCategoryId"
                @filter="handleCategoryFilter" class="mb-4" />
        </div>

        <!-- CONTENEDOR DE PRODUCTOS (escritorio) -->
        <CatalogProducts v-if="!mobileLayout" :products="loadedProducts" :product-view="productView"
            :cart-items="cartItems" :loading-more="isLoadingMore" @load-more="loadMoreProducts"
            @show-details="showProductDetails" @add-to-cart="$emit('addToCart', $event)" />

        <!-- ÁREA PRINCIPAL (móvil): el carrito ocupa el lugar del catálogo -->
        <div v-else class="mt-1 flex min-h-0 flex-grow flex-col">
            <slot name="cart">
                <div class="flex flex-col items-center justify-center py-12 text-center">
                    <i class="pi pi-shopping-cart mb-3 !text-3xl text-gray-400"></i>
                    <p class="m-0 text-sm text-gray-500">Agrega productos para comenzar la venta.</p>
                </div>
            </slot>
        </div>

        <!-- MODALES HIJOS -->
        <ProductDetailModal v-model:visible="isDetailModalVisible" :product="selectedProductForModal"
            @addToCart="$emit('addToCart', $event)" />
        <CreateProductModal v-model:visible="isCreateProductModalVisible" @created="handleProductCreated" />
        <CashMovementModal v-if="activeSession" v-model:visible="isCashMovementModalVisible" :type="movementType"
            :session-id="activeSession.id" @submitted="handleMovementSubmitted" />

        <OrdersModal v-model:visible="isOrdersModalVisible" :has-online-store="hasOnlineStore"
            :active-session="activeSession" :bank-accounts="bankAccounts"
            :refresh-token="ordersRefreshToken" @review-count="syncReviewCount" />

        <KeyboardShortcutsModal v-model:visible="isKeyboardShortcutsModalVisible" />

        <!-- Escáner por cámara del dispositivo (móvil y tablet) -->
        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedCode" />

        <!-- MODAL AYUDA BÚSQUEDA INTELIGENTE -->
        <Dialog v-model:visible="isSmartSearchHelpVisible" modal header="Búsqueda inteligente"
            class="w-full max-w-3xl"
            :breakpoints="{ '960px': '75vw', '640px': '95vw' }"
            :pt="{
                root: { class: 'overflow-hidden' },
                header: { class: 'px-8 py-6' },
                title: { class: 'text-xl md:text-2xl font-light tracking-tight m-0' },
                content: { class: 'px-8 py-6' },
                footer: { class: 'px-8 py-4' }
            }">

            <div class="space-y-6">
                <!-- Info Banner -->
                <div class="bg-blue-50 dark:bg-blue-900/10 p-5 rounded-2xl flex gap-4 items-start border border-blue-100 dark:border-blue-900/30">
                    <div class="bg-blue-100 dark:bg-blue-900/30 w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0">
                        <i class="pi pi-info-circle !text-xl text-blue-600 dark:text-blue-400"></i>
                    </div>
                    <div>
                        <h4 class="font-medium text-lg text-blue-900 dark:text-blue-300 m-0 mb-1 tracking-tight">¿Cómo funciona?</h4>
                        <p class="text-sm text-blue-800 dark:text-blue-200/70 m-0 leading-relaxed">
                            La barra principal no solo encuentra productos. Detecta automáticamente códigos de tickets o teléfonos de clientes.
                            Escribe o escanea y presiona <kbd class="bg-white dark:bg-[#1a1a1a] text-xs px-2 py-1 rounded-md shadow-sm border border-blue-200 dark:border-blue-800 font-mono text-blue-900 dark:text-blue-300 mx-1">Enter</kbd> para activar la búsqueda.
                        </p>
                    </div>
                </div>

                <!-- Cards explicativas -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] rounded-2xl p-5 hover:border-primary-500/50 transition-colors group">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-10 h-10 rounded-full bg-white dark:bg-[#232323] flex items-center justify-center shadow-sm text-primary-500">
                                <i class="pi pi-receipt !text-lg"></i>
                            </div>
                            <h3 class="font-medium text-lg text-gray-900 dark:text-white m-0 tracking-tight">Folios de venta</h3>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4 m-0 leading-relaxed">
                            Escanea un ticket o escribe el folio (ej: <span class="tabular-nums bg-white dark:bg-[#232323] px-1.5 py-0.5 rounded border border-gray-200 dark:border-gray-700">V-001</span>).
                        </p>
                        <ul class="text-xs uppercase tracking-wide space-y-3 text-gray-600 dark:text-gray-400 m-0 p-0 list-none">
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-green-500"></i> Cancelaciones rápidas</li>
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-green-500"></i> Devoluciones y cambios</li>
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-green-500"></i> Pagos a créditos</li>
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-green-500"></i> Reimpresión de tickets</li>
                        </ul>
                    </div>

                    <div class="bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] rounded-2xl p-5 hover:border-purple-500/50 transition-colors group">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-10 h-10 rounded-full bg-white dark:bg-[#232323] flex items-center justify-center shadow-sm text-purple-500">
                                <i class="pi pi-user !text-lg"></i>
                            </div>
                            <h3 class="font-medium text-lg text-gray-900 dark:text-white m-0 tracking-tight">Clientes</h3>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4 m-0 leading-relaxed">
                            Escribe el teléfono a 10 dígitos o busca por nombre exacto.
                        </p>
                        <ul class="text-xs uppercase tracking-wide space-y-3 text-gray-600 dark:text-gray-400 m-0 p-0 list-none">
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-purple-500"></i> Abonar saldo pendiente</li>
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-purple-500"></i> Historial de apartados</li>
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-purple-500"></i> Imprimir estado de cuenta</li>
                            <li class="flex items-center gap-2"><i class="pi pi-check-circle text-purple-500"></i> Ajustes de saldo</li>
                        </ul>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end">
                    <Button label="Entendido" icon="pi pi-check" @click="isSmartSearchHelpVisible = false" autofocus class="!uppercase !tracking-widest !text-xs !font-bold px-8" />
                </div>
            </template>
        </Dialog>

        <!-- CAJÓN DEL CATÁLOGO (móvil): buscador, filtros y productos -->
        <Drawer v-if="mobileLayout" v-model:visible="isCatalogDrawerVisible" position="bottom"
            :pt="{
                root: { class: '!h-[97vh] !rounded-t-3xl !border-t !border-gray-200 dark:!border-[#3a3a3a]' },
                header: { class: '!px-4 !py-2 !border-b !border-gray-100 dark:!border-[#3a3a3a]' },
                title: { class: '!text-base !font-light !tracking-tight' },
                content: { class: '!p-0 !overflow-hidden' },
                footer: { class: '!px-4 !py-2 !border-t !border-gray-100 dark:!border-[#3a3a3a]' },
            }">
            <template #header>
                <div class="flex w-full items-center justify-between gap-3 pr-2">
                    <h2 class="m-0 text-base font-light tracking-tight text-gray-900 dark:text-white">Productos</h2>
                    <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">
                        {{ loadedProducts.length }} resultados
                    </span>
                </div>
            </template>

            <div class="flex h-full min-h-0 flex-col gap-2.5 px-3 pb-1 pt-2">
                <div class="flex shrink-0 items-center gap-2">
                    <IconField iconPosition="left" class="w-full">
                        <InputIcon v-if="!isCheckingEntity" class="pi pi-search" />
                        <InputIcon v-else class="pi pi-spin pi-spinner font-bold" />

                        <InputText v-model="searchTerm" @keydown.enter="handleManualSearch"
                            placeholder="Escanear o buscar producto..." class="pos-search-input w-full !py-1.5 !pl-9 !text-xs" />
                    </IconField>

                    <Button v-if="searchTerm" @click="clearSearch" icon="pi pi-times" rounded severity="secondary"
                        aria-label="Limpiar búsqueda" class="!h-9 !w-9 !shrink-0" />

                    <!-- Escáner por cámara: los terminales móviles no tienen lector físico -->
                    <Button v-if="isTouchTerminal" @click="isScannerVisible = true" icon="pi pi-camera" rounded
                        aria-label="Escanear con la cámara" class="!h-9 !w-9 !shrink-0" />

                    <!-- Filtros de categoría: en tablet y móvil viven en un menú para no robar alto -->
                    <Button icon="pi pi-folder" rounded severity="secondary" aria-label="Filtrar por categoría"
                        @click="categoryMenu.toggle($event)" class="!h-9 !w-9 !shrink-0"
                        :pt="{ root: { class: selectedCategoryId ? '!bg-accent-orange-soft !text-accent-orange-strong' : '' } }" />

                    <Menu ref="categoryMenu" :model="categoryMenuItems" :popup="true"
                        :pt="{ root: { class: '!w-64 !max-h-[60vh] !rounded-2xl' } }">
                        <template #item="{ item, props: itemProps }">
                            <div v-bind="itemProps.action" class="flex items-center gap-2 !rounded-xl !px-3 !py-2"
                                :class="item.active ? 'bg-accent-orange-soft text-accent-orange-strong' : ''">
                                <i class="pi !text-xs" :class="item.active ? 'pi-check-circle' : 'pi-folder'"></i>
                                <span class="min-w-0 flex-grow truncate text-sm">{{ item.label }}</span>
                                <span v-if="item.count !== null"
                                    class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-2xs font-bold tracking-widest text-gray-600 dark:bg-[#2a2a2a] dark:text-gray-300">
                                    {{ item.count }}
                                </span>
                            </div>
                        </template>
                    </Menu>
                </div>

                <CatalogProducts :products="loadedProducts" :product-view="productView" :cart-items="cartItems"
                    :loading-more="isLoadingMore" :grid-class="'grid-cols-2 sm:grid-cols-3 gap-2'"
                    @load-more="loadMoreProducts" @show-details="showProductDetails"
                    @add-to-cart="$emit('addToCart', $event)" />
            </div>

            <template #footer>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-2xs font-bold uppercase tracking-widest text-gray-500">
                        {{ cartItemCount }} {{ cartItemCount === 1 ? 'artículo en el carrito' : 'artículos en el carrito' }}
                    </span>

                    <Button label="Ver carrito" icon="pi pi-shopping-cart" data-tour="pos-mobile-view-cart" @click="closeCatalogDrawer"
                        class="!rounded-full !px-5" />
                </div>
            </template>
        </Drawer>


    </div>
</template>