<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import BankAccountModal from '@/Components/BankAccountModal.vue';
import CreateCustomerModal from '@/Components/CreateCustomerModal.vue';
import PaymentSummaryColumn from './PaymentModalPartials/PaymentSummaryColumn.vue';
import CustomerSearchSelect from './PaymentModalPartials/CustomerSearchSelect.vue';
import MultiPaymentProcessor from './PaymentModalPartials/MultiPaymentProcessor.vue';

const props = defineProps({
    visible: Boolean,
    totalAmount: { type: Number, required: true },
    client: { type: Object, default: null },
    customers: { type: Array, default: () => [] },
    paymentMode: { type: String, default: 'strict' },
    allowCredit: { type: Boolean, default: true },
    allowLayaway: { type: Boolean, default: true },
    loading: { type: Boolean, default: false },
    // Methods the sale accepts (null = every method). A cash-only sale passes
    // `['efectivo']`.
    allowedMethods: { type: Array, default: null },
});

const emit = defineEmits(['update:visible', 'submit', 'update:client', 'customerCreated']);
const toast = useToast();

const currentStep = ref('selecType');
const transactionType = ref('contado');

// --- Cliente de la venta (AutoComplete) ---
const selectedCustomerModel = ref(props.client);
// La columna izquierda muestra un buscador en línea para cambiar de cliente.
const isSwappingClient = ref(false);

// Una venta a crédito o apartado queda amarrada a su cliente: ahí solo se puede
// cambiar, no quitar.
const canRemoveClient = computed(() => !['credito', 'apartado'].includes(transactionType.value));

// Sincronizar localmente, pero validar tipo para no romper lógica
watch(() => props.client, (newVal) => {
    if (!newVal || typeof newVal === 'object') {
        selectedCustomerModel.value = newVal;
    }

    // Un cliente nuevo (elegido o recién creado) cierra el buscador lateral.
    if (newVal) isSwappingClient.value = false;
}, { immediate: true });

const handleClientCleared = () => {
    selectedCustomerModel.value = null;
    // En el primer paso el buscador central ya está visible; durante el cobro se
    // mantiene abierto el de la columna izquierda para elegir a otro cliente.
    isSwappingClient.value = currentStep.value !== 'selecType';
    emit('update:client', null);
};

const onCustomerModelUpdate = (customer) => {
    if (!customer) {
        handleClientCleared();

        return;
    }

    selectedCustomerModel.value = customer;
    isSwappingClient.value = false;
    emit('update:client', customer);
};

const openClientPicker = () => {
    isSwappingClient.value = true;
};

const cancelClientChange = () => {
    isSwappingClient.value = false;
};

// --- Tipos de Transacción ---
const transactionTypes = computed(() => {
    let types = [
        { id: 'contado', label: 'Pago al contado', image: '/images/contado.webp', bgColor: '#C5E0F7', textColor: '#3D5F9B', disabled: false },
        { id: 'credito', label: 'A crédito / pagos', image: '/images/credito.webp', bgColor: '#FFCD87', textColor: '#603814', disabled: !props.allowCredit || !props.client },
        { id: 'apartado', label: 'Sistema de apartado', image: '/images/apartado.webp', bgColor: '#FFC9E9', textColor: '#862384', disabled: !props.allowLayaway || !props.client },
    ];
    if (!props.allowCredit) types = types.filter(t => t.id !== 'credito');
    if (!props.allowLayaway) types = types.filter(t => t.id !== 'apartado');
    return types;
});

const selectTransactionType = (type) => {
    transactionType.value = type;
    currentStep.value = 'processPayment';
};

// --- Atajos de teclado para el tipo de venta (1, 2, 3) ---
const isTypingTarget = (target) => {
    if (!target || !target.tagName) return false;
    return ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) || target.isContentEditable === true;
};

const handleTypeShortcutKeydown = (event) => {
    if (!props.visible || props.paymentMode !== 'strict' || currentStep.value !== 'selecType') return;
    if (event.defaultPrevented || event.ctrlKey || event.altKey || event.metaKey) return;
    if (isTypingTarget(event.target)) return;

    const index = ['1', '2', '3'].indexOf(event.key);
    if (index === -1) return;

    const type = transactionTypes.value[index];
    if (!type || type.disabled) return;

    event.preventDefault();
    selectTransactionType(type.id);
};

onMounted(() => window.addEventListener('keydown', handleTypeShortcutKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleTypeShortcutKeydown));

// --- Cuentas Bancarias ---
const bankAccounts = ref([]);
const bankAccountOptions = ref([]);
const defaultBankAccountId = ref(null);
const showAddBankAccountModal = ref(false);
const showCreateCustomerModal = ref(false);
const isLoadingAccounts = ref(false);

const fetchBankAccounts = async () => {
    try {
        const response = await axios.get(route('branch-bank-accounts'));
        bankAccounts.value = response.data;
        bankAccountOptions.value = response.data.map(acc => ({
            label: `${acc.bank_name} - ${acc.account_name}`,
            value: acc.id
        }));

        // Cuenta predeterminada: la única visible o, si hay varias, la favorita.
        defaultBankAccountId.value = response.data.length === 1
            ? response.data[0].id
            : (response.data.find(acc => acc.is_favorite)?.id ?? null);
    } catch (error) {
        toast.add({ severity: 'error', summary: 'Error', detail: 'Error al cargar cuentas bancarias.' });
    }
};

// --- CORRECCIÓN: Función restaurada ---
const onBankAccountAdded = () => {
    fetchBankAccounts();
};
// --------------------------------------

const closeModal = () => emit('update:visible', false);
const handleSubmitFromProcessor = (paymentData) => emit('submit', { ...paymentData, transactionType: transactionType.value });

const resetModalState = () => {
    isSwappingClient.value = false;
    if (props.paymentMode === 'balance') { currentStep.value = 'processPayment'; transactionType.value = 'balance'; }
    else if (props.paymentMode === 'flexible') { currentStep.value = 'processPayment'; transactionType.value = 'flexible'; }
    else { currentStep.value = 'selecType'; transactionType.value = 'contado'; }
};

watch(() => props.visible, async (isVisible) => {
    if (isVisible) {
        isLoadingAccounts.value = true;
        resetModalState();
        await fetchBankAccounts();
        isLoadingAccounts.value = false;
    }
}, { immediate: true });
</script>

<template>
    <!-- En tablet y móvil el diálogo ocupa el ancho útil y se compacta para caber sin scroll -->
    <Dialog :visible="visible" @update:visible="closeModal" modal header="Procesar pago"
        class="w-full max-w-4xl mx-4 max-lg:!mx-2"
        :pt="{ content: { class: 'max-lg:!p-2' }, header: { class: 'max-lg:!px-3 max-lg:!py-2' }, title: { class: 'max-lg:!text-base' } }">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-0">
            <PaymentSummaryColumn :payment-mode="paymentMode" :total-amount="totalAmount" :client="client"
                :transaction-type="transactionType" :can-change-client="paymentMode === 'strict'"
                :can-remove-client="canRemoveClient" :swapping-client="isSwappingClient"
                @change-client="openClientPicker" @cancel-client-change="cancelClientChange"
                @remove-client="handleClientCleared">
                <template #client-picker>
                    <CustomerSearchSelect :model-value="selectedCustomerModel" show-create
                        placeholder="Buscar cliente..." @update:model-value="onCustomerModelUpdate"
                        @create="showCreateCustomerModal = true" />
                </template>
            </PaymentSummaryColumn>

            <div class="lg:col-span-2 p-4 lg:p-8 max-lg:p-2 max-lg:pt-3">
                <!-- Selector de Tipo -->
                <div v-if="paymentMode === 'strict' && currentStep === 'selecType'">
                    <h3 class="text-xl font-semibold text-center mb-6 text-gray-800 dark:text-gray-200 max-lg:mb-2 max-lg:text-xs max-lg:uppercase max-lg:tracking-widest max-lg:font-bold max-lg:text-gray-500">
                        ¿Cómo deseas registrar esta venta?</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 max-lg:gap-2" data-tour="payment-types">
                        <button v-for="(type, index) in transactionTypes" :key="type.id" @click="selectTransactionType(type.id)"
                            :disabled="type.disabled"
                            class="relative flex flex-col items-center justify-center p-4 border rounded-xl transition-all duration-200 disabled:opacity-50 disabled:cursor-not-allowed hover:brightness-90 max-lg:flex-row max-lg:gap-2 max-lg:p-2"
                            :style="{ backgroundColor: type.bgColor, color: type.textColor }"
                            v-tooltip.bottom="type.disabled ? 'Selecciona un cliente primero' : ''">
                            <kbd
                                class="absolute top-2 right-2 rounded-md border border-black/10 bg-white/60 px-1.5 text-3xs font-bold uppercase tracking-wider max-lg:hidden">
                                {{ index + 1 }}
                            </kbd>
                            <p class="font-bold text-center mb-2 text-sm max-lg:m-0 max-lg:text-2xs max-lg:text-left">{{ type.label }}</p>
                            <img :src="type.image" :alt="type.label" class="size-24 object-contain max-lg:size-8 max-lg:order-first">
                        </button>
                    </div>

                    <!-- AutoComplete para Cliente en Modal -->
                    <div v-if="!client && (allowCredit || allowLayaway)" class="mt-8 max-lg:mt-2">
                        <Message severity="info" :closable="false">
                            <span class="font-semibold">Se requiere un cliente</span> para ventas a crédito o apartado.
                        </Message>
                        <div class="mt-4 max-lg:mt-2">
                            <CustomerSearchSelect :model-value="selectedCustomerModel" show-create
                                @update:model-value="onCustomerModelUpdate" @create="showCreateCustomerModal = true" />
                        </div>
                    </div>
                </div>

                <!-- Procesador de Pagos -->
                <div v-else-if="currentStep === 'processPayment'">
                    <a v-if="paymentMode === 'strict'" @click="currentStep = 'selecType'"
                        class="text-sm text-primary cursor-pointer mb-5 block hover:underline max-lg:mb-2 max-lg:text-xs">&larr; Volver</a>
                    <div v-if="isLoadingAccounts" class="flex items-center justify-center min-h-[400px] max-lg:min-h-[160px]"><i
                            class="pi pi-spin pi-spinner !text-4xl text-gray-500"></i></div>
                    <MultiPaymentProcessor v-else :total-amount="totalAmount" :client="client"
                        :transaction-type="transactionType" :bank-accounts="bankAccounts"
                        :bank-account-options="bankAccountOptions" :default-bank-account-id="defaultBankAccountId"
                        :allowed-methods="allowedMethods"
                        :loading="props.loading"
                        @submit="handleSubmitFromProcessor" @add-account="showAddBankAccountModal = true"
                        @cancel="closeModal" />
                </div>
            </div>
        </div>
    </Dialog>
    <BankAccountModal :visible="showAddBankAccountModal" @update:visible="showAddBankAccountModal = $event"
        @success="onBankAccountAdded" />
    <CreateCustomerModal :visible="showCreateCustomerModal" @update:visible="showCreateCustomerModal = $event"
        @created="emit('customerCreated', $event)" />
</template>