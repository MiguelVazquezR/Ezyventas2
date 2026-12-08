<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import CustomerForm from './Partials/CustomerForm.vue';

const emptyAddress = () => ({
    street: '',
    exterior_number: '',
    interior_number: '',
    neighborhood: '',
    zip_code: '',
    city: '',
    state: '',
    cross_streets: '',
    notes: '',
});

const copyAddress = (src) => ({
    street: src.street || '',
    exterior_number: src.exterior_number || '',
    interior_number: src.interior_number || '',
    neighborhood: src.neighborhood || '',
    zip_code: src.zip_code || '',
    city: src.city || '',
    state: src.state || '',
});

const form = useForm({
    name: '',
    company_name: '',
    email: '',
    phone: '',
    tax_id: '',
    tax_regime: '',
    credit_limit: 0,
    initial_balance: 0,
    address: emptyAddress(),
    fiscal_address: emptyAddress(),
});

// ──────────────────────────────────────
// Billing module gate
// ──────────────────────────────────────
const hasBilling = computed(() => usePage().props.auth.active_modules?.includes('module_billing'));

// ──────────────────────────────────────
// Fiscal address toggle
// ──────────────────────────────────────
const sameAddress = ref(true);

watch(sameAddress, (value) => {
    form.fiscal_address = value ? copyAddress(form.address) : emptyAddress();
});

watch(() => form.address, (address) => {
    if (sameAddress.value) {
        form.fiscal_address = copyAddress(address);
    }
}, { deep: true });

// Estado para controlar la dirección del saldo visualmente
const balanceDirection = ref('credit');

const submit = () => {
    form.transform((data) => {
        let finalBalance = Math.abs(Number(data.initial_balance));

        if (balanceDirection.value === 'debit') {
            finalBalance = -finalBalance;
        }

        return {
            ...data,
            initial_balance: finalBalance,
        };
    }).post(route('customers.store'));
};

const cancel = () => router.visit(route('customers.index'));
</script>

<template>
    <Head title="Nuevo cliente" />
    <AppLayout>
        <FormActionBar title="Nuevo cliente" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Guardar cliente" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <CustomerForm :form="form" :has-billing="hasBilling" show-initial-balance
                v-model:same-address="sameAddress" v-model:balance-direction="balanceDirection" />
        </form>
    </AppLayout>
</template>
