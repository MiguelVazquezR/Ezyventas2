<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { usePermissions } from '@/Composables';

const page = usePage();
const { hasPermission } = usePermissions();

const activeModules = computed(() => page.props.auth?.active_modules || []);
const hasActiveSession = computed(() => Boolean(page.props.activeSession));

const hasModule = (key) => activeModules.value.includes(key);

/**
 * Accesos directos del día a día. Cada uno exige permiso y módulo activo, así
 * que un rol de solo caja nunca ve acciones que no puede usar.
 */
const actions = computed(() => {
    const items = [];

    if (hasModule('module_pos') && hasPermission('pos.access')) {
        items.push({
            label: hasActiveSession.value ? 'Continuar venta' : 'Abrir punto de venta',
            description: hasActiveSession.value
                ? 'Tu caja sigue abierta.'
                : 'Abre la caja y empieza a cobrar.',
            icon: 'pi pi-shop',
            tone: 'bg-accent-orange-soft text-accent-orange-strong',
            href: route('pos.index'),
        });
    }

    if (hasModule('module_products') && hasPermission('products.create')) {
        items.push({
            label: 'Nuevo producto',
            description: 'Agrega un artículo al catálogo.',
            icon: 'pi pi-barcode',
            tone: 'bg-accent-blue-soft text-accent-blue-strong',
            href: route('products.create'),
        });
    }

    if (hasModule('module_expenses') && hasPermission('expenses.create')) {
        items.push({
            label: 'Registrar gasto',
            description: 'Captura una salida de dinero.',
            icon: 'pi pi-arrow-up-right',
            tone: 'bg-accent-purple-soft text-accent-purple-strong',
            href: route('expenses.create'),
        });
    }

    if (hasModule('module_quotes') && hasPermission('quotes.create')) {
        items.push({
            label: 'Nueva cotización',
            description: 'Prepara una propuesta para tu cliente.',
            icon: 'pi pi-file-check',
            tone: 'bg-accent-green-soft text-accent-green-strong',
            href: route('quotes.create'),
        });
    }

    return items;
});

const columnsClass = computed(() => {
    if (actions.value.length >= 4) return 'xl:grid-cols-4';
    if (actions.value.length === 3) return 'xl:grid-cols-3';

    return 'xl:grid-cols-2';
});
</script>

<template>
    <section v-if="actions.length > 0" class="flex flex-col gap-3">
        <h2 class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
            Acciones rápidas
        </h2>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2" :class="columnsClass">
            <Link v-for="action in actions" :key="action.label" :href="action.href"
                class="group flex items-center gap-3.5 rounded-3xl border border-gray-200 bg-white p-4 transition-all hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-sm dark:border-[#3a3a3a] dark:bg-[#232323] dark:hover:border-gray-600">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl" :class="action.tone">
                    <i :class="action.icon" class="!text-base" aria-hidden="true"></i>
                </span>

                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="text-sm font-semibold leading-snug text-gray-900 dark:text-white">
                        {{ action.label }}
                    </span>
                    <span class="mt-0.5 text-xs leading-snug text-gray-500 dark:text-gray-400">
                        {{ action.description }}
                    </span>
                </span>

                <i class="pi pi-arrow-right !text-xs text-gray-400 transition-colors group-hover:text-accent-orange"
                    aria-hidden="true"></i>
            </Link>
        </div>
    </section>
</template>
