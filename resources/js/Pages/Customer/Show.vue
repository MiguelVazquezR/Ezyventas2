<script setup>
import { ref, computed, watch } from 'vue';
import { Head, router, Link, usePage, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import { usePermissions } from '@/Composables';
import Button from 'primevue/button';
import Menu from 'primevue/menu';
import Tag from 'primevue/tag';
import Dialog from 'primevue/dialog';
import SelectButton from 'primevue/selectbutton';
import InputNumber from '@/Components/Inputs/LiveInputNumber.vue';
import Textarea from 'primevue/textarea';

import StartSessionModal from '@/Components/StartSessionModal.vue';
import JoinSessionModal from '@/Components/JoinSessionModal.vue';
import PaymentModal from '@/Components/PaymentModal.vue';
import PrintModal from '@/Components/PrintModal.vue';

import CustomerInfoCard from './Partials/CustomerInfoCard.vue';
import CustomerFinancialCard from './Partials/CustomerFinancialCard.vue';
import CustomerSummaryCards from './Partials/Show/CustomerSummaryCards.vue';
import CustomerPurchasesCard from './Partials/Show/CustomerPurchasesCard.vue';
import CustomerBalanceHistoryCard from './Partials/Show/CustomerBalanceHistoryCard.vue';
import CustomerInvoicesCard from './Partials/Show/CustomerInvoicesCard.vue';
import CustomerLayawaysCard from './Partials/Show/CustomerLayawaysCard.vue';
import { getInitials } from '@/Support/initials';

const props = defineProps({
    customer: Object,
    purchaseSummary: {
        type: Object,
        default: () => ({ count: 0, total: 0, items: 0, last_purchase_at: null, last_purchase_total: 0 }),
    },
    historicalMovements: Array,
    userBankAccounts: Array,
    activeLayaways: Array,
    availableTemplates: Array,
    customerInvoices: Array,
});

const confirm = useConfirm();
const { hasPermission } = usePermissions();
const page = usePage();

const hasBilling = computed(() => page.props.auth?.active_modules?.includes('module_billing'));

const contactLine = computed(() => {
    const parts = [];

    if (props.customer.company_name) {
        parts.push(props.customer.company_name);
    }

    if (props.customer.phone) {
        parts.push(props.customer.phone);
    } else if (props.customer.email) {
        parts.push(props.customer.email);
    }

    return parts.length ? parts.join(' · ') : 'Sin datos de contacto';
});

const customerSince = computed(() => {
    if (!props.customer.created_at) {
        return '';
    }

    return new Date(props.customer.created_at).toLocaleDateString('es-MX', {
        month: 'long',
        year: 'numeric',
    });
});

// --- Sesión de caja necesaria para registrar abonos ---
const activeSession = computed(() => page.props.activeSession);
const joinableSessions = computed(() => page.props.joinableSessions);
const availableCashRegisters = computed(() => page.props.availableCashRegisters);

const isPaymentModalVisible = ref(false);
const isStartSessionModalVisible = ref(false);
const isJoinSessionModalVisible = ref(false);
const sessionModalAwaitingPaymentModal = ref(false);
const isPaymentProcessing = ref(false);

const handleOpenAddBalanceFlow = () => {
    if (activeSession.value) {
        isPaymentModalVisible.value = true;
    } else if (joinableSessions.value && joinableSessions.value.length > 0) {
        sessionModalAwaitingPaymentModal.value = true;
        isJoinSessionModalVisible.value = true;
    } else {
        sessionModalAwaitingPaymentModal.value = true;
        isStartSessionModalVisible.value = true;
    }
};

watch(activeSession, (newSession) => {
    if (newSession && sessionModalAwaitingPaymentModal.value) {
        sessionModalAwaitingPaymentModal.value = false;
        isPaymentModalVisible.value = true;
    }
});

const handleBalancePaymentSubmit = (paymentData) => {
    if (!activeSession.value) {
        usePage().props.flash.error = 'No hay una sesión de caja activa para registrar el pago.';
        return;
    }

    const payload = {
        ...paymentData,
        cash_register_session_id: activeSession.value.id,
    };

    isPaymentProcessing.value = true;

    router.post(route('customers.payments.store', props.customer.id), payload, {
        onSuccess: () => {
            isPaymentModalVisible.value = false;
        },
        onFinish: () => {
            isPaymentProcessing.value = false;
        },
        preserveScroll: true,
    });
};

// --- Impresión ---
const isPrintModalVisible = ref(false);
const printDataSource = ref(null);

const openPrintModal = () => {
    printDataSource.value = { type: 'customer', id: props.customer.id };
    isPrintModalVisible.value = true;
};

watch(() => page.props.flash.print_data, (newPrintData) => {
    if (newPrintData) {
        printDataSource.value = newPrintData;
        isPrintModalVisible.value = true;
        page.props.flash.print_data = null;
    }
}, { immediate: true });

// --- Ajuste manual de saldo ---
const isAdjustModalVisible = ref(false);

const adjustForm = useForm({
    adjustment_type: 'add',
    amount: null,
    notes: '',
    direction: 'credit',
});

const adjustmentTypeOptions = ref([
    { label: 'Aplicar movimiento', value: 'add' },
    { label: 'Definir saldo final', value: 'set_total' },
]);

const adjustmentDirectionOptions = computed(() => {
    if (adjustForm.adjustment_type === 'add') {
        return [
            { label: 'Sumar (+)', value: 'credit', icon: 'pi pi-plus' },
            { label: 'Restar (-)', value: 'debit', icon: 'pi pi-minus' },
        ];
    }

    return [
        { label: 'A favor (positivo)', value: 'credit', icon: 'pi pi-arrow-up' },
        { label: 'Deudor (negativo)', value: 'debit', icon: 'pi pi-arrow-down' },
    ];
});

const openAdjustModal = () => {
    adjustForm.reset();
    adjustForm.direction = 'credit';
    isAdjustModalVisible.value = true;
};

const submitAdjustment = () => {
    adjustForm.transform((data) => {
        let finalAmount = Math.abs(Number(data.amount));

        if (data.direction === 'debit') {
            finalAmount = -finalAmount;
        }

        return {
            ...data,
            amount: finalAmount,
        };
    }).post(route('customers.adjustBalance', props.customer.id), {
        onSuccess: () => {
            isAdjustModalVisible.value = false;
            adjustForm.reset();
        },
        preserveScroll: true,
    });
};

// --- Acciones del cliente ---
const deleteCustomer = () => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar a ${props.customer.name}? Esta acción no se puede deshacer.`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-info-circle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('customers.destroy', props.customer.id));
        },
    });
};

const menu = ref();
const toggleMenu = (event) => {
    menu.value.toggle(event);
};

const actionItems = computed(() => [
    { label: 'Abonar / agregar saldo', icon: 'pi pi-dollar', command: handleOpenAddBalanceFlow, visible: hasPermission('customers.edit') },
    { label: 'Ajuste de saldo manual', icon: 'pi pi-sliders-h', command: openAdjustModal, visible: hasPermission('customers.edit') },
    { separator: true },
    { label: 'Imprimir ficha / ticket', icon: 'pi pi-print', command: openPrintModal, visible: hasPermission('customers.see_details') },
    { label: 'Editar cliente', icon: 'pi pi-pencil', command: () => router.get(route('customers.edit', props.customer.id)), visible: hasPermission('customers.edit') },
    {
        label: 'Estado de cuenta (PDF)',
        icon: 'pi pi-file-pdf',
        command: () => window.open(route('customers.printStatement', props.customer.id), '_blank'),
        visible: hasPermission('customers.see_details'),
    },
    { separator: true },
    { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: deleteCustomer, visible: hasPermission('customers.delete') },
]);

const dialogPt = {
    root: { class: 'overflow-hidden' },
    header: { class: 'px-6 py-5' },
    title: { class: 'text-lg font-medium tracking-tight m-0' },
    content: { class: 'p-6 lg:p-8' },
    closeButton: { class: 'transition-colors w-8 h-8 flex items-center justify-center' },
    closeButtonIcon: { class: '!text-sm' },
};

const inputPt = {
    root: { class: 'transition-colors !py-2.5 !text-sm w-full font-mono' },
};

const textareaPt = {
    root: { class: 'transition-colors !py-3 !text-sm w-full' },
};
</script>

<template>
    <Head :title="`Cliente: ${customer.name}`" />

    <AppLayout>
        <div class="p-4 md:p-6 lg:p-8 max-w-6xl mx-auto space-y-5">
            <Link
                :href="route('customers.index')"
                class="inline-flex items-center gap-2 text-2xs uppercase tracking-widest font-bold text-gray-500 hover:text-gray-900 dark:hover:text-white transition-colors"
            >
                <i class="pi pi-arrow-left !text-2xs"></i>
                Clientes
            </Link>

            <header class="bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-3xl p-5 md:p-6 flex flex-col md:flex-row md:items-center md:justify-between gap-5">
                <div class="flex items-center gap-4 min-w-0">
                    <div class="w-14 h-14 rounded-full bg-accent-orange-soft text-accent-orange-strong flex items-center justify-center text-xl font-bold shrink-0">
                        {{ getInitials(customer.name) }}
                    </div>

                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-3xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0 truncate">
                                {{ customer.name }}
                            </h1>
                            <Tag
                                v-if="Number(customer.balance) < 0"
                                value="Con adeudo"
                                severity="danger"
                                class="!text-3xs !uppercase !tracking-widest"
                            />
                            <Tag
                                v-else
                                value="Al corriente"
                                severity="success"
                                class="!text-3xs !uppercase !tracking-widest"
                            />
                        </div>

                        <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1 truncate">{{ contactLine }}</p>
                        <p v-if="customerSince" class="text-2xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400 m-0 mt-2">
                            Cliente desde {{ customerSince }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <Button
                        v-if="hasPermission('customers.edit')"
                        label="Abonar"
                        icon="pi pi-dollar"
                        class="!rounded-full !text-sm !font-semibold"
                        @click="handleOpenAddBalanceFlow"
                    />
                    <Button
                        type="button"
                        label="Opciones"
                        icon="pi pi-chevron-down"
                        icon-pos="right"
                        severity="secondary"
                        outlined
                        class="!rounded-full !text-sm !font-semibold"
                        @click="toggleMenu"
                    />
                    <Menu ref="menu" :model="actionItems" :popup="true" />
                </div>
            </header>

            <CustomerSummaryCards :customer="customer" :summary="purchaseSummary" />

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
                <div class="xl:col-span-1 space-y-4">
                    <CustomerInfoCard :customer="customer" />
                    <CustomerFinancialCard v-if="hasPermission('customers.see_financial_info')" :customer="customer" />
                </div>

                <div class="xl:col-span-2 space-y-4">
                    <CustomerLayawaysCard v-if="activeLayaways?.length" :layaways="activeLayaways" />
                    <CustomerPurchasesCard :transactions="customer.transactions || []" />
                    <CustomerBalanceHistoryCard :movements="historicalMovements || []" />
                    <CustomerInvoicesCard v-if="hasBilling" :invoices="customerInvoices || []" />
                </div>
            </div>
        </div>

        <StartSessionModal
            v-model:visible="isStartSessionModalVisible"
            :cash-registers="availableCashRegisters"
            :user-bank-accounts="userBankAccounts"
        />
        <JoinSessionModal v-model:visible="isJoinSessionModalVisible" :sessions="joinableSessions" />
        <PaymentModal
            v-if="isPaymentModalVisible"
            v-model:visible="isPaymentModalVisible"
            :total-amount="0"
            :client="customer"
            :loading="isPaymentProcessing"
            payment-mode="balance"
            @submit="handleBalancePaymentSubmit"
        />
        <PrintModal
            v-if="printDataSource"
            v-model:visible="isPrintModalVisible"
            :data-source="printDataSource"
            :available-templates="availableTemplates"
        />

        <Dialog v-model:visible="isAdjustModalVisible" modal class="w-full max-w-md mx-4" :pt="dialogPt">
            <template #header>
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 rounded-full bg-accent-orange-soft flex items-center justify-center shrink-0">
                        <i class="pi pi-sliders-h text-accent-orange-strong !text-sm"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold tracking-tight text-gray-900 dark:text-white m-0">Ajuste manual</h2>
                        <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-1">
                            Modificar saldo del cliente
                        </p>
                    </div>
                </div>
            </template>

            <form class="flex flex-col gap-5 pt-2" @submit.prevent="submitAdjustment">
                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">¿Qué deseas hacer?</label>
                    <SelectButton
                        v-model="adjustForm.adjustment_type"
                        :options="adjustmentTypeOptions"
                        option-label="label"
                        option-value="value"
                        fluid
                    />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Tipo de movimiento</label>
                    <SelectButton
                        v-model="adjustForm.direction"
                        :options="adjustmentDirectionOptions"
                        option-label="label"
                        option-value="value"
                        :allow-empty="false"
                        fluid
                    >
                        <template #option="slotProps">
                            <div
                                class="flex items-center justify-center gap-1.5 w-full h-full text-2xs uppercase tracking-widest font-bold transition-colors"
                                :class="slotProps.option.value === 'credit' ? 'text-accent-green-strong dark:text-accent-green' : 'text-red-600 dark:text-red-400'"
                            >
                                <i :class="slotProps.option.icon" class="!text-3xs"></i>
                                <span>{{ slotProps.option.label }}</span>
                            </div>
                        </template>
                    </SelectButton>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        {{ adjustForm.adjustment_type === 'add' ? 'Monto del movimiento' : 'Nuevo saldo total' }}
                    </label>
                    <InputNumber
                        v-model="adjustForm.amount"
                        mode="currency"
                        currency="MXN"
                        locale="es-MX"
                        :min="0"
                        :min-fraction-digits="2"
                        :max-fraction-digits="2"
                        placeholder="$0.00"
                        :pt="{ input: inputPt }"
                    />
                    <Message v-if="adjustForm.errors.amount" severity="error" variant="simple" size="small">
                        {{ adjustForm.errors.amount }}
                    </Message>
                    <span v-else class="text-2xs text-gray-500 dark:text-gray-400 italic">El monto siempre se ingresa en positivo.</span>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Razón del ajuste</label>
                    <Textarea
                        v-model="adjustForm.notes"
                        rows="3"
                        placeholder="Ej: error en cobro anterior, bonificación, etc."
                        :pt="textareaPt"
                    />
                    <Message v-if="adjustForm.errors.notes" severity="error" variant="simple" size="small">
                        {{ adjustForm.errors.notes }}
                    </Message>
                </div>
            </form>

            <template #footer>
                <div class="flex justify-end items-center gap-3 mt-4 pt-6 border-t border-gray-200 dark:border-[#3a3a3a] w-full">
                    <Button label="Cancelar" text @click="isAdjustModalVisible = false" class="!rounded-full" />
                    <Button
                        label="Aplicar ajuste"
                        severity="warning"
                        :loading="adjustForm.processing"
                        class="!rounded-full px-6"
                        @click="submitAdjustment"
                    />
                </div>
            </template>
        </Dialog>
    </AppLayout>
</template>
