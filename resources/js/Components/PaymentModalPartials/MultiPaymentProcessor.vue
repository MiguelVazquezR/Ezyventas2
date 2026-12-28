<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';
import Button from 'primevue/button';
import InputNumber from '@/Components/Inputs/LiveInputNumber.vue';
import Select from 'primevue/select';
import DatePicker from 'primevue/datepicker';
import ToggleSwitch from 'primevue/toggleswitch';
import { useVirtualNumpad } from '@/Composables/useVirtualNumpad';
import VirtualNumpad from '@/Components/VirtualNumpad.vue';

// --- Props ---
const props = defineProps({
    totalAmount: { type: Number, required: true },
    client: { type: Object, default: null },
    transactionType: { type: String, required: true },
    bankAccounts: { type: Array, required: true },
    bankAccountOptions: { type: Array, required: true },
    defaultBankAccountId: { type: [Number, String], default: null },
    loading: { type: Boolean, default: false },
    // Methods the sale accepts (null = every method). A cash-only sale passes
    // `['efectivo']` and the rest of the buttons never render.
    allowedMethods: { type: Array, default: null },
});

// --- Emits ---
const emit = defineEmits(['submit', 'add-account', 'cancel']);

const { isEnabled: numpadEnabled, open: openNumpad, close: closeNumpad } = useVirtualNumpad();

const numpadInputProps = computed(() => {
    if (!numpadEnabled.value) return {};
    return { readonly: true, inputmode: 'none' };
});

// El monto se alinea a la derecha en el modo combinado, como en el ticket de caja.
const mixedAmountInputProps = computed(() => ({ ...numpadInputProps.value, class: '!text-right' }));

// --- Formateador ---
const formatCurrency = (value) => {
    if (typeof value !== 'number') return '$0.00';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
};

// --- Estado Interno: Lista de Pagos y Saldo ---
const payments = ref([]);
const useBalance = ref(true);
const allowMixedPayments = ref(false);
const expirationDate = ref(null); // Renombrado internamente para ser más genérico (Apartado o Crédito)

// Estilo del interruptor de PrimeVue (mismo tamaño que usa el resto de la app).
const togglePt = {
    root: { class: '!w-12 !h-5' },
};

// --- Configurar fecha default al cambiar a modo Apartado O Crédito ---
watch(() => props.transactionType, (newType) => {
    // APLICAR REGLA: Si es Apartado O Crédito, requerir fecha y setear 30 días default
    if (newType === 'apartado' || newType === 'credito') {
        const defaultDate = new Date();
        defaultDate.setDate(defaultDate.getDate() + 30); // Default 30 días
        expirationDate.value = defaultDate;
    } else {
        expirationDate.value = null;
    }
}, { immediate: true });

// --- Título dinámico ---
const currentTransactionInfo = computed(() => {
    switch (props.transactionType) {
        case 'contado':
            return {
                id: 'contado',
                label: 'Pago al contado',
                image: '/images/contado.webp',
                bgColor: '#C5E0F7',
                textColor: '#3D5F9B',
            };
        case 'credito':
            return {
                id: 'credito',
                label: 'A Crédito / Pagos',
                image: '/images/credito.webp',
                bgColor: '#FFCD87',
                textColor: '#603814',
            };
        case 'apartado':
            return {
                id: 'apartado',
                label: 'Sistema de apartado',
                image: '/images/apartado.webp',
                bgColor: '#FFC9E9',
                textColor: '#862384',
            };
        case 'balance':
            return {
                id: 'balance',
                label: 'Abono a saldo',
                image: '/images/efectivo.webp',
                bgColor: '#E5E7EB',
                textColor: '#374151',
            };
        case 'flexible':
            return {
                id: 'flexible',
                label: 'Abono a orden',
                image: '/images/contado.webp',
                bgColor: '#E0F2FE',
                textColor: '#0C4A6E',
            };
        default:
            return {
                id: 'default',
                label: 'Registrar pago',
                image: '/images/contado.webp',
                bgColor: '#E5E7EB',
                textColor: '#374151',
            };
    }
});

// --- Botones de Método de Pago ---
const allPaymentMethodButtons = [
    {
        id: 'efectivo',
        label: 'Efectivo',
        image: '/images/efectivo.webp',
        bgColor: '#E0FEC5',
        textColor: '#37672B'
    },
    {
        id: 'tarjeta',
        label: 'Tarjeta',
        image: '/images/tarjeta.webp',
        bgColor: '#DAE6FF',
        textColor: '#063B52'
    },
    {
        id: 'transferencia',
        label: 'Transferencia',
        image: '/images/transferencia.webp',
        bgColor: '#FAFFBA',
        textColor: '#A46400'
    }
];

// A sale that only accepts some methods (a gift card is cash only) hides the rest.
const paymentMethodButtons = computed(() => {
    if (!props.allowedMethods?.length) return allPaymentMethodButtons;

    return allPaymentMethodButtons.filter((method) => props.allowedMethods.includes(method.id));
});

// --- Atajos de teclado y foco del monto ---
// Cada método de pago tiene su tecla (1, 2, 3) y el primer monto queda
// enfocado y seleccionado para que el cajero pueda teclear de inmediato.
const rootEl = ref(null);
const paymentCards = ref([]);

const focusAmountInput = async () => {
    await nextTick();
    const cards = Array.isArray(paymentCards.value) ? paymentCards.value : [paymentCards.value];
    const input = cards.filter(Boolean)[0]?.querySelector('input');
    if (!input || input.getClientRects().length === 0) return;
    input.focus();
    input.select();
};

const isTypingTarget = (target) => {
    if (!target || !target.tagName) return false;
    return ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) || target.isContentEditable === true;
};

const isProcessorVisible = () => !!rootEl.value && rootEl.value.getClientRects().length > 0;

// --- Montos rápidos de efectivo ---
// Sugerencias cerradas y siempre mayores al total a pagar, como en caja.
const roundUpAbove = (value, step) => (Math.floor(value / step + 1e-6) + 1) * step;

const quickCashAmounts = computed(() => {
    if (!(props.totalAmount > 0)) return [];
    const steps = props.totalAmount >= 1000 ? [100, 500, 1000]
        : props.totalAmount >= 200 ? [50, 100, 500]
            : [10, 50, 100];
    let cursor = props.totalAmount;
    return steps.map((step) => {
        cursor = roundUpAbove(cursor, step);
        return cursor;
    });
});

const formatQuickAmount = (value) => formatCurrency(value).replace(/\.00$/, '');

// --- Lógica de Pagos Computada ---
const totalAddedPayments = computed(() => payments.value.reduce((sum, p) => sum + (p.amount || 0), 0));
const clientBalanceToUse = computed(() => (props.client && props.client.balance > 0) ? props.client.balance : 0);
const effectiveBalanceUsed = computed(() => useBalance.value ? Math.min(clientBalanceToUse.value, props.totalAmount) : 0);
const totalPaid = computed(() => totalAddedPayments.value + effectiveBalanceUsed.value);
const remainingAmount = computed(() => props.totalAmount - totalPaid.value);

// --- Lógica de unicidad y edición de pagos ---
const usedPaymentMethods = computed(() => new Set(payments.value.map(p => p.method)));

const createPayment = (methodId, amount) => ({
    id: crypto.randomUUID(),
    method: methodId,
    amount,
    bank_account_id: methodNeedsBankAccount(methodId) ? props.defaultBankAccountId : null,
    notes: ''
});

const methodNeedsBankAccount = (methodId) => ['tarjeta', 'transferencia'].includes(methodId);

const methodById = (methodId) => paymentMethodButtons.value.find((method) => method.id === methodId)
    ?? { id: methodId, label: methodId, image: '' };

const addPaymentMethod = (method) => {
    if (usedPaymentMethods.value.has(method.id)) return;

    closeNumpad();

    // Pago combinado apagado: solo puede existir un método. Al pulsar otro se
    // reemplaza el actual conservando el monto ya capturado por el cajero.
    if (!allowMixedPayments.value) {
        const amount = payments.value.length > 0
            ? payments.value[0].amount
            : Math.max(props.totalAmount - effectiveBalanceUsed.value, 0);

        payments.value = [createPayment(method.id, amount)];
        focusAmountInput();
        return;
    }

    // Pago combinado encendido: cada método se suma a la lista y todos quedan
    // visibles al mismo tiempo, con su monto y cuenta destino editables.
    const currentPaid = payments.value.reduce((sum, p) => sum + (p.amount || 0), 0) + effectiveBalanceUsed.value;
    const currentRemaining = props.totalAmount - currentPaid;

    payments.value.push(createPayment(method.id, currentRemaining > 0.01 ? currentRemaining : 0));
    focusAmountInput();
};

const removePayment = (idToRemove) => {
    payments.value = payments.value.filter(p => p.id !== idToRemove);
};

// --- Lógica de Crédito ---
const availableCredit = computed(() => props.client?.available_credit || 0);
const creditDeficit = computed(() => {
    if (props.transactionType !== 'credito') return 0;
    if (availableCredit.value <= 0 && remainingAmount.value > 0.01) {
        return remainingAmount.value;
    }
    const deficit = remainingAmount.value - availableCredit.value;
    return deficit > 0.01 ? deficit : 0;
});

// --- INICIALIZACIÓN DE PAGOS (MEJORA UX) ---
const initializeDefaultPayments = () => {
    payments.value = [];
    // El pago combinado siempre arranca apagado: un solo método por cobro.
    allowMixedPayments.value = false;

    if (props.totalAmount <= 0 && props.client && props.client.balance > 0) {
        useBalance.value = true;
    } else {
        useBalance.value = false;
    }

    // MODIFICACIÓN: Agregar Efectivo por defecto SOLO cuando es pago 'al contado'
    if (props.transactionType === 'contado' && props.totalAmount > 0) {
        payments.value.push({
            id: crypto.randomUUID(),
            method: 'efectivo',
            amount: props.totalAmount,
            bank_account_id: null,
            notes: ''
        });
        focusAmountInput();
    }
};

// --- Watchers para Inicializar en Apertura/Cambio ---
watch([() => props.totalAmount, () => props.transactionType], () => {
    initializeDefaultPayments();
}, { immediate: true });

// Al activar el pago combinado se despliegan los tres métodos en cero para que
// el cajero capture manualmente los montos que necesite.
watch(allowMixedPayments, (enabled) => {
    closeNumpad();

    if (enabled) {
        // Montos vacíos con placeholder $0.00: el cajero captura solo los que usa.
        payments.value = paymentMethodButtons.value.map((method) => createPayment(method.id, null));
        return;
    }

    initializeDefaultPayments();
});


// --- Lógica del Botón Finalizar (Computada) ---
// En pago combinado los métodos que queden en cero se descartan al enviar.
const isFinalizeButtonDisabled = computed(() => {
    // 1. VALIDACIÓN DE CUENTAS BANCARIAS
    const hasMissingBankAccount = payments.value.some(p =>
        ['tarjeta', 'transferencia'].includes(p.method) &&
        p.amount > 0 &&
        !p.bank_account_id
    );
    if (hasMissingBankAccount) return true;

    // 2. VALIDACIÓN DE FECHA DE VENCIMIENTO (APARTADO O CRÉDITO)
    // Se requiere fecha obligatoria para ambos tipos
    if ((props.transactionType === 'apartado' || props.transactionType === 'credito') && !expirationDate.value) {
        return true;
    }

    // 3. Validaciones de montos según el tipo
    if (props.transactionType === 'balance' || props.transactionType === 'apartado') {
        return totalPaid.value <= 0.01;
    }
    if (props.transactionType === 'flexible') {
        return totalPaid.value <= 0.01;
    }
    if (props.transactionType === 'contado') {
        return remainingAmount.value > 0.01;
    }
    if (props.transactionType === 'credito') {
        // En crédito, no puedes pasarte del límite de crédito disponible
        return creditDeficit.value > 0;
    }
    return false;
});

const finalizeButtonLabel = computed(() => {
    if (props.transactionType === 'balance') return 'Registrar abono';
    if (props.transactionType === 'apartado') return 'Crear apartado';
    if (props.transactionType === 'credito') {
        return remainingAmount.value > 0.01 ? `Guardar a crédito (${formatCurrency(remainingAmount.value)})` : 'Finalizar venta';
    }
    if (props.transactionType === 'flexible') return 'Registrar abono';

    return 'Finalizar venta';
});

const handleSubmit = () => {
    if (isFinalizeButtonDisabled.value) return;

    emit('submit', {
        payments: payments.value.filter(p => p.amount > 0),
        use_balance: useBalance.value,
        layaway_expiration_date: expirationDate.value,
    });
};

// --- Atajos globales del procesador (1, 2, 3, C, X y Enter) ---
const handleShortcutKeydown = (event) => {
    if (event.defaultPrevented || event.ctrlKey || event.altKey || event.metaKey) return;
    if (!isProcessorVisible() || props.loading) return;

    const target = event.target;

    // Los atajos no aplican mientras se escribe texto (fecha, cuenta destino):
    // en los montos sí, porque son numéricos y no aceptan letras.
    const isAmountField = !!(target?.closest && target.closest('.payment-amount-field'));
    const isLockedField = target?.tagName === 'INPUT' && (target.readOnly === true || target.disabled === true);
    const isTextEntry = isTypingTarget(target) && !isLockedField && !isAmountField;

    if (event.key === 'Enter') {
        // Enter dentro de un monto confirma el cobro; en otros campos (fecha,
        // cuenta destino) se respeta el comportamiento nativo del control.
        if (target?.tagName === 'BUTTON' || (isTypingTarget(target) && !isAmountField)) return;
        event.preventDefault();
        handleSubmit();
        return;
    }

    const shortcutKey = event.key.toLowerCase();

    // "C": activa o desactiva el pago combinado.
    if (shortcutKey === 'c') {
        if (isTextEntry) return;

        event.preventDefault();
        allowMixedPayments.value = !allowMixedPayments.value;
        return;
    }

    // "X": quita el método capturado (solo con el pago combinado apagado).
    if (shortcutKey === 'x') {
        if (isTextEntry || allowMixedPayments.value || payments.value.length === 0) return;

        event.preventDefault();
        removePayment(payments.value[0].id);
        return;
    }

    const index = ['1', '2', '3'].indexOf(event.key);
    if (index === -1) return;

    // Los dígitos se escriben en el monto cuando el campo está editable; con el
    // teclado virtual activo (input de solo lectura) actúan como atajo.
    if (isTypingTarget(target) && !isLockedField) return;

    const method = paymentMethodButtons.value[index];
    if (!method || usedPaymentMethods.value.has(method.id)) return;

    event.preventDefault();
    addPaymentMethod(method);
};

onMounted(() => window.addEventListener('keydown', handleShortcutKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleShortcutKeydown));

// --- Estilos dinámicos para la sección de fecha ---
const dateSectionStyle = computed(() => {
    if (props.transactionType === 'apartado') {
        return {
            containerClass: 'bg-purple-50 dark:bg-purple-900/20 border-purple-200 dark:border-purple-800',
            titleClass: 'text-purple-800 dark:text-purple-300',
            titleText: 'Configuración del Apartado'
        };
    } else if (props.transactionType === 'credito') {
        return {
            containerClass: 'bg-orange-50 dark:bg-orange-900/20 border-orange-200 dark:border-orange-800',
            titleClass: 'text-orange-800 dark:text-orange-300',
            titleText: 'Vencimiento del Crédito'
        };
    }
    return {};
});
</script>

<template>
    <div ref="rootEl" class="flex flex-col min-h-[400px] max-lg:min-h-0">
        <!-- Título dinámico -->
        <div class="flex items-center gap-3 mb-4 p-3 rounded-lg max-lg:mb-2 max-lg:gap-2 max-lg:p-0"
            :style="{ color: currentTransactionInfo.textColor }">
            <img :src="currentTransactionInfo.image" :alt="currentTransactionInfo.label"
                class="h-8 w-8 object-contain max-lg:h-5 max-lg:w-5">
            <h3 class="text-lg font-semibold m-0 max-lg:text-sm">{{ currentTransactionInfo.label }}</h3>
        </div>

        <!-- Resumen de Montos -->
        <div v-if="props.transactionType !== 'balance'" class="space-y-2 mb-4 max-lg:mb-2 max-lg:space-y-0.5">
            <div class="flex justify-between text-2xl font-bold max-lg:text-base">
                <span class="text-gray-800 dark:text-gray-200">Total de venta:</span>
                <span class="font-mono">{{ formatCurrency(totalAmount) }}</span>
            </div>

            <div class="flex justify-between text-lg max-lg:text-xs">
                <span class="font-semibold" :class="{
                    'text-gray-600 dark:text-gray-300': remainingAmount > 0.01,
                    'text-green-600 dark:text-green-400': remainingAmount < 0.0
                }">
                    {{ remainingAmount < 0.0 ? 'Su cambio:' : 'Restante:' }} </span>
                        <span class="font-bold font-mono" :class="{
                            'text-red-500': remainingAmount > 0.01,
                            'text-green-600 dark:text-green-400': remainingAmount < 0.0
                        }">
                            {{ formatCurrency(remainingAmount < 0.0 ? -remainingAmount : remainingAmount) }} </span>
            </div>
        </div>

        <!-- Toggle de Saldo -->
        <div v-if="clientBalanceToUse > 0 && props.transactionType == 'contado'"
            class="mb-4 bg-yellow-100 dark:bg-yellow-900/50 border border-yellow-300 dark:border-yellow-700 p-3 rounded-lg flex items-center justify-between max-lg:mb-2 max-lg:p-2">
            <span class="text-sm font-medium text-yellow-800 dark:text-yellow-200 max-lg:text-2xs">
                Usar saldo a favor ({{ formatCurrency(clientBalanceToUse) }})
            </span>
            <ToggleSwitch v-model="useBalance" inputId="use-customer-balance" :pt="togglePt" />
        </div>
        <div v-if="effectiveBalanceUsed > 0" class="mb-4 max-lg:mb-2">
            <div
                class="flex justify-between items-center bg-green-100 dark:bg-green-700 p-3 rounded-lg text-sm max-lg:p-2 max-lg:text-2xs">
                <div class="flex items-center gap-2">
                    <i class="pi pi-wallet text-green-600"></i>
                    <span class="font-medium text-gray-800 dark:text-gray-200">Pago con saldo</span>
                </div>
                <span class="font-semibold font-mono text-gray-800 dark:text-gray-200">
                    {{ formatCurrency(effectiveBalanceUsed) }}
                </span>
            </div>
        </div>

        <!-- Combinar distintos métodos de pago -->
        <div
            class="flex items-start justify-between gap-4 mb-4 p-3 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] max-lg:mb-2 max-lg:gap-2 max-lg:p-2">
            <div class="flex flex-col gap-0.5">
                <div class="flex items-center gap-2">
                    <label for="mixed-payment-toggle"
                        class="text-sm font-medium text-gray-800 dark:text-gray-200 cursor-pointer select-none m-0 max-lg:text-2xs">
                        Combinar distintos métodos de pago
                    </label>
                    <kbd
                        class="rounded-md border border-gray-300 bg-white px-1.5 text-3xs font-bold uppercase tracking-wider text-gray-500 dark:border-[#3a3a3a] dark:bg-[#232323] dark:text-gray-400 max-lg:hidden">
                        C
                    </kbd>
                </div>
                <span class="text-xs text-gray-500 dark:text-gray-400 max-lg:hidden">
                    Se muestran los tres métodos en blanco; captura el monto de los que uses.
                </span>
            </div>
            <ToggleSwitch v-model="allowMixedPayments" inputId="mixed-payment-toggle" :pt="togglePt"
                :disabled="props.loading" />
        </div>

        <!-- Botones de Método de Pago (se ocultan en pago combinado para ahorrar espacio) -->
        <template v-if="!allowMixedPayments">
            <label class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2 max-lg:mb-1 max-lg:text-2xs max-lg:uppercase max-lg:tracking-widest max-lg:text-gray-500">Agregar método de pago:</label>
            <div class="grid grid-cols-3 gap-3 mb-4 max-lg:mb-2 max-lg:gap-2" data-tour="payment-methods">
                <button v-for="(method, index) in paymentMethodButtons" :key="method.id" @click="addPaymentMethod(method)"
                    :disabled="usedPaymentMethods.has(method.id)"
                    class="relative flex flex-col items-center justify-center p-4 border rounded-lg transition-all duration-200 disabled:opacity-30 disabled:cursor-not-allowed hover:brightness-90 max-lg:p-2 max-lg:gap-1"
                    :style="{ backgroundColor: method.bgColor, color: method.textColor }">
                    <kbd
                        class="absolute top-2 right-2 rounded-md border border-black/10 bg-white/60 px-1.5 text-3xs font-bold uppercase tracking-wider max-lg:hidden">
                        {{ index + 1 }}
                    </kbd>
                    <img :src="method.image" :alt="method.label" class="h-10 w-10 object-contain mb-2 max-lg:mb-0 max-lg:h-6 max-lg:w-6">
                    <span class="font-semibold text-sm text-center max-lg:text-2xs">{{ method.label }}</span>
                </button>
            </div>
        </template>

        <!-- Lista de Pagos Editable -->
        <div v-if="payments.length > 0" class="mb-4 flex-grow" data-tour="payment-added">
            <label class="text-sm font-medium text-gray-700 dark:text-gray-300 col-span-full mb-2 max-lg:hidden">Pagos registrados:</label>

            <!-- Modo combinado: los tres métodos con monto manual en una sola tarjeta -->
            <div v-if="allowMixedPayments"
                class="mt-2 divide-y divide-gray-200 overflow-hidden rounded-2xl border border-gray-200 bg-white dark:divide-[#3a3a3a] dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <div v-for="payment in payments" :key="payment.id"
                    class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 flex-1 flex-col gap-2">
                        <div class="flex items-center gap-3">
                            <img :src="methodById(payment.method).image" :alt="methodById(payment.method).label"
                                class="size-7 shrink-0 object-contain">
                            <span class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                {{ methodById(payment.method).label }}
                            </span>
                        </div>

                        <div v-if="methodNeedsBankAccount(payment.method)" class="flex items-center gap-2">
                            <Select v-model="payment.bank_account_id" :options="bankAccountOptions" optionLabel="label"
                                optionValue="value" placeholder="Cuenta destino" class="w-full sm:max-w-72"
                                :class="{ 'p-invalid': !payment.bank_account_id && payment.amount > 0 }" />
                            <Button icon="pi pi-plus" rounded severity="secondary" outlined
                                class="!size-8 flex-shrink-0" @click="emit('add-account')"
                                v-tooltip.bottom="'Agregar cuenta'" />
                        </div>
                        <small v-if="methodNeedsBankAccount(payment.method) && !payment.bank_account_id && payment.amount > 0"
                            class="p-error text-xs text-red-500">
                            Se requiere una cuenta para este tipo de pago.
                        </small>
                    </div>

                    <div ref="paymentCards" class="payment-amount-field w-full sm:w-28 sm:shrink-0">
                        <InputNumber fluid v-model="payment.amount" mode="currency" currency="MXN" locale="es-MX"
                            placeholder="$0.00" class="w-full" :min="0"
                            :pt="{ input: { root: mixedAmountInputProps } }"
                            @focus="openNumpad({ get: () => payment.amount, set: (v) => payment.amount = v, mode: 'currency', label: 'Monto del pago', element: $event.target })"
                            @blur="closeNumpad()" />
                    </div>
                </div>
            </div>

            <!-- Modo único: un método por cobro -->
            <div v-else class="mt-2 grid grid-cols-1 gap-3">
                <div v-for="payment in payments" :key="payment.id" ref="paymentCards"
                    class="bg-white dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] max-lg:p-2">
                    <div class="flex justify-between items-center mb-2 max-lg:mb-1">
                        <span class="font-semibold capitalize text-gray-800 dark:text-gray-200">{{ payment.method }}</span>
                        <div class="relative">
                            <Button icon="pi pi-trash" text rounded severity="danger" @click="removePayment(payment.id)"
                                class="!size-5" size="small" v-tooltip.bottom="'Eliminar pago (X)'" />
                            <kbd
                                class="pointer-events-none absolute -right-2 -top-2 rounded-md border border-gray-200 bg-white px-1 text-3xs font-bold uppercase tracking-wider text-gray-500 dark:border-[#3a3a3a] dark:bg-[#232323] dark:text-gray-400">
                                X
                            </kbd>
                        </div>
                    </div>

                    <div class="space-y-3 max-lg:space-y-2">
                        <div class="payment-amount-field">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400 m-0">
                                {{ payment.method === 'efectivo' ? 'Monto recibido' : 'Monto' }}
                            </label>
                            <InputNumber placeholder="$0.00" fluid v-model="payment.amount" mode="currency" currency="MXN" locale="es-MX"
                                class="w-full mt-1.5" :min="0"
                                :pt="{ input: { root: numpadInputProps } }"
                                @focus="openNumpad({ get: () => payment.amount, set: (v) => payment.amount = v, mode: 'currency', label: 'Monto del pago', element: $event.target })"
                                @blur="closeNumpad()" />

                            <!-- Montos rápidos (solo efectivo): cerrados y mayores al total -->
                            <div v-if="payment.method === 'efectivo' && quickCashAmounts.length"
                                class="grid grid-cols-3 gap-2 mt-2 max-lg:mt-1">
                                <button v-for="amount in quickCashAmounts" :key="amount" type="button"
                                    @click="payment.amount = amount"
                                    class="rounded-xl border bg-white dark:bg-[#1a1a1a] py-2 text-sm font-bold text-accent-orange-strong transition-colors hover:border-accent-orange max-lg:py-1.5 max-lg:text-xs"
                                    :class="payment.amount === amount
                                        ? 'border-accent-orange'
                                        : 'border-gray-200 dark:border-[#3a3a3a]'">
                                    {{ formatQuickAmount(amount) }}
                                </button>
                            </div>
                        </div>
                        <div v-if="['tarjeta', 'transferencia'].includes(payment.method)">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400 m-0">
                                Cuenta destino
                            </label>
                            <div class="flex items-center gap-2 mt-1.5">
                                <Select v-model="payment.bank_account_id" :options="bankAccountOptions" optionLabel="label"
                                    optionValue="value" placeholder="Selecciona una cuenta" class="w-full"
                                    :class="{ 'p-invalid': !payment.bank_account_id && payment.amount > 0 }" />
                                <Button icon="pi pi-plus" rounded severity="secondary" outlined
                                    class="!size-8 flex-shrink-0" @click="emit('add-account')"
                                    v-tooltip.bottom="'Agregar cuenta'" />
                            </div>
                            <small v-if="!payment.bank_account_id && payment.amount > 0" class="p-error text-xs text-red-500">
                                Se requiere una cuenta para este tipo de pago.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SECCIÓN: CONFIGURACIÓN DE FECHA (APARTADO O CRÉDITO) -->
        <div v-if="transactionType === 'apartado' || transactionType === 'credito'"
             class="mb-6 p-4 border rounded-lg transition-colors duration-300 max-lg:mb-2 max-lg:p-2"
             :class="dateSectionStyle.containerClass">

            <h4 class="text-sm font-semibold mb-3 flex items-center gap-2 max-lg:mb-1 max-lg:text-2xs" :class="dateSectionStyle.titleClass">
                <i class="pi pi-calendar-clock"></i> {{ dateSectionStyle.titleText }}
            </h4>

            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-gray-600 dark:text-gray-400 max-lg:hidden">Fecha límite para liquidar:</label>
                <DatePicker v-model="expirationDate" showIcon :minDate="new Date()" dateFormat="dd/mm/yy" class="w-full"
                    :pt="{ root: { class: 'max-lg:!h-9' } }" />
                <small class="text-xs text-gray-500 max-lg:hidden">El cliente debe pagar el total antes de esta fecha.</small>
            </div>
        </div>

        <!-- Espaciador -->
        <div v-if="payments.length === 0 && transactionType !== 'apartado' && transactionType !== 'credito'" class="flex-grow"></div>

        <!-- Botón de Finalización -->
        <div class="mt-4" data-tour="payment-confirm">
            <Message v-if="creditDeficit > 0" severity="warn" :closable="false" class="mb-3">
                El cliente no tiene suficiente crédito.
                Se excede por {{ formatCurrency(creditDeficit) }}.
                <br>
                <small>Crédito disponible: {{ formatCurrency(availableCredit) }}</small>
            </Message>

            <Message v-if="transactionType === 'flexible' && totalPaid <= 0.01" severity="info" icon="pi pi-info-circle" :closable="false" class="mb-4">
                <span class="text-sm">Si el cliente no dejará un anticipo o abono en este momento, puedes omitir este paso. El total quedará registrado como saldo pendiente (a crédito).</span>
            </Message>

            <Button :disabled="isFinalizeButtonDisabled || props.loading" :loading="props.loading"
                @click="handleSubmit" class="w-full !py-3 max-lg:!py-2.5">
                <span class="inline-flex items-center justify-center gap-2">
                    <i class="pi pi-check !text-sm"></i>
                    <span class="text-sm font-semibold">{{ finalizeButtonLabel }}</span>
                    <kbd class="rounded-md border border-white/30 bg-white/15 px-1.5 text-3xs font-bold uppercase tracking-wider max-lg:hidden">
                        Enter
                    </kbd>
                </span>
            </Button>

            <Button v-if="transactionType === 'flexible' && totalPaid <= 0.01"
                label="Omitir por ahora (dejar a crédito)"
                severity="secondary"
                @click="emit('cancel')"
                class="w-full mt-2" />
        </div>

        <VirtualNumpad />
    </div>
</template>