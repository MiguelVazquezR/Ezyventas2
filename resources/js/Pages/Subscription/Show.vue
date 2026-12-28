<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

// --- Subscription partials ---
import GeneralInfoCard from './Partials/GeneralInfoCard.vue';
import PlanDetailsCard from './Partials/PlanDetailsCard.vue';
import BranchesCard from './Partials/BranchesCard.vue';
import BankAccountsCard from './Partials/BankAccountsCard.vue';
import HistoryCard from './Partials/HistoryCard.vue';

const props = defineProps({
    subscription: Object,
    planItems: Array,
    usageData: Object,
    subscriptionStatus: Object,
    pendingPayment: Object,
    lastRejectedPayment: Object,
    fiscalDocumentUrl: String,
    logoUrl: { type: String, default: null },
});

// --- Shared helpers passed down to the partial cards ---
const mainBranch = computed(() => {
    return props.subscription.branches.find(b => b.is_main) || props.subscription.branches[0];
});

const currentVersion = computed(() => props.subscription?.versions?.[0] || null);

const activeLimits = computed(() => {
    if (!currentVersion.value) return [];
    return currentVersion.value.items.filter(item => item.item_type === 'limit');
});

const branchLimit = computed(() => {
    if (!activeLimits.value) return null;
    return activeLimits.value.find(l => l.item_key === 'limit_branches');
});

const branchUsage = computed(() => props.usageData?.branches ?? 0);

const branchLimitReached = computed(() => {
    if (!branchLimit.value || branchLimit.value.quantity === -1) {
        return false;
    }
    return branchUsage.value >= branchLimit.value.quantity;
});

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
</script>

<template>
    <Head title="Mi suscripción" />
    <AppLayout>
        <div class="mx-auto max-w-6xl space-y-4 p-4 md:space-y-5 md:p-6 lg:p-8">
            <header
                class="flex flex-col gap-5 rounded-3xl border border-gray-200 bg-white p-5 md:flex-row md:items-center md:justify-between md:p-6 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent-orange-soft text-accent-orange-strong">
                        <i class="pi pi-credit-card !text-xl" aria-hidden="true"></i>
                    </div>

                    <div class="min-w-0">
                        <h1 class="m-0 text-3xl font-light tracking-tight text-gray-900 md:text-4xl dark:text-white">
                            Mi suscripción
                        </h1>
                        <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Gestiona tu plan, sucursales y facturación.
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row md:shrink-0">
                    <Link :href="route('dashboard')"
                        class="flex items-center justify-center gap-2 rounded-full px-4 py-2 text-sm font-semibold text-gray-600 no-underline transition-colors hover:text-accent-orange-strong dark:text-gray-400">
                        <i class="pi pi-arrow-left !text-xs" aria-hidden="true"></i>
                        Volver al panel principal
                    </Link>

                    <Link :href="route('subscription.manage')">
                        <Button label="Administrar plan" icon="pi pi-sliders-h" class="w-full !rounded-full sm:w-auto" />
                    </Link>
                </div>
            </header>

            <!-- Pending transfer payment (Mercado Pago approves itself) -->
            <div v-if="pendingPayment"
                class="flex items-start gap-4 rounded-2xl border border-accent-blue-soft bg-accent-blue-soft/60 p-4 md:p-5 dark:border-blue-900/30 dark:bg-blue-900/10">
                <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-accent-blue-strong dark:bg-[#1a1a1a]">
                    <i class="pi pi-info-circle !text-base" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <p class="m-0 mb-1 text-2xs font-bold uppercase tracking-widest text-accent-blue-strong">
                        Pago en revisión
                    </p>
                    <div v-if="pendingPayment.referral_discount_pct" class="space-y-1">
                        <p class="m-0 text-sm leading-relaxed text-gray-700 dark:text-gray-300">
                            Tu pago de
                            <strong class="font-mono font-bold text-gray-500 line-through">
                                {{ formatCurrency(parseFloat(pendingPayment.amount) + parseFloat(pendingPayment.referral_discount_amount || 0)) }}
                            </strong>
                            con un descuento del <strong class="font-bold">{{ pendingPayment.referral_discount_pct }}%</strong>
                            por referido quedó en
                            <strong class="font-mono font-bold">{{ formatCurrency(pendingPayment.amount) }}</strong>
                            por {{ pendingPayment.payment_method === 'mercadopago' ? 'Mercado Pago' : 'transferencia' }}.
                        </p>
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-accent-green-soft px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-accent-green-strong">
                            <i class="pi pi-check-circle !text-2xs" aria-hidden="true"></i>
                            descuento por referido aplicado
                        </span>
                    </div>
                    <p v-else class="m-0 text-sm leading-relaxed text-gray-700 dark:text-gray-300">
                        Tu pago de <strong class="font-mono font-bold">{{ formatCurrency(pendingPayment.amount) }}</strong>
                        por transferencia está en revisión. Tu plan se activará automáticamente una vez aprobado por
                        nuestro equipo.
                    </p>
                </div>
            </div>

            <!-- Rejected payment -->
            <div v-if="lastRejectedPayment"
                class="flex items-start gap-4 rounded-2xl border border-red-200 bg-red-50 p-4 md:p-5 dark:border-red-900/30 dark:bg-red-900/10">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-red-600 dark:bg-[#1a1a1a]">
                    <i class="pi pi-exclamation-circle !text-base" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <p class="m-0 mb-1 text-2xs font-bold uppercase tracking-widest text-red-600">Pago rechazado</p>
                    <p class="m-0 mb-3 text-sm leading-relaxed text-red-900 dark:text-red-200">
                        Tu último pago fue rechazado por el siguiente motivo:
                        <strong class="font-bold">{{ lastRejectedPayment.payment_details.rejection_reason }}</strong>
                    </p>
                    <Button as="a" :href="route('subscription.manage')" label="Gestionar pago nuevamente"
                        icon="pi pi-refresh" size="small" severity="danger" outlined class="!rounded-full" />
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3 lg:gap-5">
                <div class="space-y-4 lg:col-span-1 lg:space-y-5">
                    <GeneralInfoCard :subscription="subscription" :main-branch="mainBranch"
                        :pending-payment="pendingPayment" :logo-url="logoUrl" />
                </div>

                <div class="space-y-4 lg:col-span-2 lg:space-y-5">
                    <PlanDetailsCard :current-version="currentVersion" :plan-items="planItems" :usage-data="usageData"
                        :active-limits="activeLimits" :subscription-status="subscriptionStatus"
                        :pending-payment="pendingPayment" :last-rejected-payment="lastRejectedPayment" />

                    <BranchesCard :subscription="subscription" :branch-limit="branchLimit" :branch-usage="branchUsage"
                        :branch-limit-reached="branchLimitReached" />

                    <BankAccountsCard :subscription="subscription" />

                    <HistoryCard :subscription="subscription" :fiscal-document-url="fiscalDocumentUrl" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>