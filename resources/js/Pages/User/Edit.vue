<script setup>
import { markRaw, nextTick, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import RolePermissionsModal from '@/Components/RolePermissionsModal.vue';
import CreateRoleModal from '@/Components/CreateRoleModal.vue';
import UserForm from './Partials/UserForm.vue';

const props = defineProps({
    user: Object,
    roles: Array,
    permissions: Object,
    bankAccounts: Array,
});

const form = useForm({
    _method: 'PUT',
    name: props.user.name,
    email: props.user.email,
    password: '',
    password_confirmation: '',
    role_id: props.user.roles[0]?.id || null,
    bank_account_ids: props.user.bank_accounts?.map(account => account.id) || [],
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
    form.post(route('users.update', props.user.id), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};

const cancel = () => router.visit(route('users.index'));
</script>

<template>
    <Head :title="`Editar usuario: ${user.name}`" />
    <AppLayout>
        <FormActionBar :title="`Editar usuario: ${user.name}`" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Guardar cambios" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <UserForm :form="form" :roles="localRoles" :bank-accounts="bankAccounts" is-edit
                @create-role="isCreateRoleModalVisible = true" @show-permissions="showRolePermissions" />
        </form>

        <RolePermissionsModal v-model:visible="isPermissionsModalVisible" :role="selectedRoleForPermissions" />
        <CreateRoleModal v-model:visible="isCreateRoleModalVisible" :permissions="permissions"
            @created="handleRoleCreated" />
    </AppLayout>
</template>
