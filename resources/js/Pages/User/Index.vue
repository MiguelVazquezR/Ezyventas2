<script setup>
import { computed, ref } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, menuPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { useTableQuery } from '@/Composables/useTableQuery';

const props = defineProps({
    users: Object,
    filters: Object,
    userLimit: Number,
    userUsage: Number,
});

const confirm = useConfirm();
const { hasPermission } = usePermissions();

const limitReached = computed(() => {
    if (props.userLimit === -1) return false;
    return props.userUsage >= props.userLimit;
});

// --- LISTADO: búsqueda, orden y paginación (todo vive en la URL) ---
const {
    search,
    sortField,
    sortOrderNumber,
    sortValue,
    onSort,
    onPage,
} = useTableQuery({
    routeName: 'users.index',
    filters: props.filters,
    defaultSortField: 'created_at',
    defaultSortOrder: 'desc',
    rows: 20,
});

const sortOptions = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Más antiguos', value: 'created_at:asc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Nombre (Z-A)', value: 'name:desc' },
    { label: 'Activos primero', value: 'is_active:desc' },
];

// --- MENÚ DE ACCIONES ---
const menu = ref();
const selectedUserForMenu = ref(null);

const isProtectedUser = (user) => !user?.roles || user.roles.length === 0;
const roleLabel = (user) => (isProtectedUser(user) ? 'Súper Admin' : user.roles[0].name);

const menuItems = computed(() => {
    if (!selectedUserForMenu.value) return [];

    const isProtected = !selectedUserForMenu.value.roles || selectedUserForMenu.value.roles.length === 0;
    const isActive = selectedUserForMenu.value.is_active;

    return [
        { label: 'Editar usuario', icon: 'pi pi-pencil', disabled: isProtected, command: () => router.get(route('users.edit', selectedUserForMenu.value.id)), visible: hasPermission('settings.users.edit') },
        {
            label: isActive ? 'Desactivar usuario' : 'Activar usuario',
            icon: isActive ? 'pi pi-ban' : 'pi pi-check-circle',
            disabled: isProtected,
            command: () => toggleUserStatus(selectedUserForMenu.value), visible: hasPermission('settings.users.change_status'),
        },
        { separator: true },
        { label: 'Eliminar usuario', icon: 'pi pi-trash', class: 'text-red-500', disabled: isProtected, command: () => confirmDeleteUser(selectedUserForMenu.value), visible: hasPermission('settings.users.delete') },
    ];
});

const toggleMenu = (event, data) => {
    selectedUserForMenu.value = data;
    menu.value.toggle(event);
};

// --- ACCIONES ---
const confirmDeleteUser = (user) => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar al usuario "${user.name}"? Esta acción no se puede deshacer.`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('users.destroy', user.id), { preserveScroll: true });
        },
    });
};

const toggleUserStatus = (user) => {
    router.patch(route('users.toggleStatus', user.id), {}, { preserveScroll: true });
};

// --- HELPERS DE FORMATO ---
const formatDate = (dateString) => new Date(dateString).toLocaleDateString('es-MX', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
});

const statusDotClass = (isActive) => (isActive
    ? 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]'
    : 'bg-gray-400');
</script>
<template>
    <AppLayout title="Usuarios">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Usuarios">
                <template #actions>
                    <span v-tooltip.bottom="limitReached ? `Límite de ${userLimit} usuarios alcanzado` : 'Crear nuevo usuario'"
                        class="flex-grow md:flex-none">
                        <Link :href="route('users.create')" :class="{ 'pointer-events-none': limitReached }" class="block">
                            <Button
                                v-if="hasPermission('settings.users.create')"
                                label="Crear usuario"
                                icon="pi pi-plus"
                                severity="warning"
                                :disabled="limitReached"
                                class="w-full md:w-auto"
                            />
                        </Link>
                    </span>
                </template>
            </PageHeader>

            <!-- Aviso de límite del plan -->
            <div v-if="limitReached" class="bg-accent-orange-soft border border-gray-200 dark:border-[#3a3a3a] rounded-border p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div class="flex items-center gap-3">
                    <i class="pi pi-exclamation-circle text-accent-orange-strong !text-xl"></i>
                    <div>
                        <p class="font-bold text-sm text-gray-900 dark:text-white m-0">Límite de usuarios alcanzado</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400 m-0 mt-0.5">Has alcanzado el límite de cuentas de usuario de tu plan actual.</p>
                    </div>
                </div>
                <Link :href="route('subscription.manage')" class="w-full sm:w-auto">
                    <Button label="Mejorar plan" size="small" severity="warning" class="w-full sm:w-auto" />
                </Link>
            </div>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por nombre o email..."
                :sort-options="sortOptions"
                :sort-value="sortValue"
                @update:sort-value="sortValue = $event"
                :show-filters="false"
            />
            <!-- Tabla de usuarios (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="users.data"
                    lazy
                    paginator
                    :totalRecords="users.total"
                    :rows="users.per_page"
                    :rowsPerPageOptions="[20, 50, 100]"
                    :sortField="sortField"
                    :sortOrder="sortOrderNumber"
                    dataKey="id"
                    removableSort
                    rowHover
                    tableStyle="min-width: 56rem"
                    paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                    currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} usuarios"
                    :pt="dataTablePt"
                    @page="onPage"
                    @sort="onSort"
                >
                    <Column field="name" header="Nombre" sortable style="min-width: 16rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-8 h-8 shrink-0 rounded-full bg-accent-blue-soft text-accent-blue-strong flex items-center justify-center font-bold text-xs">
                                    {{ data.name.charAt(0).toUpperCase() }}
                                </div>
                                <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.name }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column field="email" header="Email" sortable style="min-width: 15rem">
                        <template #body="{ data }">
                            <span class="font-mono text-xs text-gray-600 dark:text-gray-400 truncate">{{ data.email }}</span>
                        </template>
                    </Column>

                    <Column field="roles" header="Rol asignado" style="min-width: 11rem">
                        <template #body="{ data }">
                            <Tag v-if="!isProtectedUser(data)" :value="data.roles[0].name" severity="info" :pt="tagPt" />
                            <Tag v-else value="Súper Admin" severity="success" icon="pi pi-shield" :pt="tagPt" />
                        </template>
                    </Column>

                    <Column field="is_active" header="Estatus" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0" :class="statusDotClass(data.is_active)"></span>
                                <span class="text-2xs uppercase tracking-widest font-bold" :class="data.is_active ? 'text-accent-green-strong' : 'text-gray-500'">
                                    {{ data.is_active ? 'Activo' : 'Inactivo' }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="created_at" header="Registro" sortable style="min-width: 9rem">
                        <template #body="{ data }">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ formatDate(data.created_at) }}</span>
                        </template>
                    </Column>

                    <Column headerStyle="width: 5rem; text-align: center">
                        <template #body="{ data }">
                            <Button
                                icon="pi pi-ellipsis-v"
                                text
                                rounded
                                class="!w-8 !h-8"
                                aria-haspopup="true"
                                aria-controls="user-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-users" message="No hay usuarios que coincidan con la búsqueda actual.">
                            <template #actions>
                                <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                    icon="pi pi-filter-slash" @click="search = ''" />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>
            <!-- Tarjetas de usuarios (móvil) -->
            <TableCardList
                :items="users.data"
                :paginator="users"
                empty-icon="pi pi-users"
                empty-message="No hay usuarios que coincidan con la búsqueda actual."
                @page="onPage"
            >
                <template #item="{ item: user }">
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 shrink-0 rounded-full bg-accent-blue-soft text-accent-blue-strong flex items-center justify-center font-bold text-xs">
                                    {{ user.name.charAt(0).toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ user.name }}</p>
                                    <p class="text-xs font-mono text-gray-500 dark:text-gray-400 m-0 truncate">{{ user.email }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="w-1.5 h-1.5 rounded-full animate-pulse" :class="statusDotClass(user.is_active)"></span>
                                <Tag :value="user.is_active ? 'Activo' : 'Inactivo'"
                                    :severity="user.is_active ? 'success' : 'secondary'" :pt="tagPt" />
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                            <Tag :value="roleLabel(user)" :severity="isProtectedUser(user) ? 'success' : 'info'"
                                :icon="isProtectedUser(user) ? 'pi pi-shield' : undefined" :pt="tagPt" />
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-calendar !text-2xs"></i>Registro: {{ formatDate(user.created_at) }}
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1">
                            <Button v-if="hasPermission('settings.users.edit')" icon="pi pi-pencil" text rounded
                                class="!w-9 !h-9" :disabled="isProtectedUser(user)"
                                v-tooltip.top="'Editar usuario'" @click="router.get(route('users.edit', user.id))" />
                            <Button v-if="hasPermission('settings.users.change_status')"
                                :icon="user.is_active ? 'pi pi-ban' : 'pi pi-check-circle'" text rounded
                                class="!w-9 !h-9" :disabled="isProtectedUser(user)"
                                v-tooltip.top="user.is_active ? 'Desactivar usuario' : 'Activar usuario'"
                                @click="toggleUserStatus(user)" />
                            <Button v-if="hasPermission('settings.users.delete')" icon="pi pi-trash" text rounded
                                severity="danger" class="!w-9 !h-9" :disabled="isProtectedUser(user)"
                                v-tooltip.top="'Eliminar usuario'" @click="confirmDeleteUser(user)" />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-users" message="No hay usuarios que coincidan con la búsqueda actual.">
                        <template #actions>
                            <Button label="Limpiar filtros" severity="secondary" outlined size="small"
                                icon="pi pi-filter-slash" @click="search = ''" />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="menu" id="user-overlay-menu" :model="menuItems" :popup="true" :pt="menuPt" />
        </div>
    </AppLayout>
</template>
