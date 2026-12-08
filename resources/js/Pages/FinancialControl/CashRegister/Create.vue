<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import CashRegisterForm from './Partials/CashRegisterForm.vue';

const props = defineProps({
    cashRegisterLimit: Number,
    cashRegisterUsage: Number,
});

// -1 significa cajas ilimitadas en el plan actual.
const limitReached = computed(() => props.cashRegisterLimit !== -1 && props.cashRegisterUsage >= props.cashRegisterLimit);

const form = useForm({
    name: '',
    is_active: true,
});

const submit = () => form.post(route('cash-registers.store'));

const cancel = () => router.visit(route('cash-registers.index'));
</script>

<template>
    <Head title="Nueva caja" />
    <AppLayout>
        <template v-if="limitReached">
            <div class="mx-auto flex max-w-3xl flex-col items-center gap-3 rounded-3xl border border-gray-200 bg-white p-8 text-center dark:border-[#3a3a3a] dark:bg-[#232323]">
                <i class="pi pi-exclamation-triangle !text-5xl text-accent-orange" aria-hidden="true"></i>
                <h1 class="m-0 text-xl font-semibold text-gray-900 dark:text-white">Límite de cajas alcanzado</h1>
                <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                    Tu plan permite <strong>{{ cashRegisterLimit }} cajas</strong> y ya usas {{ cashRegisterUsage }}.
                    Mejora tu plan para abrir más cajas.
                </p>
                <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                    <Link :href="route('cash-registers.index')">
                        <Button label="Volver a cajas" severity="secondary" outlined class="!rounded-full" />
                    </Link>
                    <a :href="route('subscription.manage')" target="_blank" rel="noopener noreferrer">
                        <Button label="Mejorar mi plan" icon="pi pi-arrow-up" class="!rounded-full" />
                    </a>
                </div>
            </div>
        </template>

        <template v-else>
            <FormActionBar title="Nueva caja" :dirty="form.isDirty" :processing="form.processing"
                submit-label="Crear caja" submit-label-compact="Crear" @submit="submit" @cancel="cancel" />

            <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
                <CashRegisterForm :form="form" />
            </form>
        </template>
    </AppLayout>
</template>
