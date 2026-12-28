<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { usePermissions } from '@/Composables';

const props = defineProps({
    overview: { type: Object, required: true },
});

const page = usePage();
const { hasPermission } = usePermissions();

const planName = computed(() => page.props.auth?.subscription?.commercial_name || '');

/**
 * Subscription footprint as a single horizontal strip: one row, one chip per
 * dimension, so the card never grows taller than a KPI pill.
 */
const chips = computed(() => {
    const users = props.overview.users || {};
    const registers = props.overview.cash_registers || {};

    return [
        {
            label: 'Sucursales',
            value: String(props.overview.branches ?? 0),
            icon: 'pi pi-building',
            href: null,
        },
        {
            label: 'Usuarios',
            value: `${users.active ?? 0}/${users.total ?? 0}`,
            icon: 'pi pi-user',
            href: hasPermission('settings.users.access') ? route('users.index') : null,
        },
        {
            label: 'Roles',
            value: String(props.overview.roles ?? 0),
            icon: 'pi pi-key',
            href: hasPermission('settings.roles_permissions.access') ? route('roles.index') : null,
        },
        {
            label: 'Productos',
            value: String(props.overview.products ?? 0),
            icon: 'pi pi-box',
            href: hasPermission('products.access') ? route('products.index') : null,
        },
        {
            label: 'Clientes',
            value: String(props.overview.customers ?? 0),
            icon: 'pi pi-users',
            href: hasPermission('customers.access') ? route('customers.index') : null,
        },
        {
            label: 'Cajas',
            value: `${registers.available ?? 0}/${registers.total ?? 0}`,
            icon: 'pi pi-desktop',
            href: hasPermission('cash_registers.access') ? route('cash-registers.index') : null,
        },
    ];
});
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-3xl border border-gray-200 bg-white px-4 py-3.5 dark:border-[#3a3a3a] dark:bg-[#232323] lg:flex-row lg:items-center lg:gap-5 lg:px-5">
        <div class="flex shrink-0 items-center gap-3">
            <span
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-accent-orange-soft text-accent-orange-strong">
                <i class="pi pi-sparkles !text-sm" aria-hidden="true"></i>
            </span>

            <div class="min-w-0">
                <h2 class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                    Características de tu suscripción
                </h2>
                <p v-if="planName" class="m-0 mt-0.5 truncate text-sm font-semibold text-gray-900 dark:text-white">
                    {{ planName }}
                </p>
            </div>
        </div>

        <div
            class="flex items-stretch gap-2 overflow-x-auto border-t border-gray-200 pt-3 dark:border-[#3a3a3a] lg:flex-1 lg:justify-end lg:border-l lg:border-t-0 lg:pl-5 lg:pt-0">
            <component :is="chip.href ? Link : 'div'" v-for="chip in chips" :key="chip.label"
                :href="chip.href ?? undefined"
                class="flex min-w-fit shrink-0 items-center gap-2 rounded-2xl px-3 py-2 transition-colors"
                :class="chip.href
                    ? 'hover:bg-gray-50 dark:hover:bg-[#1a1a1a]'
                    : ''">
                <i :class="chip.icon" class="!text-xs text-gray-400" aria-hidden="true"></i>
                <span class="flex flex-col leading-tight">
                    <span class="text-base font-light tracking-tight text-gray-900 dark:text-white">
                        {{ chip.value }}
                    </span>
                    <span class="text-3xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        {{ chip.label }}
                    </span>
                </span>
            </component>
        </div>
    </section>
</template>
