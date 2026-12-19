<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { usePermissions } from '@/Composables';

const props = defineProps({
    overview: { type: Object, required: true },
    stats: { type: Object, default: () => ({}) },
});

const { hasPermission } = usePermissions();

const templateLabels = {
    ticket_venta: 'Tickets de venta',
    etiqueta: 'Etiquetas',
    cotizacion: 'Cotizaciones',
    recibo_servicio: 'Recibos de servicio',
};

const canManageTemplates = computed(() => hasPermission('settings.templates.access'));
const canSeeServiceOrders = computed(() => hasPermission('services.orders.access'));

const templateTotal = computed(() => Number(props.overview.print_templates?.total || 0));

const templateRows = computed(() =>
    Object.entries(templateLabels).map(([type, label]) => ({
        type,
        label,
        count: Number(props.overview.print_templates?.by_type?.[type] || 0),
    })),
);

const tiles = computed(() => {
    const users = props.overview.users || {};
    const registers = props.overview.cash_registers || {};

    return [
        {
            label: 'Usuarios activos',
            value: `${users.active ?? 0}/${users.total ?? 0}`,
            hint: 'Activos del total',
            icon: 'pi pi-user',
            href: hasPermission('settings.users.access') ? route('users.index') : null,
        },
        {
            label: 'Roles',
            value: String(props.overview.roles ?? 0),
            hint: 'Perfiles configurados',
            icon: 'pi pi-key',
            href: hasPermission('settings.roles_permissions.access') ? route('roles.index') : null,
        },
        {
            label: 'Sucursales',
            value: String(props.overview.branches ?? 0),
            hint: 'En tu suscripción',
            icon: 'pi pi-building',
            href: null,
        },
        {
            label: 'Productos',
            value: String(props.overview.products ?? 0),
            hint: 'En el catálogo',
            icon: 'pi pi-box',
            href: hasPermission('products.access') ? route('products.index') : null,
        },
        {
            label: 'Clientes',
            value: String(props.overview.customers ?? 0),
            hint: 'Registrados en la sucursal',
            icon: 'pi pi-users',
            href: hasPermission('customers.access') ? route('customers.index') : null,
        },
        {
            label: 'Cajas libres',
            value: `${registers.available ?? 0}/${registers.total ?? 0}`,
            hint: `${registers.in_use ?? 0} en uso`,
            icon: 'pi pi-desktop',
            href: hasPermission('cash_registers.access') ? route('cash-registers.index') : null,
        },
    ];
});

// Los estados usan los valores reales de App\Enums\ServiceOrderStatus.
const serviceOrderStatuses = [
    { key: 'pendiente', label: 'Pendientes' },
    { key: 'en_progreso', label: 'En progreso' },
    { key: 'terminado', label: 'Terminadas' },
    { key: 'entregado', label: 'Entregadas' },
];

const serviceOrders = computed(() => props.stats.service_orders_status || null);

const serviceOrdersTotal = computed(() =>
    Object.values(serviceOrders.value || {}).reduce((sum, count) => sum + Number(count || 0), 0),
);
</script>

<template>
    <FormSectionCard title="Pulso de tu espacio de trabajo" description="Capacidad y configuración de tu negocio.">
        <template v-if="canManageTemplates" #action>
            <Link :href="route('print-templates.index')"
                class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 transition-colors hover:text-accent-orange dark:text-gray-300">
                Administrar
                <i class="pi pi-angle-right !text-3xs" aria-hidden="true"></i>
            </Link>
        </template>

        <div class="flex flex-col gap-3">
            <div class="rounded-2xl bg-gray-50 p-3 dark:bg-[#1a1a1a]">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                            Plantillas de impresión
                        </p>
                        <p class="m-0 mt-1 text-2xl font-light tracking-tight text-gray-900 dark:text-white">
                            {{ templateTotal }}
                        </p>
                    </div>
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-accent-orange-soft text-accent-orange-strong">
                        <i class="pi pi-palette !text-sm" aria-hidden="true"></i>
                    </span>
                </div>

                <ul class="mt-3 flex list-none flex-col gap-1.5 border-t border-gray-200 p-0 pt-3 dark:border-[#3a3a3a]">
                    <li v-for="row in templateRows" :key="row.type" class="flex items-center justify-between gap-2">
                        <span class="text-xs text-gray-600 dark:text-gray-400">{{ row.label }}</span>
                        <span class="text-xs font-semibold text-gray-900 dark:text-white">{{ row.count }}</span>
                    </li>
                </ul>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <component :is="tile.href ? Link : 'div'" v-for="tile in tiles" :key="tile.label"
                    :href="tile.href ?? undefined"
                    class="rounded-2xl border border-gray-200 p-3 transition-colors dark:border-[#3a3a3a]"
                    :class="tile.href ? 'hover:border-gray-300 dark:hover:border-gray-600' : ''">
                    <div class="flex items-center gap-2">
                        <i :class="tile.icon" class="!text-xs text-gray-500" aria-hidden="true"></i>
                        <p class="m-0 truncate text-2xs uppercase tracking-widest font-bold text-gray-500">
                            {{ tile.label }}
                        </p>
                    </div>
                    <p class="m-0 mt-1.5 text-2xl font-light tracking-tight text-gray-900 dark:text-white">
                        {{ tile.value }}
                    </p>
                    <p class="m-0 truncate text-xs text-gray-500 dark:text-gray-400">{{ tile.hint }}</p>
                </component>
            </div>

            <div v-if="serviceOrders && serviceOrdersTotal > 0"
                class="rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                <div class="flex items-center justify-between gap-2">
                    <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                        Órdenes de servicio
                    </p>
                    <Link v-if="canSeeServiceOrders" :href="route('service-orders.index')"
                        class="inline-flex items-center gap-1 text-xs font-medium text-gray-700 transition-colors hover:text-accent-orange dark:text-gray-300">
                        Ver todas
                    </Link>
                </div>

                <div class="mt-2 grid grid-cols-4 gap-2">
                    <div v-for="status in serviceOrderStatuses" :key="status.key"
                        class="rounded-xl bg-gray-50 px-2 py-1.5 text-center dark:bg-[#1a1a1a]">
                        <p class="m-0 text-lg font-light leading-tight text-gray-900 dark:text-white">
                            {{ Number(serviceOrders[status.key] || 0) }}
                        </p>
                        <p class="m-0 text-3xs uppercase tracking-wider text-gray-500">{{ status.label }}</p>
                    </div>
                </div>
            </div>
        </div>
    </FormSectionCard>
</template>
