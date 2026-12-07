<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useLayout } from '@/Layouts/composables/layout';

const { toggleMenu } = useLayout();

const page = usePage();
const userPermissions = computed(() => page.props.auth.permissions || []);

// Mobile only: the quick access bar replaces the topbar hamburger and keeps the
// four screens a cashier opens all day one tap away. Visibility follows the same
// rules as AppMenu: the permission already accounts for the active modules.
const items = computed(() => [
    {
        label: 'Inicio',
        icon: 'pi pi-home',
        to: route('dashboard'),
        routeName: 'dashboard',
    },
    {
        label: 'Productos',
        icon: 'pi pi-barcode',
        to: route('products.index'),
        routeName: 'products.*',
        permission: 'products.access',
    },
    {
        label: 'Vender',
        icon: 'pi pi-shopping-cart',
        to: route('pos.index'),
        routeName: 'pos.*',
        permission: 'pos.access',
        highlight: true,
    },
    {
        label: 'Ventas',
        icon: 'pi pi-history',
        to: route('transactions.index'),
        routeName: 'transactions.*',
        permission: 'transactions.access',
    },
].filter((item) => !item.permission || userPermissions.value.includes(item.permission)));

const isActive = (routeName) => route().current(routeName);
</script>

<template>
    <nav class="mobile-bottom-nav min-[992px]:hidden bg-panel border-t border-gray-200 dark:border-[#3a3a3a]" aria-label="Accesos rápidos">
        <div class="flex items-stretch justify-around px-1.5 h-14">
            <template v-for="item in items" :key="item.label">
                <!-- Vender: acción principal elevada -->
                <Link v-if="item.highlight" :href="item.to" class="flex-1 flex flex-col items-center justify-end gap-1 pb-1" :aria-label="item.label">
                    <span class="flex items-center justify-center w-12 h-12 -mt-5 rounded-full bg-accent-orange text-white shadow-lg shadow-accent-orange/30 transition-transform active:scale-95">
                        <i :class="item.icon" class="!text-lg"></i>
                    </span>
                    <span class="text-2xs font-bold uppercase tracking-widest" :class="isActive(item.routeName) ? 'text-accent-orange-strong' : 'text-gray-500 dark:text-gray-400'">
                        {{ item.label }}
                    </span>
                </Link>

                <Link v-else :href="item.to" class="flex-1 flex flex-col items-center justify-center gap-0.5 py-1.5 transition-colors" :aria-label="item.label">
                    <i :class="[item.icon, isActive(item.routeName) ? 'text-accent-orange-strong' : 'text-gray-500 dark:text-gray-400']" class="!text-base"></i>
                    <span class="text-2xs font-medium truncate" :class="isActive(item.routeName) ? 'text-accent-orange-strong' : 'text-gray-500 dark:text-gray-400'">
                        {{ item.label }}
                    </span>
                </Link>
            </template>

            <!-- Menú lateral -->
            <button type="button" class="mobile-nav-menu-button flex-1 flex flex-col items-center justify-center gap-0.5 py-1.5 text-gray-500 dark:text-gray-400 transition-colors" aria-label="Abrir menú" @click="toggleMenu">
                <i class="pi pi-bars !text-base"></i>
                <span class="text-2xs font-medium">Menú</span>
            </button>
        </div>
    </nav>
</template>

<style scoped>
/* Fixed shell: sits under the sidebar mask (998) but above the page content. */
.mobile-bottom-nav {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 995;
    padding-bottom: env(safe-area-inset-bottom);
}
</style>
