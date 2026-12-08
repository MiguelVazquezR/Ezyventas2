<script setup>
import { computed, markRaw, nextTick, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import RolePermissionsModal from '@/Components/RolePermissionsModal.vue';
import CreateRoleModal from '@/Components/CreateRoleModal.vue';
import UserForm from './Partials/UserForm.vue';

const props = defineProps({
    roles: Array,
    permissions: Object,
    userLimit: Number,
    userUsage: Number,
    bankAccounts: Array,
});

// -1 significa usuarios ilimitados en el plan actual.
const limitReached = computed(() => props.userLimit !== -1 && props.userUsage >= props.userLimit);

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role_id: null,
    bank_account_ids: [],
});

// ──────────────────────────────────────
// Roles (inline management)
// ──────────────────────────────────────
const localRoles = ref([...props.roles]);
const isCreateRoleModalVisible = ref(false);
const isPermissionsModalVisible = ref(false);
const selectedRoleForPermissions = ref(null);

const handleRoleCreated = (newRole) => {
    localRoles.value.push(markRaw(newRole));
    nextTick(() => {
        form.role_id = newRole.id;
    });
};

const showRolePermissions = (roleId) => {
    if (!roleId) return;

    const role = localRoles.value.find(item => item.id === roleId);
    if (!role) return;

    selectedRoleForPermissions.value = role;
    isPermissionsModalVisible.value = true;
};

const submit = () => {
    form.post(route('users.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};

const cancel = () => router.visit(route('users.index'));
</script>

<template>
    <Head title="Nuevo usuario" />
    <AppLayout>
        <template v-if="limitReached">
            <div class="mx-auto flex max-w-3xl flex-col items-center gap-3 rounded-3xl border border-gray-200 bg-white p-8 text-center dark:border-[#3a3a3a] dark:bg-[#232323]">
                <i class="pi pi-exclamation-triangle !text-5xl text-accent-orange" aria-hidden="true"></i>
                <h1 class="m-0 text-xl font-semibold text-gray-900 dark:text-white">Límite de usuarios alcanzado</h1>
                <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                    Tu plan permite <strong>{{ userLimit }} usuarios</strong> y ya usas {{ userUsage }}.
                    Mejora tu plan para agregar más miembros del equipo.
                </p>
                <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                    <Link :href="route('users.index')">
                        <Button label="Volver a usuarios" severity="secondary" outlined class="!rounded-full" />
                    </Link>
                    <a :href="route('subscription.manage')" target="_blank" rel="noopener noreferrer">
                        <Button label="Mejorar mi plan" icon="pi pi-arrow-up" class="!rounded-full" />
                    </a>
                </div>
            </div>
        </template>

        <template v-else>
            <FormActionBar title="Nuevo usuario" :dirty="form.isDirty" :processing="form.processing"
                submit-label="Crear usuario" submit-label-compact="Crear" @submit="submit" @cancel="cancel" />

            <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
                <UserForm :form="form" :roles="localRoles" :bank-accounts="bankAccounts"
                    @create-role="isCreateRoleModalVisible = true" @show-permissions="showRolePermissions" />
            </form>
        </template>

        <RolePermissionsModal v-model:visible="isPermissionsModalVisible" :role="selectedRoleForPermissions" />
        <CreateRoleModal v-model:visible="isCreateRoleModalVisible" :permissions="permissions"
            @created="handleRoleCreated" />
    </AppLayout>
</template>
