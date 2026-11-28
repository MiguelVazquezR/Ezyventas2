<script setup>
import { ref, computed } from 'vue';
import { useLayout } from '@/Layouts/composables/layout';
import { Link, router, usePage } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { usePermissions } from '@/Composables';

// Importamos los nuevos submódulos
import TopbarReleaseNotes from './Partials/Topbar/TopbarReleaseNotes.vue';
import TopbarNotifications from './Partials/Topbar/TopbarNotifications.vue';
import TopbarReferrals from './Partials/Topbar/TopbarReferrals.vue';
import SupportModal from './Partials/Topbar/SupportModal.vue';

const { toggleMenu: toggleSidebar, toggleDarkMode, isDarkTheme } = useLayout();
const page = usePage();
const { hasPermission } = usePermissions();

const user = computed(() => page.props.auth.user);
const isOwner = computed(() => page.props.auth.is_subscription_owner);
const subscription = computed(() => page.props.auth.subscription);
const currentBranch = computed(() => page.props.auth.current_branch);
const availableBranches = computed(() => page.props.auth.available_branches);

const userMenu = ref();
const branchMenu = ref();
const mobileUserMenuVisible = ref(false);
const showBranchSelector = ref(false);
const supportModalVisible = ref(false);

// Desktop dropdown keeps every entry, including the profile shortcut.
const userMenuItems = computed(() => {
    const items = [
        { label: 'Perfil', icon: 'pi pi-user', mobile: false, command: () => router.get(route('profile.show')) },
    ];
    if (isOwner.value) {
        items.push({
            label: 'Suscripción',
            icon: 'pi pi-star',
            description: 'Plan, pagos y facturación',
            mobile: true,
            command: () => router.get(route('subscription.show')),
        });
    }
    items.push(
        {
            label: 'Soporte',
            icon: 'pi pi-headphones',
            description: 'Reporta un problema o solicita ayuda',
            mobile: true,
            command: () => { supportModalVisible.value = true; },
        },
        {
            label: 'Centro de ayuda',
            icon: 'pi pi-book',
            description: 'Guías y videotutoriales',
            mobile: true,
            command: () => router.get(route('help-center.index')),
        },
        {
            label: 'Cerrar sesión',
            icon: 'pi pi-sign-out',
            description: 'Salir de este dispositivo',
            mobile: true,
            danger: true,
            command: () => router.post(route('logout')),
        },
    );
    return items;
});

// The mobile drawer hides "Perfil": it is replaced by the pencil button in the
// profile header so account actions stay close to the top.
const mobileAccountItems = computed(() => userMenuItems.value.filter(item => item.mobile !== false));

const canSwitchBranch = computed(() => {
    return Boolean(availableBranches.value)
        && (availableBranches.value.length > 1 || user.value.id === 1)
        && hasPermission('system.branches.switch');
});

const openMobileUserMenu = () => {
    showBranchSelector.value = false;
    mobileUserMenuVisible.value = true;
};

const goToProfile = () => {
    mobileUserMenuVisible.value = false;
    router.get(route('profile.show'));
};

const handleMobileAction = (item) => {
    item.command();
    mobileUserMenuVisible.value = false;
};

const handleMobileBranch = (item) => {
    item.command();
    showBranchSelector.value = false;
    mobileUserMenuVisible.value = false;
};

const branchMenuItems = computed(() => {
    if (user.value.id === 1) {
        return availableBranches.value.map(group => ({
            label: group.subscription_name,
            items: group.branches.map(branch => ({
                label: branch.name,
                icon: branch.id === currentBranch.value.id ? 'pi pi-check-circle !text-green-500' : 'pi pi-building',
                command: () => {
                    if (branch.id !== currentBranch.value.id) router.put(route('branch.switch', branch.id));
                }
            }))
        }));
    }

    return availableBranches.value
        .filter(branch => branch.id !== currentBranch.value.id)
        .map(branch => ({
            label: branch.name,
            icon: 'pi pi-building',
            command: () => {
                router.put(route('branch.switch', branch.id));
            }
        }));
});

const toggleUserMenu = (event) => userMenu.value.toggle(event);
const toggleBranchMenu = (event) => branchMenu.value.toggle(event);

// --- TESLA UI PASS-THROUGH (PT) ---
const menuPt = {
    root: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-3xl !p-2 !shadow-2xl mt-2' },
    content: { class: 'dark:hover:!bg-[#1a1a1a] !rounded-2xl !transition-colors' },
    label: { class: 'text-sm font-medium text-gray-900 dark:!text-gray-200' },
    icon: { class: 'dark:!text-gray-400 !text-sm mr-3' },
    submenuHeader: { class: 'text-[10px] uppercase tracking-widest font-bold text-gray-500 bg-transparent m-0 px-3 py-2' }
};

const drawerPt = {
    root: { class: 'dark:!bg-[#232323] !border-l-gray-100 dark:!border-l-[#3a3a3a]' },
    header: { class: 'dark:bg-[#232323] border-b border-gray-100 dark:border-[#3a3a3a] px-4 py-4' },
    title: { class: 'text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0' },
    content: { class: 'dark:bg-[#232323] p-0 custom-scrollbar' },
    closeButton: { class: 'hover:bg-gray-100 dark:hover:bg-[#1a1a1a] transition-colors rounded-full w-8 h-8 flex items-center justify-center' },
    closeButtonIcon: { class: 'dark:text-gray-400 !text-sm' },
    mask: { class: 'backdrop-blur-sm bg-gray-900/40 dark:bg-black/60' }
};
</script>

<template>
    <div class="layout-topbar">
        <div class="layout-topbar-logo-container">
            <button class="layout-menu-button layout-topbar-action !w-10 !h-10 !rounded-full hover:!bg-gray-100 dark:hover:!bg-[#1a1a1a] !transition-colors" @click="toggleSidebar">
                <i class="pi pi-bars !text-lg dark:!text-gray-300"></i>
            </button>
            <Link href="/" class="layout-topbar-logo">
                <ApplicationLogo class="h-14" />
            </Link>
        </div>

        <div class="layout-topbar-actions flex items-center gap-2">
            <!-- Selector de Sucursales (Escritorio) -->
            <div v-if="canSwitchBranch"
                class="hidden lg:block">
                <button @click="toggleBranchMenu"
                    class="flex items-center gap-3 p-1.5 pr-4 rounded-full bg-white dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] hover:border-gray-300 dark:hover:border-gray-600 transition-all group">
                    <div class="w-8 h-8 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center flex-shrink-0 border border-blue-100 dark:border-blue-900/30 group-hover:bg-blue-100 dark:group-hover:bg-blue-900/40 transition-colors">
                        <i v-if="user.id === 1" class="pi pi-shield text-blue-500 !text-xs" v-tooltip.bottom="'Modo soporte'"></i>
                        <i v-else class="pi pi-building text-blue-500 !text-xs"></i>
                    </div>
                    <div class="text-left hidden xl:block">
                        <p class="text-xs font-medium text-gray-900 dark:text-white m-0 tracking-tight leading-tight">{{ subscription.commercial_name }}</p>
                        <p class="text-[9px] uppercase tracking-widest font-bold text-gray-500 m-0">{{ currentBranch.name }}</p>
                    </div>
                    <i class="pi pi-chevron-down !text-[10px] text-gray-400 ml-2 hidden xl:block"></i>
                </button>
                <Menu ref="branchMenu" :model="branchMenuItems" :popup="true" class="max-h-96 overflow-y-auto custom-scrollbar" :pt="menuPt" />
            </div>
            
            <div v-else class="hidden lg:flex items-center gap-3 p-1.5 pr-4 rounded-full bg-white dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a]">
                <div class="w-8 h-8 rounded-full bg-gray-50 dark:bg-[#232323] flex items-center justify-center flex-shrink-0 border border-gray-100 dark:border-[#3a3a3a]">
                    <i class="pi pi-building text-gray-500 !text-xs"></i>
                </div>
                <div class="text-left hidden xl:block">
                    <p class="text-xs font-medium text-gray-900 dark:text-white m-0 tracking-tight leading-tight">{{ subscription.commercial_name }}</p>
                    <p class="text-[9px] uppercase tracking-widest font-bold text-gray-500 m-0">{{ currentBranch.name }}</p>
                </div>
            </div>

            <!-- Divisor vertical sutil -->
            <div class="hidden lg:block w-px h-6 bg-gray-200 dark:bg-[#3a3a3a] mx-1"></div>

            <!-- COMPONENTES MODULARES AISLADOS -->
            <TopbarReleaseNotes />
            <TopbarNotifications />
            <TopbarReferrals v-if="isOwner" />

            <!-- Menú Usuario (Mobile) -->
            <button type="button" class="relative flex items-center justify-center w-10 h-10 rounded-full hover:bg-gray-100 dark:hover:bg-[#1a1a1a] transition-colors lg:hidden" @click="openMobileUserMenu">
                <i class="pi pi-user !text-lg text-gray-400"></i>
            </button>

            <!-- Menú Usuario (Desktop) -->
            <div class="hidden lg:block ml-1">
                <button @click="toggleUserMenu"
                    class="flex items-center justify-center w-10 h-10 rounded-full overflow-hidden ring-1 ring-gray-200 dark:ring-[#3a3a3a] hover:ring-primary-500 dark:hover:ring-primary-500 transition-all focus:outline-none focus:ring-2 focus:ring-primary-500/50"
                    v-tooltip.bottom="user.name">
                    <img class="w-full h-full object-cover" :src="user.profile_photo_url" :alt="user.name">
                </button>
                <Menu ref="userMenu" :model="userMenuItems" :popup="true" :pt="menuPt">
                    <template #start>
                        <div class="flex items-center gap-3 px-3 py-3 mb-1 border-b border-gray-100 dark:border-[#3a3a3a]">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white m-0 tracking-tight truncate">{{ user.name }}</p>
                                <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 truncate">{{ user.email }}</p>
                            </div>
                        </div>
                    </template>
                </Menu>
            </div>
        </div>
    </div>

    <!-- Menú Lateral Móvil (Drawer) Estilo Tesla UI -->
    <Drawer v-model:visible="mobileUserMenuVisible" position="right" class="w-full sm:!w-[26rem]" :pt="drawerPt">

        <template #header>
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-primary-500/10 flex items-center justify-center flex-shrink-0">
                    <i class="pi pi-user text-primary-500 !text-sm"></i>
                </div>
                <div>
                    <h2 class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">Cuenta</h2>
                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Perfil y preferencias</p>
                </div>
            </div>
        </template>

        <!-- 1. Perfil del usuario -->
        <section class="px-4 py-5 border-b border-gray-100 dark:border-[#3a3a3a]">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h3 class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Perfil</h3>
                <span class="text-[10px] text-gray-400 dark:text-gray-500">Toca el lápiz para editar</span>
            </div>

            <div class="flex items-center gap-3 p-3.5 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] bg-gray-50/50 dark:bg-[#1a1a1a]/50">
                <img class="w-12 h-12 rounded-full object-cover flex-shrink-0 border-2 border-white dark:border-[#232323] shadow-sm"
                    :src="user.profile_photo_url" :alt="user.name">

                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <p class="text-sm font-medium text-gray-900 dark:text-white tracking-tight m-0 leading-tight break-words">{{ user.name }}</p>
                        <span v-if="user.id === 1" class="bg-blue-50 dark:bg-blue-900/20 px-2 py-0.5 rounded-full border border-blue-100 dark:border-blue-900/30 text-[9px] font-bold text-blue-500 uppercase tracking-widest">Super admin</span>
                    </div>
                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-1 break-all leading-snug">{{ user.email }}</p>
                </div>

                <Button icon="pi pi-pencil" rounded text severity="secondary" size="small"
                    aria-label="Editar perfil" v-tooltip.left="'Editar perfil'" @click="goToProfile"
                    class="!w-9 !h-9 !flex-shrink-0"
                    :pt="{ root: { class: '!bg-white dark:!bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] hover:!bg-gray-100 dark:hover:!bg-[#2f2f2f]' } }" />
            </div>
        </section>

        <!-- 2. Mi cuenta: accesos rápidos siempre a la vista -->
        <section class="px-4 py-5 border-b border-gray-100 dark:border-[#3a3a3a]">
            <h3 class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Mi cuenta</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1 mb-3">Administra tu plan, recibe ayuda y gestiona tu sesión.</p>

            <div class="flex flex-col gap-1">
                <template v-for="item in mobileAccountItems" :key="item.label">
                    <div v-if="item.danger" class="my-1 border-t border-gray-100 dark:border-[#3a3a3a]"></div>
                    <button type="button" @click="handleMobileAction(item)"
                        class="w-full flex items-center gap-3 p-3 rounded-2xl transition-colors text-left group border border-transparent"
                        :class="item.danger
                            ? 'hover:bg-red-50 dark:hover:bg-red-900/10 hover:border-red-100 dark:hover:border-red-900/30'
                            : 'hover:bg-gray-50 dark:hover:bg-[#1a1a1a] hover:border-gray-100 dark:hover:border-[#3a3a3a]'">
                        <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 transition-colors border"
                            :class="item.danger
                                ? 'bg-red-50 dark:bg-red-900/20 border-red-100 dark:border-red-900/30'
                                : 'bg-gray-100 dark:bg-[#232323] border-transparent group-hover:bg-white dark:group-hover:bg-[#1a1a1a] group-hover:border-gray-200 dark:group-hover:border-[#3a3a3a]'">
                            <i :class="[item.icon, item.danger
                                ? 'text-red-500'
                                : 'text-gray-500 dark:text-gray-400 group-hover:text-gray-700 dark:group-hover:text-gray-200']"
                                class="!text-sm"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium m-0 truncate"
                                :class="item.danger ? 'text-red-500' : 'text-gray-700 dark:text-gray-300 group-hover:text-gray-900 dark:group-hover:text-white'">{{ item.label }}</p>
                            <p v-if="item.description" class="text-[11px] text-gray-500 dark:text-gray-400 m-0 mt-0.5 leading-snug">{{ item.description }}</p>
                        </div>
                        <i class="pi pi-chevron-right !text-[10px] flex-shrink-0"
                            :class="item.danger ? 'text-red-300' : 'text-gray-300 dark:text-gray-600'"></i>
                    </button>
                </template>
            </div>
        </section>

        <!-- 3. Sucursal: contexto de operación (plegado por defecto) -->
        <section class="px-4 py-5">
            <h3 class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sucursal</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1 mb-3">Estás operando desde esta sucursal.</p>

            <div class="p-3.5 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center flex-shrink-0 border border-blue-100 dark:border-blue-900/30">
                        <i class="pi pi-building !text-sm text-blue-500"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-900 dark:text-white m-0 tracking-tight leading-tight break-words">{{ currentBranch.name }}</p>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-0.5 leading-snug break-words">{{ subscription.commercial_name }}</p>
                    </div>
                    <Button v-if="canSwitchBranch"
                        :label="showBranchSelector ? 'Ocultar' : 'Cambiar'"
                        :icon="showBranchSelector ? 'pi pi-chevron-up' : 'pi pi-arrow-right-arrow-left'"
                        text severity="secondary" size="small"
                        class="!rounded-full !text-[10px] !uppercase !tracking-widest !font-bold !px-2.5 !py-1.5 !flex-shrink-0"
                        @click="showBranchSelector = !showBranchSelector" />
                </div>

                <div v-if="showBranchSelector"
                    class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex flex-col gap-1 max-h-[45vh] overflow-y-auto custom-scrollbar">
                    <template v-for="(item, index) in branchMenuItems" :key="index">
                        <div v-if="item.items">
                            <p class="text-[9px] uppercase tracking-widest font-bold text-gray-400 dark:text-gray-600 m-0 mb-1 px-2">{{ item.label }}</p>
                            <button v-for="subItem in item.items" :key="subItem.label"
                                type="button" @click="handleMobileBranch(subItem)"
                                class="w-full flex items-center gap-2 p-2.5 rounded-xl transition-colors text-left"
                                :class="subItem.label === currentBranch.name
                                    ? 'bg-blue-50 dark:bg-blue-900/20'
                                    : 'hover:bg-white dark:hover:bg-[#232323]'">
                                <i class="pi !text-xs flex-shrink-0"
                                    :class="subItem.label === currentBranch.name ? 'pi-check-circle text-blue-500' : 'pi-building text-gray-400'"></i>
                                <span class="flex-1 min-w-0 text-sm font-medium leading-snug break-words"
                                    :class="subItem.label === currentBranch.name ? 'text-blue-700 dark:text-blue-400' : 'text-gray-700 dark:text-gray-300'">{{ subItem.label }}</span>
                                <span v-if="subItem.label === currentBranch.name"
                                    class="text-[9px] uppercase tracking-widest font-bold text-blue-500 ml-auto flex-shrink-0">Actual</span>
                            </button>
                        </div>
                        <button v-else type="button" @click="handleMobileBranch(item)"
                            class="w-full flex items-center gap-2 p-2.5 rounded-xl hover:bg-white dark:hover:bg-[#232323] transition-colors text-left">
                            <i class="pi pi-building !text-xs text-gray-400 flex-shrink-0"></i>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300 leading-snug break-words">{{ item.label }}</span>
                        </button>
                    </template>
                </div>
            </div>
        </section>

    </Drawer>

    <!-- Modal de Soporte -->
    <SupportModal v-model:visible="supportModalVisible" />
</template>