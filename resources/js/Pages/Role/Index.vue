<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { usePermissions } from '@/Composables';
import RoleFormDialog from './Partials/RoleFormDialog.vue';
import PermissionFormDialog from './Partials/PermissionFormDialog.vue';

const props = defineProps({
    roles: { type: Array, default: () => [] },
    permissions: { type: Object, default: () => ({}) },
});

const page = usePage();
const confirm = useConfirm();
const { hasPermission } = usePermissions();

const canManage = computed(() => hasPermission('settings.roles_permissions.manage'));
const canDelete = computed(() => hasPermission('settings.roles_permissions.delete'));

// El catálogo de permisos solo lo edita el super admin de la plataforma.
const isSuperAdmin = computed(() => page.props.auth.user.id === 1);

// ──────────────────────────────────────
// Rol seleccionado y sus permisos
// ──────────────────────────────────────
const selectedRoleId = ref(props.roles[0]?.id ?? null);

const selectedRole = computed(
    () => props.roles.find((role) => role.id === selectedRoleId.value) ?? null,
);

const permissionsForm = useForm({ permissions: [] });

// La fuente de verdad es el servidor: al cambiar de rol se recargan sus ids.
const syncFromRole = () => {
    const ids = selectedRole.value ? selectedRole.value.permissions.map((permission) => permission.id) : [];

    permissionsForm.permissions = [...ids];
    permissionsForm.defaults({ permissions: [...ids] });
    permissionsForm.clearErrors();
};

watch(selectedRole, syncFromRole, { immediate: true });

// Al crear un rol nuevo queda seleccionado; si el activo se elimina, se cae al primero.
watch(() => props.roles, (roles, previousRoles = []) => {
    const previousIds = previousRoles.map((role) => role.id);
    const createdRole = roles.find((role) => !previousIds.includes(role.id));

    if (createdRole) {
        selectedRoleId.value = createdRole.id;

        return;
    }

    if (!roles.some((role) => role.id === selectedRoleId.value)) {
        selectedRoleId.value = roles[0]?.id ?? null;
    }
});

// ──────────────────────────────────────
// Grupos de permisos
// ──────────────────────────────────────
const groups = computed(() => Object.entries(props.permissions));

const totalPermissions = computed(
    () => groups.value.reduce((total, [, group]) => total + group.length, 0),
);

const openGroups = ref(Object.keys(props.permissions));

// Al crear un permiso con un módulo nuevo, ese grupo se abre solo.
watch(() => Object.keys(props.permissions), (keys, previousKeys = []) => {
    const added = keys.filter((key) => !previousKeys.includes(key));

    if (added.length) {
        openGroups.value = [...new Set([...openGroups.value, ...added])];
    }
});

const groupIds = (group) => group.map((permission) => permission.id);

const selectedInGroup = (group) => groupIds(group).filter((id) => permissionsForm.permissions.includes(id)).length;

const isGroupSelected = (group) => {
    const ids = groupIds(group);

    return ids.length > 0 && ids.every((id) => permissionsForm.permissions.includes(id));
};

const isGroupPartial = (group) => {
    const selected = selectedInGroup(group);

    return selected > 0 && selected < group.length;
};

const toggleGroup = (group) => {
    const ids = groupIds(group);

    permissionsForm.permissions = isGroupSelected(group)
        ? permissionsForm.permissions.filter((id) => !ids.includes(id))
        : [...new Set([...permissionsForm.permissions, ...ids])];
};

// ──────────────────────────────────────
// Guardar / descartar
// ──────────────────────────────────────
const submitPermissions = () => {
    if (!selectedRole.value) {
        return;
    }

    permissionsForm.put(route('roles.update', selectedRole.value.id), { preserveScroll: true });
};

const discardChanges = () => syncFromRole();

// ──────────────────────────────────────
// Diálogos
// ──────────────────────────────────────
const isRoleDialogVisible = ref(false);
const isPermissionDialogVisible = ref(false);
const permissionForEdit = ref(null);

const openCreatePermission = () => {
    permissionForEdit.value = null;
    isPermissionDialogVisible.value = true;
};

const openEditPermission = (permission) => {
    permissionForEdit.value = permission;
    isPermissionDialogVisible.value = true;
};

// ──────────────────────────────────────
// Eliminar
// ──────────────────────────────────────
const confirmDeleteRole = (role) => {
    confirm.require({
        header: 'Eliminar rol',
        message: `¿Eliminar el rol "${role.name}"? Los usuarios que lo tengan asignado perderán sus accesos.`,
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => router.delete(route('roles.destroy', role.id)),
    });
};

const confirmDeletePermission = (permission) => {
    confirm.require({
        header: 'Eliminar permiso',
        message: `¿Eliminar el permiso "${permission.description}"? Se quitará de todos los roles.`,
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => router.delete(route('permissions.destroy', permission.id), { preserveScroll: true }),
    });
};

// ──────────────────────────────────────
// Tesla UI pass-through
// ──────────────────────────────────────
const accordionPt = {
    headerAction: { class: 'px-1 py-3 transition-colors' },
    content: { class: 'px-1 pb-3 pt-0' },
};
</script>


<template>
    <Head title="Roles y permisos" />
    <AppLayout>
        <FormActionBar title="Roles y permisos" :dirty="permissionsForm.isDirty"
            :processing="permissionsForm.processing" submit-label="Guardar permisos"
            submit-label-compact="Guardar" cancel-label="Descartar" @submit="submitPermissions"
            @cancel="discardChanges" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submitPermissions">
            <FormSectionCard title="Rol"
                description="Elige el rol que quieres configurar y revisa cuántos permisos tiene activos.">
                <template #action>
                    <div class="flex items-center gap-1">
                        <Button v-if="canManage" type="button" icon="pi pi-plus" severity="secondary" text size="small"
                            aria-label="Crear rol" v-tooltip.bottom="'Crear rol'" @click="isRoleDialogVisible = true" />
                        <Button v-if="canDelete" type="button" icon="pi pi-trash" severity="secondary" text size="small"
                            aria-label="Eliminar rol" v-tooltip.bottom="'Eliminar rol'" :disabled="!selectedRole"
                            @click="confirmDeleteRole(selectedRole)" />
                    </div>
                </template>

                <div v-if="roles.length" class="flex flex-col gap-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="role-select"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Rol *
                        </label>
                        <Select id="role-select" v-model="selectedRoleId" :options="roles" optionLabel="name"
                            optionValue="id" placeholder="Selecciona un rol" filter fluid />
                    </div>

                    <p class="text-sm text-gray-500 dark:text-gray-400 m-0">
                        <span class="font-medium text-gray-900 dark:text-white">
                            {{ permissionsForm.permissions.length }} de {{ totalPermissions }}
                        </span>
                        permisos activos en este rol.
                    </p>
                </div>

                <div v-else
                    class="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-gray-200 p-6 text-center dark:border-[#3a3a3a]">
                    <i class="pi pi-id-card !text-3xl text-gray-400" aria-hidden="true"></i>
                    <div>
                        <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Aún no hay roles</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400 m-0 mt-1">
                            Crea el primer rol para asignarle permisos.
                        </p>
                    </div>
                    <Button v-if="canManage" type="button" label="Crear rol" icon="pi pi-plus"
                        @click="isRoleDialogVisible = true" />
                </div>
            </FormSectionCard>

            <FormSectionCard title="Permisos del rol"
                description="Marca los módulos y acciones a los que tendrá acceso. El cambio se guarda al final.">
                <template #action>
                    <Button v-if="isSuperAdmin" type="button" label="Nuevo permiso" icon="pi pi-shield"
                        severity="secondary" text size="small" @click="openCreatePermission" />
                </template>

                <Accordion v-if="selectedRole && groups.length" v-model:value="openGroups" :multiple="true"
                    :pt="accordionPt">
                    <AccordionPanel v-for="(group, groupIndex) in groups" :key="group[0]" :value="String(group[0])">
                        <AccordionHeader>
                            <div class="flex w-full items-center gap-3 text-left">
                                <span class="flex h-4 w-4 shrink-0 items-center justify-center rounded-md border transition-colors"
                                    :class="isGroupSelected(group[1])
                                        ? 'border-accent-orange bg-accent-orange text-white'
                                        : isGroupPartial(group[1])
                                            ? 'border-accent-orange bg-accent-orange-soft text-accent-orange-strong'
                                            : 'border-gray-300 dark:border-[#3a3a3a]'"
                                    aria-hidden="true">
                                    <i v-if="isGroupSelected(group[1])" class="pi pi-check !text-3xs"></i>
                                    <i v-else-if="isGroupPartial(group[1])" class="pi pi-minus !text-3xs"></i>
                                </span>
                                <div class="flex min-w-0 flex-col">
                                    <span class="text-sm font-medium capitalize text-gray-900 dark:text-white">
                                        {{ group[0] }}
                                    </span>
                                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">
                                        {{ selectedInGroup(group[1]) }} de {{ group[1].length }} activos
                                    </span>
                                </div>
                            </div>
                        </AccordionHeader>

                        <AccordionContent>
                            <div
                                class="mb-1.5 flex items-center gap-2.5 rounded-2xl bg-gray-50 p-2.5 dark:bg-[#1a1a1a]">
                                <Checkbox :inputId="`group-${groupIndex}`" :modelValue="isGroupSelected(group[1])"
                                    :indeterminate="isGroupPartial(group[1])" :binary="true" :disabled="!canManage"
                                    @update:modelValue="toggleGroup(group[1])" />
                                <label :for="`group-${groupIndex}`"
                                    class="cursor-pointer text-sm font-medium text-gray-900 dark:text-white">
                                    Seleccionar todos los permisos del módulo
                                </label>
                            </div>

                            <div class="grid grid-cols-1 gap-1 sm:grid-cols-2">
                                <div v-for="permission in group[1]" :key="permission.id"
                                    class="group/item flex items-start gap-2.5 rounded-2xl border border-transparent p-2.5 transition-colors hover:border-gray-200 hover:bg-gray-50 dark:hover:border-[#3a3a3a] dark:hover:bg-[#1a1a1a]">
                                    <Checkbox :inputId="`permission-${permission.id}`"
                                        v-model="permissionsForm.permissions" :value="permission.id"
                                        :disabled="!canManage" class="mt-0.5" />

                                    <label :for="`permission-${permission.id}`" class="min-w-0 flex-1 cursor-pointer">
                                        <span class="block text-sm text-gray-900 dark:text-white">
                                            {{ permission.description }}
                                        </span>
                                        <span class="block font-mono text-xs text-gray-500 dark:text-gray-400">
                                            {{ permission.name }}
                                        </span>
                                    </label>

                                    <div v-if="isSuperAdmin" class="flex shrink-0 items-center gap-0.5">
                                        <Button type="button" icon="pi pi-pencil" severity="secondary" text rounded
                                            size="small" aria-label="Editar permiso" v-tooltip.top="'Editar permiso'"
                                            class="opacity-100 sm:opacity-0 sm:group-hover/item:opacity-100"
                                            @click.stop="openEditPermission(permission)" />
                                        <Button type="button" icon="pi pi-trash" severity="danger" text rounded
                                            size="small" aria-label="Eliminar permiso"
                                            v-tooltip.top="'Eliminar permiso'"
                                            class="opacity-100 sm:opacity-0 sm:group-hover/item:opacity-100"
                                            @click.stop="confirmDeletePermission(permission)" />
                                    </div>
                                </div>
                            </div>
                        </AccordionContent>
                    </AccordionPanel>
                </Accordion>

                <div v-else
                    class="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-gray-200 p-6 text-center dark:border-[#3a3a3a]">
                    <i class="pi pi-lock !text-3xl text-gray-400" aria-hidden="true"></i>
                    <p class="text-sm text-gray-500 dark:text-gray-400 m-0">
                        {{ selectedRole
                            ? 'Tu plan no tiene permisos disponibles para configurar.'
                            : 'Selecciona un rol para ver y editar sus permisos.' }}
                    </p>
                </div>

                <Message v-if="permissionsForm.errors.permissions" severity="error" variant="simple" size="small"
                    class="mt-2">
                    {{ permissionsForm.errors.permissions }}
                </Message>
            </FormSectionCard>
        </form>

        <RoleFormDialog v-model:visible="isRoleDialogVisible" />
        <PermissionFormDialog v-model:visible="isPermissionDialogVisible" :permission="permissionForEdit" />
    </AppLayout>
</template>

