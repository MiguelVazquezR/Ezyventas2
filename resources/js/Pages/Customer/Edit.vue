<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import CustomerForm from './Partials/CustomerForm.vue';

const props = defineProps({
    customer: Object,
});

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

const mainAddress = props.customer.address || emptyAddress();
const fiscalAddress = props.customer.fiscal_address || null;

// Un domicilio fiscal vacío significa que se usa el mismo del cliente.
const sameAddress = ref(!fiscalAddress || Object.values(fiscalAddress).every((value) => !value));

const form = useForm({
    _method: 'PUT',
    name: props.customer.name,
    company_name: props.customer.company_name,
    email: props.customer.email,
    phone: props.customer.phone,
    tax_id: props.customer.tax_id,
    tax_regime: props.customer.tax_regime || '',
    credit_limit: props.customer.credit_limit,
    address: mainAddress,
    fiscal_address: fiscalAddress || copyAddress(mainAddress),
});

// ──────────────────────────────────────
// Billing module gate
// ──────────────────────────────────────
const hasBilling = computed(() => usePage().props.auth.active_modules?.includes('module_billing'));

// ──────────────────────────────────────
// Fiscal address toggle
// ──────────────────────────────────────
watch(sameAddress, (value) => {
    form.fiscal_address = value ? copyAddress(form.address) : emptyAddress();
});

watch(() => form.address, (address) => {
    if (sameAddress.value) {
        form.fiscal_address = copyAddress(address);
    }
}, { deep: true });

const submit = () => form.put(route('customers.update', props.customer.id));

const cancel = () => router.visit(route('customers.index'));
</script>

<template>
    <Head :title="`Editar cliente: ${customer.name}`" />
    <AppLayout>
        <FormActionBar :title="`Editar cliente: ${customer.name}`" :dirty="form.isDirty"
            :processing="form.processing" submit-label="Guardar cambios" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <CustomerForm :form="form" :has-billing="hasBilling" v-model:same-address="sameAddress" />
        </form>
    </AppLayout>
</template>
