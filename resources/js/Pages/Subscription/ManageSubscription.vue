<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import InputError from '@/Components/InputError.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

const props = defineProps({
    subscription: Object,
    currentVersion: Object,
    previousVersion: Object,
    isRetry: Boolean,
    allPlanItems: Array,
    mode: String,
    currentBillingPeriod: String,
    ourBankAccounts: Array,
    hasPendingPayment: Boolean,
    isFirstPayment: Boolean,
    referrerActiveDiscountPct: Number,
    userBankAccounts: Array,
    expenseCategories: Array,
    pendingReferralCode: String,
    pendingReferralDiscountPct: { type: Number, default: 0 },
});

const confirm = useConfirm();

// --- Form state ---
const billingPeriod = ref(props.currentBillingPeriod || 'anual');
const selectedModules = ref([]);
const limitValues = ref({});

const form = useForm({
    billing_period: billingPeriod.value,
    items: [],
    total_amount: 0,
    mode: props.mode,
    payment_method: 'transferencia',
    proof_of_payment: null,
    bank_account_id: null,
    expense_category_id: null,
    referral_code: '',
});

// --- Version used as comparison baseline ---
const versionToCompare = computed(() =>
    props.isRetry ? props.previousVersion : props.currentVersion
);

// --- Item lists ---
const activeItemKeys = computed(() =>
    new Set(versionToCompare.value?.items.map(item => item.item_key) || [])
);
const availableModules = computed(() =>
    props.allPlanItems.filter(item => item.type === 'module')
);
const allLimitItems = computed(() =>
    props.allPlanItems.filter(item => item.type === 'limit')
);

// Split modules included for free (module_pos + price 0) from paid ones.
const includedModules = computed(() =>
    availableModules.value.filter(m => m.key === 'module_pos' || parseFloat(m.monthly_price) === 0)
);

const paidModules = computed(() =>
    availableModules.value.filter(m => m.key !== 'module_pos' && parseFloat(m.monthly_price) > 0)
);

// --- Smart minimum limits ---
const getMinLimit = (limitKey) => {
    const baseMins = {
        'limit_branches': 1,
        'limit_users': 1,
        'limit_products': 100,
        'limit_services': 100
    };
    const baseMin = baseMins[limitKey] || 0;

    // On renewals the absolute minimum is allowed.
    if (props.mode === 'renew') {
        return baseMin;
    }

    // On upgrades the current contracted quantity is the floor.
    const baseVersion = versionToCompare.value;
    if (!baseVersion) {
        return baseMin;
    }

    const item = baseVersion.items.find(i => i.item_key === limitKey);
    const currentQuantity = item ? item.quantity : 0;

    return Math.max(baseMin, currentQuantity);
};

// --- Initial state ---
onMounted(() => {
    if (props.currentVersion) {
        const currentModules = props.currentVersion.items
            .filter(item => item.item_type === 'module')
            .map(item => item.item_key);
        selectedModules.value = currentModules;

        allLimitItems.value.forEach(limit => {
            const currentItem = props.currentVersion.items.find(item => item.item_key === limit.key);
            limitValues.value[limit.key] = currentItem
                ? Math.max(currentItem.quantity, getMinLimit(limit.key))
                : getMinLimit(limit.key);
        });
    } else {
        allLimitItems.value.forEach(limit => {
            limitValues.value[limit.key] = getMinLimit(limit.key);
        });
        selectedModules.value = [
            'module_pos', 'module_financial_reports', 'module_transactions',
            'module_products', 'module_expenses', 'module_customers',
            'module_services', 'module_cash_registers', 'module_settings', 'module_billing'
        ];
    }
});

// --- Pricing helpers ---
const getPrice = (item) => {
    if (!item) return 0;
    const basePrice = parseFloat(item.monthly_price) || 0;
    return billingPeriod.value === 'anual' ? basePrice * 10 : basePrice;
};

// --- Proration helpers (upgrade vs renew) ---
const remainingDays = computed(() => {
    if (props.mode !== 'upgrade' || !versionToCompare.value) return 0;
    const endDate = new Date(versionToCompare.value.end_date);
    const today = new Date();
    return Math.max(0, Math.ceil((endDate - today) / (1000 * 60 * 60 * 24)));
});

const totalDaysInPeriod = computed(() => {
    if (props.mode !== 'upgrade' || !versionToCompare.value) return 365;
    return props.currentBillingPeriod === 'anual' ? 365 : 30;
});

// --- Form and UI synchronization ---
watch([selectedModules, limitValues, billingPeriod], () => {
    form.billing_period = billingPeriod.value;

    // Included modules must always stay selected.
    const includedKeys = includedModules.value.map(m => m.key);
    includedKeys.forEach(key => {
        if (!selectedModules.value.includes(key)) {
            selectedModules.value.push(key);
        }
    });

    const newItems = [];
    let totalCost = 0;

    // 1. Modules
    selectedModules.value.forEach(key => {
        const planItem = props.allPlanItems.find(item => item.key === key);
        if (!planItem) return;

        newItems.push({ key: planItem.key, quantity: 1 });

        if (props.mode === 'upgrade') {
            if (!activeItemKeys.value.has(key)) {
                const periodPrice = props.currentBillingPeriod === 'anual' ? (planItem.monthly_price * 10) : planItem.monthly_price;
                const proratedCost = (periodPrice / totalDaysInPeriod.value) * remainingDays.value;
                totalCost += proratedCost;
            }
        } else {
            totalCost += getPrice(planItem);
        }
    });

    // 2. Limits
    allLimitItems.value.forEach(limitItem => {
        // Skip limits that depend on an inactive module.
        if (limitItem.key === 'limit_services' && !selectedModules.value.includes('module_services')) {
            limitValues.value[limitItem.key] = getMinLimit(limitItem.key);
            return;
        }

        const newQuantity = limitValues.value[limitItem.key] || 0;
        if (newQuantity <= 0) return;

        newItems.push({ key: limitItem.key, quantity: newQuantity });
        const unitPricePerPackage = getPrice(limitItem);
        const pricePerUnit = unitPricePerPackage / (limitItem.meta?.quantity || 1);

        if (props.mode === 'upgrade') {
            const currentItem = versionToCompare.value?.items.find(item => item.item_key === limitItem.key);
            const currentQuantity = currentItem ? currentItem.quantity : 0;
            const addedQuantity = newQuantity - currentQuantity;

            if (addedQuantity > 0) {
                const dailyPricePerUnit = (props.currentBillingPeriod === 'anual'
                    ? (limitItem.monthly_price * 10) / (limitItem.meta?.quantity || 1)
                    : limitItem.monthly_price / (limitItem.meta?.quantity || 1)) / totalDaysInPeriod.value;

                totalCost += (dailyPricePerUnit * remainingDays.value * addedQuantity);
            }
        } else {
            totalCost += (pricePerUnit * newQuantity);
        }
    });

    form.items = newItems;
    form.total_amount = totalCost;
}, { deep: true, immediate: true });

watch(() => form.bank_account_id, (newVal) => {
    if (!newVal) {
        form.expense_category_id = null;
    }
});

// Summary items with subtotals.
const itemsForSummary = computed(() => {
    const summary = [];
    const currentItemsMap = new Map(versionToCompare.value?.items.map(i => [i.item_key, i.quantity]) || []);
    const isUpgrade = props.mode === 'upgrade';

    form.items.forEach(item => {
        const planItem = props.allPlanItems.find(i => i.key === item.key);
        if (!planItem) return;

        const currentQuantity = currentItemsMap.get(item.key) || 0;
        const newQuantity = item.quantity;
        const displayQuantity = isUpgrade ? newQuantity - currentQuantity : newQuantity;

        if (displayQuantity <= 0) return;

        let subtotal = 0;

        if (planItem.type === 'module') {
            if (isUpgrade && currentQuantity > 0) return;
            subtotal = getPrice(planItem);
        } else {
            const unitPricePerPackage = getPrice(planItem);
            const pricePerUnit = unitPricePerPackage / (planItem.meta?.quantity || 1);
            subtotal = pricePerUnit * displayQuantity;
        }

        summary.push({
            key: item.key,
            name: planItem.name,
            quantity: displayQuantity,
            subtotal,
            planItem,
        });
    });
    return summary;
});

const confirmRevert = () => {
    confirm.require({
        message: '¿Estás seguro de que quieres cancelar esta actualización y volver a tu plan anterior? Se eliminará este intento de pago.',
        header: 'Confirmar cancelación',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, cancelar',
        rejectLabel: 'No',
        acceptClass: 'p-button-danger',
        accept: () => {
            router.delete(route('subscription.revert'), {
                preserveScroll: true
            });
        }
    });
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);

const pageTitle = computed(() => (props.mode === 'upgrade' ? 'Mejorar suscripción' : 'Renovar suscripción'));

// --- Referral discount calculations ---
const referrerDiscountAmount = computed(() => {
    if (!props.referrerActiveDiscountPct || props.referrerActiveDiscountPct <= 0) return 0;
    return form.total_amount * (props.referrerActiveDiscountPct / 100);
});

const totalAfterReferrerDiscount = computed(() => {
    return form.total_amount - referrerDiscountAmount.value;
});

const referralDiscountAmount = computed(() => {
    if (!codeValidation.value?.valid || !codeValidation.value?.discount_pct) return 0;
    return form.total_amount * (codeValidation.value.discount_pct / 100);
});

const finalAmountWithReferral = computed(() => {
    return form.total_amount - referralDiscountAmount.value - referrerDiscountAmount.value;
});

const onFileSelect = (event) => {
    form.proof_of_payment = event.files[0];
};
const onFileRemove = () => {
    form.proof_of_payment = null;
};

// --- Real-time referral code validation ---
const validatingCode = ref(false);
const codeValidation = ref(null);

// Coupon saved at registration: applied on the first payment only.
const hasSavedReferral = computed(() => !!props.pendingReferralCode);
if (props.pendingReferralCode && props.pendingReferralDiscountPct) {
    codeValidation.value = {
        valid: true,
        discount_pct: props.pendingReferralDiscountPct,
        message: 'Tu cupón guardado se aplicará automáticamente.',
    };
}

let validateTimer = null;
watch(() => form.referral_code, (newCode) => {
    clearTimeout(validateTimer);
    codeValidation.value = null;

    const trimmed = (newCode || '').trim();
    if (trimmed.length < 6) {
        return;
    }

    validatingCode.value = true;
    validateTimer = setTimeout(() => {
        fetch(route('referrals.validate', { code: trimmed }))
            .then(r => r.json())
            .then(data => {
                codeValidation.value = data;
            })
            .catch(() => {
                codeValidation.value = { valid: false, message: 'Error al validar el código.' };
            })
            .finally(() => {
                validatingCode.value = false;
            });
    }, 500);
});

const canSubmit = computed(() =>
    form.items.length > 0
    && !form.processing
    && form.total_amount > 0
    && !(form.payment_method === 'transferencia' && !form.proof_of_payment)
    && !props.hasPendingPayment
    && !(form.bank_account_id && !form.expense_category_id)
);

const submitBlockedReason = computed(() =>
    form.bank_account_id && !form.expense_category_id
        ? 'Debes seleccionar una categoría de gasto si seleccionaste una cuenta'
        : ''
);

const submit = () => {
    form.post(route('subscription.manage.store'), {
        onError: (errors) => {
            console.error('Error al procesar la suscripción:', errors);
        }
    });
};
</script>
<template>
    <AppLayout :title="pageTitle">
        <div class="mx-auto max-w-6xl space-y-4 p-4 md:space-y-5 md:p-6 lg:p-8">
            <header
                class="flex flex-col gap-5 rounded-3xl border border-gray-200 bg-white p-5 md:flex-row md:items-center md:justify-between md:p-6 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent-orange-soft text-accent-orange-strong">
                        <i class="pi pi-arrow-up-right !text-xl" aria-hidden="true"></i>
                    </div>

                    <div class="min-w-0">
                        <h1 class="m-0 text-3xl font-light tracking-tight text-gray-900 md:text-4xl dark:text-white">
                            {{ pageTitle }}
                        </h1>
                        <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ mode === 'upgrade'
                                ? 'Añade módulos o incrementa los límites de tu plan actual.'
                                : 'Tu plan ha vencido o está por vencer. Selecciona tus módulos y límites para el nuevo periodo.' }}
                        </p>
                    </div>
                </div>

                <Link :href="route('subscription.show')"
                    class="flex shrink-0 items-center gap-2 text-sm font-semibold text-gray-600 no-underline transition-colors hover:text-accent-orange-strong dark:text-gray-400">
                    <i class="pi pi-arrow-left !text-xs" aria-hidden="true"></i>
                    Mi suscripción
                </Link>
            </header>

            <Message v-if="isRetry" severity="warn" :closable="false" class="!rounded-2xl">
                Tu pago anterior fue rechazado. Por favor, verifica tus items y vuelve a enviar el comprobante de pago.
            </Message>
            <Message v-if="hasPendingPayment" severity="info" :closable="false" class="!rounded-2xl">
                Ya tienes un pago pendiente de aprobación. No puedes realizar una nueva solicitud hasta que se procese.
            </Message>

            <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-3 lg:gap-5">
                <div class="space-y-4 lg:col-span-2 lg:space-y-5">
                    <FormSectionCard title="Periodo de facturación"
                        description="Elige cómo quieres pagar tu suscripción.">
                        <SelectButton v-model="billingPeriod"
                            :options="[{ label: 'Mensual', value: 'mensual' }, { label: 'Anual (2 meses gratis)', value: 'anual' }]"
                            optionLabel="label" optionValue="value" aria-labelledby="billing-period" class="w-full"
                            :disabled="mode === 'upgrade'" />
                        <p v-if="mode === 'upgrade'" class="m-0 mt-2 text-sm text-gray-500 dark:text-gray-400">
                            El periodo se alinea con tu ciclo de facturación actual ({{ currentBillingPeriod }}).
                        </p>
                    </FormSectionCard>

                    <FormSectionCard title="Módulos"
                        description="Contrata los módulos adicionales que necesitas para tu operación.">
                        <!-- Included modules (always active, no checkbox) -->
                        <div v-if="includedModules.length > 0" class="mb-6">
                            <h3 class="m-0 mb-3 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                Incluidos en plan básico
                            </h3>
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                                <div v-for="module in includedModules" :key="module.key"
                                    class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-3 opacity-70 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                                    <div
                                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent-green-soft text-accent-green-strong">
                                        <i :class="`pi ${module.meta?.icon} !text-sm`" aria-hidden="true"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="m-0 truncate text-sm font-medium text-gray-900 dark:text-white">
                                            {{ module.name }}
                                        </p>
                                        <p class="m-0 mt-0.5 text-2xs font-bold uppercase tracking-widest text-accent-green-strong">
                                            Incluido
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Paid modules (checkbox) -->
                        <div v-if="paidModules.length > 0">
                            <h3 class="m-0 mb-3 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                Módulos adicionales
                            </h3>
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                                <div v-for="module in paidModules" :key="module.key"
                                    class="flex items-center gap-3 rounded-2xl border p-4 transition-colors"
                                    :class="selectedModules.includes(module.key)
                                        ? 'border-accent-orange bg-accent-orange-soft dark:border-accent-orange'
                                        : 'border-gray-200 dark:border-[#3a3a3a]'">
                                    <Checkbox v-model="selectedModules" :inputId="module.key" :value="module.key"
                                        :disabled="(mode === 'upgrade' && activeItemKeys.has(module.key)) || hasPendingPayment" />
                                    <label :for="module.key" class="min-w-0 flex-grow cursor-pointer">
                                        <span class="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-white">
                                            <i :class="`pi ${module.meta?.icon} !text-sm text-accent-orange-strong`"
                                                aria-hidden="true"></i>
                                            {{ module.name }}
                                        </span>
                                        <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">
                                            {{ formatCurrency(getPrice(module)) }}/{{ billingPeriod === 'anual' ? 'año' : 'mes' }}
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </FormSectionCard>

                    <FormSectionCard title="Límites" description="Ajusta cuántos registros puede manejar tu cuenta.">
                        <div class="flex flex-col gap-4">
                            <div v-for="limit in allLimitItems" :key="limit.key"
                                class="flex flex-col gap-3 border-b border-gray-200 pb-4 last:border-b-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between dark:border-[#3a3a3a]">
                                <div class="min-w-0">
                                    <p class="m-0 text-sm font-semibold text-gray-900 dark:text-white">{{ limit.name }}</p>
                                    <p class="m-0 mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                        {{ formatCurrency(getPrice(limit)) }} por
                                        {{ (limit.meta && limit.meta.quantity > 1) ? `cada ${limit.meta.quantity}` : 'c/u' }}
                                        / {{ billingPeriod === 'anual' ? 'año' : 'mes' }}
                                    </p>
                                </div>

                                <InputNumber
                                    v-if="limit.key !== 'limit_services' || (limit.key === 'limit_services' && selectedModules.includes('module_services'))"
                                    v-model="limitValues[limit.key]" :min="getMinLimit(limit.key)"
                                    :step="limit.key === 'limit_products' ? 100 : (limit.key === 'limit_services' ? 100 : 1)"
                                    showButtons buttonLayout="horizontal" decrementButtonClass="p-button-secondary"
                                    incrementButtonClass="p-button-secondary" incrementIcon="pi pi-plus"
                                    decrementIcon="pi pi-minus" :inputStyle="{ width: '5rem', textAlign: 'center' }"
                                    :disabled="hasPendingPayment" />
                            </div>
                        </div>
                    </FormSectionCard>
                </div>
                <div class="space-y-4 lg:col-span-1 lg:space-y-5">
                    <div class="space-y-4 lg:sticky lg:top-24 lg:space-y-5">
                        <FormSectionCard title="Resumen de pago"
                            description="Revisa los conceptos que se cobrarán en este periodo.">
                            <p v-if="mode === 'upgrade'" class="m-0 text-sm text-gray-700 dark:text-gray-300">
                                Se te cobrará un monto prorrateado por los
                                <strong class="font-semibold text-gray-900 dark:text-white">{{ remainingDays }} días</strong>
                                restantes de tu ciclo ({{ currentBillingPeriod }}).
                            </p>
                            <p v-else class="m-0 text-sm text-gray-700 dark:text-gray-300">
                                Total de tu nuevo periodo
                                <strong class="font-semibold text-gray-900 dark:text-white">
                                    {{ billingPeriod === 'anual' ? 'anual' : 'mensual' }}
                                </strong>.
                            </p>

                            <Divider />

                            <div v-if="itemsForSummary.length > 0"
                                class="flex max-h-52 flex-col gap-2 overflow-y-auto pr-1">
                                <div v-for="item in itemsForSummary" :key="item.key"
                                    class="flex items-center justify-between gap-3">
                                    <div class="flex min-w-0 flex-col">
                                        <span class="truncate text-sm font-medium text-gray-900 dark:text-white">
                                            {{ item.name }}
                                            <span
                                                v-if="item.quantity > 1 && allLimitItems.some(l => l.key === item.key)"
                                                class="font-normal text-gray-500">
                                                (x{{ item.quantity }})
                                            </span>
                                        </span>
                                        <span v-if="parseFloat(item.planItem.monthly_price) === 0"
                                            class="text-2xs font-bold uppercase tracking-widest text-accent-green-strong">
                                            Incluido
                                        </span>
                                    </div>
                                    <span class="shrink-0 font-mono text-sm text-gray-600 dark:text-gray-400">
                                        {{ formatCurrency(item.subtotal) }}
                                    </span>
                                </div>
                            </div>
                            <p v-else class="m-0 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ mode === 'upgrade' ? 'No has añadido items nuevos.' : 'Selecciona tus items.' }}
                            </p>

                            <Divider />

                            <div class="flex items-center justify-between gap-3">
                                <span class="m-0 text-sm text-gray-500 dark:text-gray-400">
                                    {{ mode === 'upgrade' ? 'Total a pagar hoy' : 'Total del periodo' }}
                                </span>
                                <span class="text-2xl font-light tracking-tight text-gray-900 dark:text-white"
                                    :class="{ 'text-base font-normal text-gray-500 line-through': (billingPeriod === 'mensual' && referrerDiscountAmount > 0) || codeValidation?.valid }">
                                    {{ formatCurrency(form.total_amount) }}
                                </span>
                            </div>

                            <!-- Ongoing referral discount -->
                            <div v-if="billingPeriod === 'mensual' && referrerDiscountAmount > 0"
                                class="mt-3 space-y-2 rounded-2xl border border-accent-purple-soft bg-accent-purple-soft p-4 dark:border-purple-900/30 dark:bg-purple-900/10">
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <span class="text-accent-purple-strong">
                                        Descuento por referidos activos ({{ referrerActiveDiscountPct }}%)
                                    </span>
                                    <span class="font-semibold text-accent-purple-strong">
                                        -{{ formatCurrency(referrerDiscountAmount) }}
                                    </span>
                                </div>
                                <template v-if="!codeValidation?.valid">
                                    <Divider class="!my-2" />
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="text-sm font-semibold text-accent-purple-strong">
                                            Total con descuento
                                        </span>
                                        <span class="text-lg font-light tracking-tight text-accent-purple-strong">
                                            {{ formatCurrency(totalAfterReferrerDiscount) }}
                                        </span>
                                    </div>
                                </template>
                            </div>

                            <!-- Referral discount only applies to monthly billing -->
                            <div v-if="billingPeriod === 'anual' && referrerActiveDiscountPct > 0"
                                class="mt-3 flex items-start gap-3 rounded-2xl border border-accent-purple-soft bg-accent-purple-soft p-4 dark:border-purple-900/30 dark:bg-purple-900/10">
                                <i class="pi pi-info-circle mt-0.5 !text-sm text-accent-purple-strong" aria-hidden="true"></i>
                                <div>
                                    <p class="m-0 text-sm font-semibold text-accent-purple-strong">
                                        Descuento por referido no aplica en pago anual
                                    </p>
                                    <p class="m-0 mt-1 text-sm leading-relaxed text-accent-purple-strong">
                                        Tienes un {{ referrerActiveDiscountPct }}% de descuento por tus referidos activos,
                                        pero solo está disponible en pagos mensuales, ya que tus referidos podrían no
                                        renovar mes con mes y perderías el beneficio. Cambia a pago mensual para
                                        aprovecharlo.
                                    </p>
                                </div>
                            </div>

                            <!-- Referral code discount -->
                            <div v-if="codeValidation?.valid && referralDiscountAmount > 0"
                                class="mt-3 space-y-2 rounded-2xl border border-accent-green-soft bg-accent-green-soft p-4 dark:border-green-900/30 dark:bg-green-900/10">
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <span class="text-accent-green-strong">
                                        Descuento por referido ({{ codeValidation.discount_pct }}%)
                                    </span>
                                    <span class="font-semibold text-accent-green-strong">
                                        -{{ formatCurrency(referralDiscountAmount) }}
                                    </span>
                                </div>
                                <Divider class="!my-2" />
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-sm font-semibold text-accent-green-strong">Total con descuento</span>
                                    <span class="text-lg font-light tracking-tight text-accent-green-strong">
                                        {{ formatCurrency(finalAmountWithReferral) }}
                                    </span>
                                </div>
                            </div>

                            <!-- Referral code field (first payment only) -->
                            <div v-if="isFirstPayment && !hasSavedReferral" class="mt-4">
                                <Divider />
                                <div class="flex flex-col gap-1.5">
                                    <label class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                        ¿Tienes un código de referido?
                                    </label>
                                    <div class="relative">
                                        <InputText v-model="form.referral_code" placeholder="EZY-XXXXXX" maxlength="12"
                                            class="w-full" :disabled="hasPendingPayment" />
                                        <i v-if="validatingCode"
                                            class="pi pi-spin pi-spinner absolute right-3 top-1/2 -translate-y-1/2 !text-sm text-gray-400"
                                            aria-hidden="true"></i>
                                    </div>
                                    <div v-if="validatingCode" class="flex items-center gap-2 text-sm text-gray-500">
                                        <i class="pi pi-spin pi-spinner !text-xs" aria-hidden="true"></i>
                                        <span>Verificando código...</span>
                                    </div>
                                    <div v-else-if="codeValidation" class="flex items-center gap-2 text-sm"
                                        :class="codeValidation.valid ? 'text-accent-green-strong' : 'text-red-600'">
                                        <i :class="codeValidation.valid ? 'pi pi-check-circle' : 'pi pi-times-circle'"
                                            class="!text-xs" aria-hidden="true"></i>
                                        <span>{{ codeValidation.message }}</span>
                                    </div>
                                    <InputError :message="form.errors.referral_code" />
                                </div>
                            </div>

                            <!-- Saved coupon applied automatically -->
                            <div v-else-if="isFirstPayment && hasSavedReferral" class="mt-4">
                                <Divider />
                                <div
                                    class="flex items-start gap-3 rounded-2xl border border-accent-green-soft bg-accent-green-soft p-4 dark:border-green-900/30 dark:bg-green-900/10">
                                    <i class="pi pi-gift mt-0.5 !text-base text-accent-green-strong" aria-hidden="true"></i>
                                    <div>
                                        <p class="m-0 text-sm font-semibold text-accent-green-strong">
                                            Cupón de referido {{ pendingReferralCode }}
                                        </p>
                                        <p class="m-0 mt-1 text-sm text-accent-green-strong">
                                            Lo guardaste al crear tu cuenta y se aplicará automáticamente en este pago
                                            ({{ pendingReferralDiscountPct }}% de descuento).
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </FormSectionCard>
                        <FormSectionCard title="Método de pago"
                            description="Elige cómo quieres cubrir el monto de tu suscripción.">
                            <SelectButton v-model="form.payment_method"
                                :options="[
                                    { label: 'Mercado Pago', value: 'mercadopago' },
                                    { label: 'Transferencia bancaria', value: 'transferencia' },
                                ]"
                                optionLabel="label" optionValue="value" aria-labelledby="payment-method"
                                class="w-full" />

                            <!-- Mercado Pago -->
                            <div v-if="form.payment_method === 'mercadopago'" class="mt-4 flex flex-col gap-3">
                                <Message severity="info" :closable="false" class="!rounded-2xl">
                                    <div class="flex items-center gap-3">
                                        <img src="/images/Mercado_Pago_logo.webp" alt="Mercado Pago" class="h-12 w-auto">
                                        <span class="text-sm">
                                            Serás redirigido a Mercado Pago para completar tu pago de forma segura con
                                            tarjeta de crédito, débito o efectivo en tiendas de conveniencia.
                                        </span>
                                    </div>
                                </Message>
                                <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                                    Tu suscripción se activará automáticamente una vez que el pago sea confirmado
                                    por Mercado Pago.
                                </p>
                            </div>

                            <!-- Bank transfer -->
                            <div v-if="form.payment_method === 'transferencia'" class="mt-4 flex flex-col gap-4">
                                <Message severity="info" :closable="false" class="!rounded-2xl">
                                    Realiza tu pago a cualquiera de las siguientes cuentas y sube tu comprobante.
                                </Message>

                                <Accordion :activeIndex="0">
                                    <AccordionPanel v-for="account in ourBankAccounts" :key="account.id"
                                        :value="account.id">
                                        <AccordionHeader>
                                            <span class="flex w-full items-center gap-2">
                                                <i class="pi pi-building-columns !text-sm" aria-hidden="true"></i>
                                                <span class="text-sm font-semibold">{{ account.bank_name }}</span>
                                            </span>
                                        </AccordionHeader>
                                        <AccordionContent>
                                            <ul class="m-0 list-none space-y-2 p-0 text-sm text-gray-700 dark:text-gray-300">
                                                <li><strong class="font-semibold">Titular:</strong> {{ account.owner_name }}</li>
                                                <li><strong class="font-semibold">No. de cuenta:</strong> {{ account.account_number }}</li>
                                                <li v-if="account.clabe">
                                                    <strong class="font-semibold">CLABE:</strong> {{ account.clabe }}
                                                </li>
                                                <li v-if="account.card_number">
                                                    <strong class="font-semibold">No. de tarjeta:</strong> {{ account.card_number }}
                                                </li>
                                            </ul>
                                        </AccordionContent>
                                    </AccordionPanel>
                                </Accordion>

                                <!-- Optional expense registration -->
                                <div class="flex flex-col gap-4 border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                                    <div>
                                        <h3 class="m-0 text-sm font-semibold text-gray-900 dark:text-white">
                                            Registrar gasto (opcional)
                                        </h3>
                                        <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                                            Selecciona la cuenta de la que transferiste para registrar el gasto
                                            automáticamente.
                                        </p>
                                    </div>

                                    <div class="flex flex-col gap-1.5">
                                        <label for="bank_account_id"
                                            class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                            Cuenta de origen
                                        </label>
                                        <Select v-model="form.bank_account_id" :options="userBankAccounts"
                                            optionLabel="account_name" optionValue="id"
                                            placeholder="Selecciona una cuenta" class="w-full" showClear
                                            :invalid="!!form.errors.bank_account_id" :disabled="hasPendingPayment">
                                            <template #option="{ option }">
                                                <div class="flex flex-col">
                                                    <span>{{ option.account_name }}</span>
                                                    <small class="text-gray-500">{{ option.bank_name }}</small>
                                                </div>
                                            </template>
                                        </Select>
                                        <InputError :message="form.errors.bank_account_id" />
                                    </div>

                                    <div v-if="form.bank_account_id" class="flex flex-col gap-1.5">
                                        <label for="expense_category_id"
                                            class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                            Categoría del gasto *
                                        </label>
                                        <Select v-model="form.expense_category_id" :options="expenseCategories"
                                            optionLabel="name" optionValue="id"
                                            placeholder="Selecciona una categoría" class="w-full"
                                            :invalid="!!form.errors.expense_category_id" :disabled="hasPendingPayment" />
                                        <InputError :message="form.errors.expense_category_id" />
                                    </div>
                                </div>

                                <!-- Payment proof upload -->
                                <div class="flex flex-col gap-3 border-t border-gray-200 pt-4 dark:border-[#3a3a3a]">
                                    <label class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                                        Comprobante de pago *
                                    </label>
                                    <FileUpload name="proof_of_payment" @select="onFileSelect" @remove="onFileRemove"
                                        :showUploadButton="false" :showCancelButton="false" :multiple="false"
                                        accept="image/*,application/pdf" :maxFileSize="10000000"
                                        :disabled="hasPendingPayment">
                                        <template #empty>
                                            <p class="m-0 p-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                                Arrastra y suelta tu archivo (PDF, JPG, PNG).
                                            </p>
                                        </template>
                                    </FileUpload>
                                    <InputError :message="form.errors.proof_of_payment" />
                                </div>
                            </div>

                            <Button v-if="isRetry && !hasPendingPayment" @click="confirmRevert"
                                label="Cancelar y volver al plan anterior" icon="pi pi-times" severity="danger"
                                outlined class="mt-4 w-full !rounded-full" />

                            <Button @click="submit" :disabled="!canSubmit" :loading="form.processing"
                                v-tooltip.bottom="submitBlockedReason" class="mt-4 w-full !rounded-full">
                                <template v-if="form.payment_method === 'mercadopago'">
                                    <span>Pagar con Mercado Pago</span>
                                </template>
                                <template v-else>
                                    {{ isRetry ? 'Reintentar pago' : (mode === 'renew' ? 'Confirmar y pagar' : 'Enviar comprobante') }}
                                </template>
                            </Button>
                        </FormSectionCard>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>