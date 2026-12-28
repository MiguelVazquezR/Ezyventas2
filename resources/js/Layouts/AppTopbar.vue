<script setup>
import { ref, computed } from 'vue';
import { useLayout } from '@/Layouts/composables/layout';
import { router, usePage } from '@inertiajs/vue3';
import { usePermissions } from '@/Composables';
import { useAiAssistant } from '@/Composables/useAiAssistant';

// The topbar is now limited to the urgent actions: alerts and profile.
import TopbarNotifications from './Partials/Topbar/TopbarNotifications.vue';
import TopbarDemoMode from './Partials/Topbar/TopbarDemoMode.vue';
import SupportModal from './Partials/Topbar/SupportModal.vue';

const { isDarkTheme, setDarkMode, layoutState, toggleMenu } = useLayout();
const page = usePage();
const { hasPermission } = usePermissions();
const { open: openAiAssistant } = useAiAssistant();

// PrimeVue ToggleSwitch needs a writable model, so the layout store is proxied.
const darkModeEnabled = computed({
    get: () => isDarkTheme.value,
    set: (value) => setDarkMode(value),
});

// The sidebar toggle lives in the topbar on desktop; tablet and mobile keep it
// in the fixed bottom bar, so this button is hidden below the lg breakpoint.
const isSidebarVisible = computed(() => !layoutState.staticMenuDesktopInactive);

const sidebarToggleLabel = computed(() => (isSidebarVisible.value
    ? 'Ocultar menú lateral'
    : 'Mostrar menú lateral'));

const user = computed(() => page.props.auth.user);

const isOwner = computed(() => page.props.auth.is_subscription_owner);
const subscription = computed(() => page.props.auth.subscription);
const currentBranch = computed(() => page.props.auth.current_branch);
const availableBranches = computed(() => page.props.auth.available_branches);

const userMenu = ref();
const branchMenu = ref();
const mobileUserMenuVisible = ref(false);
const supportModalVisible = ref(false);
const searchQuery = ref('');
// Controlled accordion: collapsed by default. The panel header already shows the
// operating branch, so the drawer opens compact.
const expandedBranchSection = ref([]);

// ── Account links: the desktop dropdown and the profile drawer read from here ──
const accountLinks = computed(() => {
    const links = [];

    if (isOwner.value) {
        links.push({
            label: 'Suscripción',
            description: 'Plan, pagos y facturación',
            icon: 'pi pi-credit-card',
            run: () => router.get(route('subscription.show')),
        });
    }

    links.push(
        {
            label: 'Soporte técnico',
            description: 'Reporta un problema o solicita ayuda',
            icon: 'pi pi-headphones',
            run: () => { supportModalVisible.value = true; },
        },
        {
            label: 'Centro de ayuda',
            description: 'Guías y videotutoriales',
            icon: 'pi pi-book',
            run: () => router.get(route('help-center.index')),
        },
    );

    return links;
});

// Desktop dropdown: compact version of the same entries the drawer lists.
const userMenuItems = computed(() => [
    { label: 'Perfil', icon: 'pi pi-user', command: () => router.get(route('profile.show')) },
    // The full theme switch lives in the profile drawer; this entry keeps the
    // desktop dropdown in sync with it.
    {
        label: 'Cambiar de tema',
        icon: isDarkTheme.value ? 'pi pi-sun' : 'pi pi-moon',
        command: () => setDarkMode(!isDarkTheme.value),
    },
    ...accountLinks.value.map(link => ({ label: link.label, icon: link.icon, command: link.run })),
    { label: 'Cerrar sesión', icon: 'pi pi-sign-out', command: () => router.post(route('logout')) },
]);

const userInitials = computed(() => {
    const words = String(user.value?.name ?? '').trim().split(/\s+/).filter(Boolean);
    const initials = words.slice(0, 2).map(word => word.charAt(0)).join('');

    return initials.toUpperCase() || 'EZ';
});

// Jetstream always returns a fallback URL, so the stored path tells us whether
// the user actually uploaded a photo.
const hasProfilePhoto = computed(() => Boolean(user.value?.profile_photo_path));

const userRoleLabel = computed(() => {
    if (user.value?.id === 1) return 'Super admin';
    if (isOwner.value) return 'Propietario';

    return user.value?.roles?.[0]?.name ?? 'Usuario';
});

// ── Branches: owners get one group per company, members a flat list ──
const activeCompanyName = computed(() => subscription.value?.commercial_name || 'Mi empresa');

const branchGroups = computed(() => {
    const groups = availableBranches.value ?? [];
    if (groups.length === 0) return [];

    if (Array.isArray(groups[0].branches)) {
        return groups.map(group => ({
            company: group.subscription_name,
            branches: group.branches.map(branch => ({ id: branch.id, name: branch.name })),
        }));
    }

    return [{
        company: activeCompanyName.value,
        branches: groups.map(branch => ({ id: branch.id, name: branch.name })),
    }];
});

const totalBranches = computed(() => branchGroups.value.reduce((total, group) => total + group.branches.length, 0));

const totalBranchesLabel = computed(() => (totalBranches.value === 1
    ? '1 disponible'
    : `${totalBranches.value} disponibles`));

const emptyBranchMessage = computed(() => (branchGroups.value.length === 0
    ? 'No hay sucursales disponibles.'
    : 'No encontramos sucursales con ese nombre.'));

const filteredBranchGroups = computed(() => {
    const term = searchQuery.value.trim().toLowerCase();
    if (term === '') return branchGroups.value;

    return branchGroups.value
        .map(group => ({
            company: group.company,
            branches: group.branches.filter(branch => branch.name.toLowerCase().includes(term)
                || group.company.toLowerCase().includes(term)),
        }))
        .filter(group => group.branches.length > 0);
});

const isCurrentBranch = (branch) => branch.id === currentBranch.value?.id;

const canSwitchBranch = computed(() => {
    return Boolean(availableBranches.value)
        && (availableBranches.value.length > 1 || user.value.id === 1)
        && hasPermission('system.branches.switch');
});

const openMobileUserMenu = () => {
    searchQuery.value = '';
    // The branch list always starts collapsed, which keeps the drawer compact.
    expandedBranchSection.value = [];
    mobileUserMenuVisible.value = true;
};

const goToProfile = () => {
    mobileUserMenuVisible.value = false;
    router.get(route('profile.show'));
};

const handleAccountAction = (link) => {
    mobileUserMenuVisible.value = false;
    link.run();
};

const switchBranch = (branch) => {
    if (isCurrentBranch(branch)) return;

    mobileUserMenuVisible.value = false;
    router.put(route('branch.switch', branch.id));
};

const logout = () => {
    mobileUserMenuVisible.value = false;
    router.post(route('logout'));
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
    root: { class: '!p-2 mt-2' },
    content: { class: '!transition-colors' },
    label: { class: 'text-sm font-medium' },
    icon: { class: '!text-sm mr-3' },
    submenuHeader: { class: 'text-2xs uppercase tracking-widest font-bold m-0 px-3 py-2' }
};

const drawerPt = {
    header: { class: 'px-4 py-4 border-b border-gray-200 dark:border-[#3a3a3a]' },
    title: { class: 'text-base font-bold tracking-tight m-0' },
    content: { class: 'p-0 flex-1 overflow-y-auto custom-scrollbar' },
    footer: { class: 'px-4 py-4 border-t border-gray-200 dark:border-[#3a3a3a]' },
    closeButton: { class: 'transition-colors w-8 h-8 flex items-center justify-center' },
    closeButtonIcon: { class: '!text-sm' },
    mask: { class: 'backdrop-blur-sm' }
};
</script>

<template>
    <div class="layout-topbar" data-tour="topbar">
        <!-- Menú lateral (escritorio): en tablet y móvil el acceso vive en la barra inferior -->
        <button type="button"
            class="hidden lg:inline-flex items-center justify-center w-10 h-10 shrink-0 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#1a1a1a] text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white hover:bg-gray-50 dark:hover:bg-[#232323] hover:border-gray-300 dark:hover:border-[#4a4a4a] transition-colors"
            :aria-label="sidebarToggleLabel"
            :aria-expanded="isSidebarVisible"
            v-tooltip.bottom="sidebarToggleLabel"
            @click="toggleMenu">
            <i class="pi pi-bars !text-base" aria-hidden="true"></i>
        </button>

        <!-- Agente de IA: campo de acceso centrado, abre el drawer (Ctrl + K) -->
        <div class="flex-1 min-w-0 mr-1 lg:absolute lg:left-1/2 lg:-translate-x-1/2 lg:w-[26rem] lg:mr-0">
            <button type="button"
                class="group flex w-full items-center gap-2.5 h-10 pl-1.5 pr-2.5 rounded-full border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] hover:bg-white dark:hover:bg-[#232323] hover:border-accent-orange dark:hover:border-accent-orange transition-colors"
                aria-label="Pregunta a tu agente de IA"
                aria-keyshortcuts="Control+K Meta+K"
                v-tooltip.bottom="'Abrir el asistente (Ctrl + K)'"
                @click="openAiAssistant">
                <span class="flex items-center justify-center w-7 h-7 shrink-0 rounded-full bg-white shadow-sm ring-1 ring-gray-200">
                    <i class="pi pi-sparkles !text-xs text-accent-orange" aria-hidden="true"></i>
                </span>

                <span class="flex-1 min-w-0 truncate text-left text-xs sm:text-sm text-gray-500 dark:text-gray-400">
                    Pregunta a tu agente de IA
                </span>

                <span class="hidden sm:inline-flex items-center gap-1 shrink-0" aria-hidden="true">
                    <kbd class="px-1.5 py-0.5 rounded-md border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#232323] font-sans text-3xs font-semibold text-gray-500 dark:text-gray-400">Ctrl</kbd>
                    <span class="text-3xs text-gray-400 dark:text-gray-500">+</span>
                    <kbd class="px-1.5 py-0.5 rounded-md border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#232323] font-sans text-3xs font-semibold text-gray-500 dark:text-gray-400">K</kbd>
                </span>
            </button>
        </div>

        <div class="layout-topbar-actions flex items-center gap-2">
            <!-- Selector de Sucursales (Escritorio) -->
            <div v-if="canSwitchBranch"
                class="hidden lg:block">
                <button @click="toggleBranchMenu"
                    class="flex items-center gap-3 p-1.5 pr-4 rounded-full bg-white dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] hover:border-gray-300 dark:hover:border-gray-600 transition-all group">
                    <div class="w-8 h-8 rounded-full bg-blue-50 dark:bg-blue-900/20 flex items-center justify-center flex-shrink-0 overflow-hidden border border-blue-100 dark:border-blue-900/30 group-hover:bg-blue-100 dark:group-hover:bg-blue-900/40 transition-colors">
                        <i v-if="user.id === 1" class="pi pi-shield text-blue-500 !text-xs" v-tooltip.bottom="'Modo soporte'"></i>
                        <img v-else-if="subscription?.logo_url" :src="subscription.logo_url" :alt="subscription.commercial_name"
                            class="h-full w-full object-cover object-center" />
                        <i v-else class="pi pi-building text-blue-500 !text-xs"></i>
                    </div>
                    <div class="text-left hidden xl:block">
                        <p class="text-xs font-medium text-gray-900 dark:text-white m-0 tracking-tight leading-tight">{{ subscription.commercial_name }}</p>
                        <p class="text-3xs uppercase tracking-widest font-bold text-gray-500 m-0">{{ currentBranch.name }}</p>
                    </div>
                    <i class="pi pi-chevron-down !text-2xs text-gray-400 ml-2 hidden xl:block"></i>
                </button>
                <Menu ref="branchMenu" :model="branchMenuItems" :popup="true" class="max-h-96 overflow-y-auto custom-scrollbar" :pt="menuPt" />
            </div>

            <div v-else class="hidden lg:flex items-center gap-3 p-1.5 pr-4 rounded-full bg-white dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a]">
                <div class="w-8 h-8 rounded-full bg-gray-50 dark:bg-[#232323] flex items-center justify-center flex-shrink-0 overflow-hidden border border-gray-100 dark:border-[#3a3a3a]">
                    <img v-if="subscription?.logo_url" :src="subscription.logo_url" :alt="subscription.commercial_name"
                        class="h-full w-full object-cover object-center" />
                    <i v-else class="pi pi-building text-gray-500 !text-xs"></i>
                </div>
                <div class="text-left hidden xl:block">
                    <p class="text-xs font-medium text-gray-900 dark:text-white m-0 tracking-tight leading-tight">{{ subscription.commercial_name }}</p>
                    <p class="text-3xs uppercase tracking-widest font-bold text-gray-500 m-0">{{ currentBranch.name }}</p>
                </div>
            </div>

            <!-- Divisor vertical sutil -->
            <div class="hidden lg:block w-px h-6 bg-gray-200 dark:bg-[#3a3a3a] mx-1"></div>

            <!-- COMPONENTES MODULARES AISLADOS -->
            <TopbarDemoMode />
            <TopbarNotifications />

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
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 truncate">{{ user.email }}</p>
                            </div>
                        </div>
                    </template>
                </Menu>
            </div>
        </div>
    </div>

    <!-- Drawer de cuenta: perfil, sucursal operativa y accesos rápidos -->
    <Drawer v-model:visible="mobileUserMenuVisible" position="right" class="!w-full sm:!w-[400px]" :pt="drawerPt">

        <template #header>
            <div class="flex items-center gap-3 min-w-0">
                <div v-if="subscription?.logo_url"
                    class="h-10 w-10 shrink-0 overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                    <img :src="subscription.logo_url" :alt="subscription.commercial_name"
                        class="h-full w-full object-cover object-center" />
                </div>
                <Avatar v-else icon="pi pi-user-edit" size="large" class="!bg-accent-orange-soft !text-accent-orange-strong !rounded-xl shrink-0" />
                <div class="min-w-0">
                    <h2 class="text-base font-bold text-gray-900 dark:text-white tracking-tight truncate m-0">Cuenta y sucursal</h2>
                    <p class="text-2xs font-medium text-gray-500 uppercase tracking-widest truncate m-0">Perfil y preferencias</p>
                </div>
            </div>
        </template>

        <!-- 1. Perfil de usuario -->
        <section class="px-4 py-5">
            <h3 class="text-2xs font-bold uppercase tracking-widest text-gray-500 m-0 mb-2">Perfil de usuario</h3>

            <div class="p-4 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center gap-3.5">
                <Avatar v-if="hasProfilePhoto" :image="user.profile_photo_url" size="xlarge" shape="square" class="!rounded-2xl shrink-0" />
                <Avatar v-else :label="userInitials" size="xlarge" shape="square" class="!rounded-2xl shrink-0 !bg-accent-blue !text-white !font-bold" />

                <div class="flex-1 min-w-0">
                    <p class="text-base font-bold text-gray-900 dark:text-white tracking-tight truncate m-0">{{ user.name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 truncate m-0 mt-0.5">{{ user.email }}</p>
                    <Tag :value="userRoleLabel" severity="info" class="mt-2 !text-3xs !font-bold uppercase tracking-wider" />
                </div>

                <Button icon="pi pi-pencil" severity="secondary" text rounded aria-label="Editar perfil"
                    v-tooltip.left="'Editar perfil'" class="self-start shrink-0" @click="goToProfile" />
            </div>
        </section>

        <!-- 2. Sucursal operativa -->
        <section class="px-4 pb-5">
            <div class="flex items-center justify-between gap-2 mb-2">
                <h3 class="text-2xs font-bold uppercase tracking-widest text-gray-500 m-0">Sucursal operativa</h3>
                <Badge :value="totalBranchesLabel" severity="info" />
            </div>

            <!-- PrimeVue native accordion: collapsed by default and styled by the
                 Aura preset, so no Tailwind border overrides are needed. -->
            <Accordion v-model:value="expandedBranchSection" multiple>
                <AccordionPanel value="branches">
                    <AccordionHeader>
                        <div class="flex items-center gap-3 min-w-0 flex-1 pr-2">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-accent-blue-soft dark:border-[#3a3a3a]">
                                <img v-if="subscription?.logo_url" :src="subscription.logo_url" :alt="subscription.commercial_name"
                                    class="h-full w-full object-cover object-center" />
                                <i v-else class="pi pi-building !text-xs text-accent-blue-strong"></i>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-2xs font-bold uppercase tracking-widest text-accent-blue-strong truncate m-0">{{ activeCompanyName }}</p>
                                <p class="text-sm font-bold text-gray-900 dark:text-white truncate m-0">{{ currentBranch.name }}</p>
                            </div>
                        </div>
                    </AccordionHeader>

                    <AccordionContent>
                        <IconField class="w-full mb-3">
                            <InputIcon class="pi pi-search" />
                            <InputText v-model="searchQuery" placeholder="Buscar sucursal o empresa" size="small" class="w-full" />
                        </IconField>

                        <div v-if="filteredBranchGroups.length > 0" class="max-h-60 overflow-y-auto custom-scrollbar space-y-3">
                            <div v-for="group in filteredBranchGroups" :key="group.company" class="min-w-0">
                                <p class="text-3xs font-bold uppercase tracking-widest text-gray-500 truncate px-2 m-0 mb-1">{{ group.company }}</p>

                                <div class="flex flex-col gap-0.5">
                                    <Button v-for="branch in group.branches" :key="branch.id" text fluid
                                        :severity="isCurrentBranch(branch) ? 'info' : 'secondary'"
                                        :disabled="!canSwitchBranch && !isCurrentBranch(branch)"
                                        class="w-full !justify-start !px-2.5 !py-2 !rounded-xl"
                                        @click="switchBranch(branch)">
                                        <!-- Button renders slot content outside .p-button-label,
                                             so the row keeps the icon and name tight on the left. -->
                                        <div class="flex w-full min-w-0 items-center justify-start gap-2 text-left">
                                            <i :class="isCurrentBranch(branch) ? 'pi pi-check-circle' : 'pi pi-building'" class="!text-xs shrink-0"></i>
                                            <span class="min-w-0 flex-1 truncate text-xs" :class="isCurrentBranch(branch) ? 'font-semibold' : ''">{{ branch.name }}</span>
                                            <Tag v-if="isCurrentBranch(branch)" value="Actual" severity="info" class="!text-3xs shrink-0" />
                                        </div>
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <p v-else class="text-xs text-gray-500 dark:text-gray-400 text-center py-3 m-0">
                            {{ emptyBranchMessage }}
                        </p>
                    </AccordionContent>
                </AccordionPanel>
            </Accordion>
        </section>

        <!-- 3. Mi cuenta -->
        <section class="px-4 pb-5">
            <h3 class="text-2xs font-bold uppercase tracking-widest text-gray-500 m-0 mb-2">Mi cuenta</h3>

            <div class="rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-panel overflow-hidden">
                <template v-for="(link, index) in accountLinks" :key="link.label">
                    <Divider v-if="index > 0" class="!my-0" />
                    <Button text severity="secondary" fluid
                        class="w-full !justify-start !p-3.5 !rounded-none"
                        @click="handleAccountAction(link)">
                        <div class="flex w-full min-w-0 items-center gap-3 text-left">
                            <Avatar :icon="link.icon" class="!bg-gray-100 dark:!bg-[#232323] !text-gray-600 dark:!text-gray-400 !rounded-xl shrink-0" />
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-gray-900 dark:text-white truncate m-0">{{ link.label }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate m-0">{{ link.description }}</p>
                            </div>
                            <i class="pi pi-chevron-right text-gray-400 !text-xs shrink-0"></i>
                        </div>
                    </Button>
                </template>
            </div>
        </section>

        <!-- 4. Apariencia: único punto de acceso al tema en móvil -->
        <section class="px-4 pb-5">
            <h3 class="text-2xs font-bold uppercase tracking-widest text-gray-500 m-0 mb-2">Apariencia</h3>

            <div class="flex items-center gap-3 p-3.5 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a]">
                <Avatar :icon="isDarkTheme ? 'pi pi-moon' : 'pi pi-sun'" class="!bg-gray-100 dark:!bg-[#232323] !text-gray-600 dark:!text-gray-400 !rounded-xl shrink-0" />
                <div class="min-w-0 flex-1">
                    <label for="theme-dark-mode" class="block text-sm font-semibold text-gray-900 dark:text-white truncate m-0 cursor-pointer">Modo oscuro</label>
                    <p class="text-xs text-gray-500 dark:text-gray-400 truncate m-0">
                        {{ isDarkTheme ? 'Activado en este dispositivo' : 'Desactivado: usa el tema claro' }}
                    </p>
                </div>
                <ToggleSwitch v-model="darkModeEnabled" inputId="theme-dark-mode" />
            </div>
        </section>

        <template #footer>
            <Button label="Cerrar sesión" icon="pi pi-sign-out" severity="danger" outlined fluid
                class="w-full justify-center" @click="logout" />
        </template>

    </Drawer>

    <!-- Modal de Soporte -->
    <SupportModal v-model:visible="supportModalVisible" />
</template>