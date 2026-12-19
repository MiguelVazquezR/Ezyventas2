<script setup>
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

defineProps({
    customer: {
        type: Object,
        required: true,
    },
    canSeeDetails: {
        type: Boolean,
        default: false,
    },
    canEdit: {
        type: Boolean,
        default: false,
    },
    canSeeFinancials: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['go-to-details', 'go-to-edit']);

const getBalanceClass = (balance) => {
    if (balance > 0) return 'text-accent-green-strong';
    if (balance < 0) return 'text-red-600 dark:text-red-400';

    return 'text-gray-900 dark:text-white';
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value || 0);

const formatAddress = (address) => {
    if (!address) return 'No registrada';
    if (typeof address === 'string') return address;

    const parts = [];
    if (address.street) parts.push(address.street);
    if (address.exterior_number) parts.push(address.exterior_number);
    if (address.neighborhood) parts.push(address.neighborhood);
    if (address.city) parts.push(address.city);
    if (address.state) parts.push(address.state);

    return parts.length > 0 ? parts.join(', ') : 'No registrada';
};
</script>

<template>
    <div class="flex h-full flex-col">
        <!-- Contenedor scrolleable -->
        <div class="custom-scrollbar flex-1 space-y-4 overflow-y-auto p-4 pb-6 md:p-6">

            <!-- Identidad -->
            <section class="rounded-3xl border border-gray-200 bg-white p-5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <Avatar :label="customer.name ? customer.name.substring(0, 1).toUpperCase() : 'C'"
                        size="xlarge"
                        shape="circle"
                        class="shrink-0 !bg-accent-blue-soft !text-accent-blue-strong text-lg font-semibold" />
                    <div class="min-w-0">
                        <h3 class="m-0 truncate text-lg font-semibold leading-tight text-gray-900 dark:text-white" :title="customer.name">
                            {{ customer.name }}
                        </h3>
                        <p v-if="customer.company_name"
                            class="m-0 mt-1 flex items-center gap-1 truncate text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            <i class="pi pi-building !text-3xs" aria-hidden="true"></i> {{ customer.company_name }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Contacto -->
            <FormSectionCard title="Información de contacto" description="Datos para localizar al cliente.">
                <dl class="m-0 flex flex-col divide-y divide-gray-200 dark:divide-[#3a3a3a]">
                    <div class="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-gray-50 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <i class="pi pi-phone !text-sm text-gray-500 dark:text-gray-400" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Teléfono principal</dt>
                            <dd class="m-0 mt-1 break-words text-sm font-medium text-gray-900 dark:text-white">
                                {{ customer.phone || 'No registrado' }}
                            </dd>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-gray-50 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <i class="pi pi-envelope !text-sm text-gray-500 dark:text-gray-400" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Correo electrónico</dt>
                            <dd class="m-0 mt-1 break-all text-sm font-medium text-gray-900 dark:text-white">
                                {{ customer.email || 'No registrado' }}
                            </dd>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-gray-50 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                            <i class="pi pi-map-marker !text-sm text-gray-500 dark:text-gray-400" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Dirección</dt>
                            <dd class="m-0 mt-1 break-words text-sm font-medium leading-snug text-gray-900 dark:text-white">
                                {{ formatAddress(customer.address) }}
                            </dd>
                        </div>
                    </div>
                </dl>
            </FormSectionCard>

            <!-- Estado financiero -->
            <FormSectionCard v-if="canSeeFinancials" title="Estado financiero" description="Saldo pendiente y crédito disponible.">
                <div class="flex items-end justify-between gap-4 border-b border-gray-200 pb-4 dark:border-[#3a3a3a]">
                    <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Saldo actual</p>
                    <p class="m-0 text-3xl font-light leading-none tracking-tight" :class="getBalanceClass(customer.balance)">
                        {{ formatCurrency(customer.balance) }}
                    </p>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Límite de crédito</p>
                        <p class="m-0 mt-1 font-mono text-sm text-gray-900 dark:text-white">{{ formatCurrency(customer.credit_limit) }}</p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Crédito disponible</p>
                        <p class="m-0 mt-1 font-mono text-sm font-semibold text-accent-green-strong">{{ formatCurrency(customer.available_credit || 0) }}</p>
                    </div>
                </div>
            </FormSectionCard>
        </div>

        <!-- Acciones fijas del drawer -->
        <div class="flex flex-col gap-2 border-t border-gray-200 bg-white p-4 dark:border-[#3a3a3a] dark:bg-[#232323] md:p-6">
            <Button v-if="canSeeDetails"
                label="Ver perfil completo"
                icon="pi pi-id-card"
                rounded
                fluid
                @click="$emit('go-to-details')" />
            <Button v-if="canEdit"
                label="Editar información"
                icon="pi pi-pencil"
                severity="secondary"
                outlined
                rounded
                fluid
                @click="$emit('go-to-edit')" />
        </div>
    </div>
</template>

