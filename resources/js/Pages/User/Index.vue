<script setup>
import { ref, watch, computed } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useConfirm } from "primevue/useconfirm";
import { usePermissions } from '@/Composables';

const props = defineProps({
    users: Object,
    filters: Object,
    userLimit: Number,
    userUsage: Number,
});

const confirm = useConfirm();
const { hasPermission } = usePermissions();

// --- Lógica para verificar si se alcanzó el límite ---
const limitReached = computed(() => {
    if (props.userLimit === -1) return false;
    return props.userUsage >= props.userLimit;
});

// --- Búsqueda y orden (servidor) ---
const searchTerm = ref(props.filters?.search || '');

const MOBILE_SORT_OPTIONS = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Más antiguos', value: 'created_at:asc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Nombre (Z-A)', value: 'name:desc' },
    { label: 'Activos primero', value: 'is_active:desc' },
];

const sortField = ref(props.filters?.sortField || 'created_at');
const sortOrder = ref(props.filters?.sortOrder === 'asc' ? 'asc' : 'desc');

// Valor unificado para el selector de orden en móvil.
const sortValue = computed({
    get: () => `${sortField.value}:${sortOrder.value}`,
    set: (value) => {
        const [field, order] = value.split(':');
        sortField.value = field;
        sortOrder.value = order;
        fetchData({ page: 1 });
    },
});

const fetchData = (options = {}) => {
    const rawSortOrder = options.sortOrder ?? sortOrder.value;
    const normalizedSortOrder = rawSortOrder === 1 || rawSortOrder === 'asc' ? 'asc' : 'desc';

    router.get(route('users.index'), {
        page: options.page || 1,
        rows: options.rows || props.users.per_page,
        sortField: options.sortField ?? sortField.value,
        sortOrder: normalizedSortOrder,
        search: searchTerm.value,
    }, { preserveState: true, replace: true });
};

const onPage = (event) => fetchData({ page: event.page + 1, rows: event.rows ?? props.users.per_page });

const onSort = (event) => {
    sortField.value = event.sortField || 'created_at';
    sortOrder.value = event.sortOrder === 1 ? 'asc' : 'desc';
    fetchData({ page: 1 });
};

watch(searchTerm, () => fetchData({ page: 1 }));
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
            command: () => toggleUserStatus(selectedUserForMenu.value), visible: hasPermission('settings.users.change_status')
        },
        { separator: true },
        { label: 'Eliminar usuario', icon: 'pi pi-trash', class: 'text-red-500', disabled: isProtected, command: () => confirmDeleteUser(selectedUserForMenu.value), visible: hasPermission('settings.users.delete') },
    ];
});

const toggleMenu = (event, data) => {
    selectedUserForMenu.value = data;
    menu.value.toggle(event);
};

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
        }
    });
};

const toggleUserStatus = (user) => {
    router.patch(route('users.toggleStatus', user.id), {}, { preserveScroll: true });
};

const formatDate = (dateString) => {
    return new Date(dateString).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

// --- TESLA UI PASS-THROUGH (PT) CONFIGURATIONS ---
const menuPt = {
    root: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-2xl !p-2 !shadow-2xl' },
    content: { class: 'dark:hover:!bg-[#1a1a1a] !rounded-xl !transition-colors' },
    label: { class: 'text-sm font-medium text-gray-900 dark:!text-gray-200' },
    icon: { class: 'dark:!text-gray-400 !text-sm mr-3' }
};

const dataTablePt = {
    root: { class: 'border border-gray-100 dark:border-[#3a3a3a] rounded-2xl overflow-hidden' },
    headerRow: { class: 'bg-gray-50 dark:bg-[#1a1a1a]' },
    headerCell: { class: 'bg-transparent text-[10px] uppercase tracking-widest text-gray-500 font-bold py-4 px-4 border-b border-gray-100 dark:border-[#3a3a3a]' },
    bodyRow: { class: 'dark:bg-[#232323] hover:bg-gray-50 dark:hover:bg-[#1a1a1a] transition-colors text-sm text-gray-700 dark:text-gray-300 group' },
    bodyCell: { class: 'py-4 px-4 border-b border-gray-50 dark:border-[#2a2a2a]' },
    paginator: { root: { class: 'dark:bg-[#1a1a1a] border-t border-gray-100 dark:border-[#3a3a3a] p-3' } }
};

const inputPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-2 !text-sm w-full' }
};

const selectPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !py-2 !text-sm w-full' }
};

const tagPt = {
    root: { class: '!rounded-full !px-3 !py-1 !text-[10px] !uppercase !tracking-widest !font-bold' },
    icon: { class: '!text-[10px] !mr-1.5' }
};
</script>
<template>
    <Head title="Usuarios" />
    <AppLayout title="Usuarios">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4 md:space-y-6">

            <!-- Aviso de límite del plan -->
            <div v-if="limitReached"
                class="bg-orange-50 dark:bg-orange-900/10 border border-orange-200 dark:border-orange-800 rounded-2xl p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div class="flex items-center gap-3">
                    <i class="pi pi-exclamation-circle text-orange-500 !text-xl"></i>
                    <div>
                        <p class="font-bold text-sm text-orange-800 dark:text-orange-400 m-0">Límite de usuarios alcanzado</p>
                        <p class="text-xs text-orange-700 dark:text-orange-300/80 m-0 mt-0.5">Has alcanzado el límite de cuentas de usuario de tu plan actual.</p>
                    </div>
                </div>
                <Link :href="route('subscription.manage')" class="w-full sm:w-auto">
                    <Button label="Mejorar plan" size="small" severity="warning"
                        class="w-full sm:w-auto !rounded-xl !uppercase !tracking-widest !text-[10px] !font-bold" />
                </Link>
            </div>

            <div class="md:bg-white md:dark:bg-[#232323] md:p-6 lg:p-8 md:rounded-3xl md:border md:border-gray-100 md:dark:border-[#3a3a3a]">

                <!-- Encabezado -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h1 class="text-2xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">Usuarios</h1>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                            <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.8)] animate-pulse shrink-0"></span>
                            {{ users.total }} cuentas · Límite del plan: {{ userLimit === -1 ? 'ilimitado' : userLimit }}
                        </p>
                    </div>

                    <div class="w-full sm:w-auto" v-tooltip.bottom="limitReached ? `Límite de ${userLimit} usuarios alcanzado` : 'Crear nuevo usuario'">
                        <Link :href="route('users.create')" :class="{ 'pointer-events-none': limitReached }" class="block w-full sm:w-auto">
                            <Button v-if="hasPermission('settings.users.create')" label="Crear usuario" icon="pi pi-plus"
                                severity="warning" :disabled="limitReached"
                                class="w-full sm:w-auto !rounded-xl !text-xs !uppercase !tracking-wider" />
                        </Link>
                    </div>
                </div>

                <!-- Búsqueda y orden -->
                <div class="mt-4 md:mt-6 flex flex-col md:flex-row gap-3 items-center justify-between bg-gray-50 dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a]">
                    <div class="w-full md:w-1/2 lg:w-1/3">
                        <IconField iconPosition="left" class="w-full">
                            <InputIcon class="pi pi-search !text-sm text-gray-400 dark:text-gray-500"></InputIcon>
                            <InputText v-model="searchTerm" placeholder="Buscar por nombre o email..." :pt="inputPt" class="!pl-10" />
                        </IconField>
                    </div>
                    <Select v-model="sortValue" :options="MOBILE_SORT_OPTIONS" optionLabel="label" optionValue="value"
                        class="w-full md:hidden" :pt="selectPt" v-tooltip.top="'Ordenar usuarios'" />
                </div>
                <!-- Tarjetas (móvil) -->
                <div class="md:hidden mt-4 space-y-3">
                    <article v-for="user in users.data" :key="user.id"
                        class="rounded-2xl border border-gray-100 dark:border-[#2a2a2a] bg-white dark:bg-[#1a1a1a] p-4">

                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center shrink-0 border border-blue-100 dark:border-blue-900/30 text-blue-500 font-bold text-xs">
                                    {{ user.name.charAt(0).toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ user.name }}</p>
                                    <p class="text-[11px] font-mono text-gray-500 dark:text-gray-400 m-0 truncate">{{ user.email }}</p>
                                </div>
                            </div>
                            <Tag :value="user.is_active ? 'Activo' : 'Inactivo'"
                                :severity="user.is_active ? 'success' : 'secondary'" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                            <Tag :value="roleLabel(user)" :severity="isProtectedUser(user) ? 'success' : 'info'"
                                :icon="isProtectedUser(user) ? 'pi pi-shield' : undefined" :pt="tagPt" />
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-calendar !text-[10px]"></i>Registro: {{ formatDate(user.created_at) }}
                            </span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#2a2a2a] flex items-center justify-end gap-1">
                            <Button v-if="hasPermission('settings.users.edit')" icon="pi pi-pencil" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!text-primary-500" :disabled="isProtectedUser(user)"
                                v-tooltip.top="'Editar usuario'" @click="router.get(route('users.edit', user.id))" />
                            <Button v-if="hasPermission('settings.users.change_status')"
                                :icon="user.is_active ? 'pi pi-ban' : 'pi pi-check-circle'" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!text-amber-500" :disabled="isProtectedUser(user)"
                                v-tooltip.top="user.is_active ? 'Desactivar usuario' : 'Activar usuario'" @click="toggleUserStatus(user)" />
                            <Button v-if="hasPermission('settings.users.delete')" icon="pi pi-trash" text rounded size="small"
                                severity="danger" class="!w-8 !h-8" :disabled="isProtectedUser(user)"
                                v-tooltip.top="'Eliminar usuario'" @click="confirmDeleteUser(user)" />
                        </div>
                    </article>

                    <div v-if="users.data.length === 0"
                        class="rounded-2xl border border-dashed border-gray-200 dark:border-[#2a2a2a] bg-white dark:bg-[#1a1a1a] py-12 text-center">
                        <i class="pi pi-users !text-2xl text-gray-300 dark:text-gray-600"></i>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-3">Sin resultados</p>
                        <p class="text-xs text-gray-400 mt-1 px-6">{{ searchTerm ? 'Ningún usuario coincide con la búsqueda.' : 'No hay usuarios registrados en esta sucursal.' }}</p>
                    </div>

                    <Paginator v-if="users.data.length" :rows="users.per_page" :totalRecords="users.total"
                        :first="(users.current_page - 1) * users.per_page" class="mt-2"
                        :pt="{ root: { class: '!bg-transparent !border-0 !p-0' } }" @page="onPage" />
                </div>

                <!-- Tabla (escritorio) -->
                <div class="hidden md:block mt-4 md:mt-6">
                    <DataTable :value="users.data" lazy paginator
                        :totalRecords="users.total" :rows="users.per_page"
                        :rowsPerPageOptions="[20, 50, 100]" dataKey="id" @page="onPage" @sort="onSort"
                        removableSort
                        paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
                        currentPageReportTemplate="Mostrando {first} a {last} de {totalRecords} usuarios"
                        rowHover :pt="dataTablePt">

                        <Column field="name" header="Nombre" sortable>
                            <template #body="{ data }">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center shrink-0 border border-blue-100 dark:border-blue-900/30 text-blue-500 font-bold text-xs">
                                        {{ data.name.charAt(0).toUpperCase() }}
                                    </div>
                                    <span class="font-medium text-gray-900 dark:text-gray-100 m-0">{{ data.name }}</span>
                                </div>
                            </template>
                        </Column>

                        <Column field="email" header="Email" sortable>
                            <template #body="{ data }">
                                <span class="text-gray-600 dark:text-gray-400 font-mono">{{ data.email }}</span>
                            </template>
                        </Column>

                        <Column field="roles" header="Rol asignado">
                            <template #body="{ data }">
                                <Tag v-if="!isProtectedUser(data)" :value="data.roles[0].name" severity="info" :pt="tagPt" />
                                <Tag v-else value="Súper Admin" severity="success" icon="pi pi-shield" :pt="tagPt" />
                            </template>
                        </Column>

                        <Column field="is_active" header="Estatus" sortable>
                            <template #body="{ data }">
                                <div class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full"
                                        :class="data.is_active ? 'bg-green-500 shadow-[0_0_5px_rgba(34,197,94,0.5)]' : 'bg-gray-400 dark:bg-gray-600'"></span>
                                    <span class="text-[10px] uppercase tracking-widest font-bold"
                                        :class="data.is_active ? 'text-green-600 dark:text-green-400' : 'text-gray-500'">
                                        {{ data.is_active ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </div>
                            </template>
                        </Column>

                        <Column field="created_at" header="Registro" sortable>
                            <template #body="{ data }">
                                <span class="text-gray-500 dark:text-gray-400">{{ formatDate(data.created_at) }}</span>
                            </template>
                        </Column>

                        <Column headerStyle="width: 5rem; text-align: center">
                            <template #body="{ data }">
                                <Button @click.stop="toggleMenu($event, data)" icon="pi pi-ellipsis-v" text rounded
                                    class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors" aria-haspopup="true" aria-controls="overlay_menu" />
                            </template>
                        </Column>

                        <template #empty>
                            <div class="flex flex-col items-center justify-center text-center py-10">
                                <i class="pi pi-users !text-3xl text-gray-400 mb-3"></i>
                                <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                                <p class="text-xs text-gray-400 mt-1">No hay usuarios que coincidan con tu búsqueda.</p>
                            </div>
                        </template>
                    </DataTable>
                </div>

                <Menu ref="menu" id="overlay_menu" :model="menuItems" :popup="true" :pt="menuPt" />
            </div>
        </div>
    </AppLayout>
</template>