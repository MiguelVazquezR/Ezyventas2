<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import CashRegisterForm from './Partials/CashRegisterForm.vue';

const props = defineProps({
    cashRegister: Object,
});

const form = useForm({
    _method: 'PUT',
    name: props.cashRegister.name,
    is_active: props.cashRegister.is_active,
});

const submit = () => form.put(route('cash-registers.update', props.cashRegister.id));

const cancel = () => router.visit(route('cash-registers.index'));
</script>

<template>
    <Head :title="`Editar caja: ${cashRegister.name}`" />
    <AppLayout>
        <FormActionBar :title="`Editar caja: ${cashRegister.name}`" :dirty="form.isDirty"
            :processing="form.processing" submit-label="Guardar cambios" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <CashRegisterForm :form="form" />
        </form>
    </AppLayout>
</template>
