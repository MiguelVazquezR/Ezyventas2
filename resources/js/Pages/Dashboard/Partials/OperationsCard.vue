<script setup>
import { Link } from '@inertiajs/vue3';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

const props = defineProps({
    cashRegisters: { type: Object, default: null },
    serviceOrders: { type: Object, default: null },
});

// Los estados usan los valores reales de App\Enums\ServiceOrderStatus; un
// nombre inventado devolvería siempre cero.
const serviceOrderStatuses = [
    { key: 'pendiente', label: 'Pendientes', valueClass: 'text-gray-900 dark:text-white' },
    { key: 'en_progreso', label: 'En progreso', valueClass: 'text-accent-blue-strong' },
    { key: 'terminado', label: 'Terminadas', valueClass: 'text-accent-purple-strong' },
    { key: 'entregado', label: 'Entregadas', valueClass: 'text-accent-green-strong' },
];

const statusCount = (status) => Number(props.serviceOrders?.[status] || 0);
</script>

<template>
    <FormSectionCard title="Operación" description="Cajas y órdenes de servicio de tu sucursal.">
        <div class="flex flex-col gap-3">
            <Link v-if="cashRegisters" :href="route('cash-registers.index')"
                class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 p-3 transition-colors hover:border-gray-300 dark:border-[#3a3a3a] dark:hover:border-gray-600">
                <div class="flex min-w-0 items-center gap-3">
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-[#1a1a1a] dark:text-gray-400">
                        <i class="pi pi-desktop !text-sm" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">Cajas registradoras</p>
                        <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ cashRegisters.in_use_count || 0 }} en uso · {{ cashRegisters.available_count || 0 }} libres
                        </p>
                    </div>
                </div>
                <i class="pi pi-angle-right !text-xs text-gray-400" aria-hidden="true"></i>
            </Link>

            <Link v-if="serviceOrders" :href="route('service-orders.index')"
                class="rounded-2xl border border-gray-200 p-3 transition-colors hover:border-gray-300 dark:border-[#3a3a3a] dark:hover:border-gray-600">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-[#1a1a1a] dark:text-gray-400">
                            <i class="pi pi-wrench !text-sm" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">Órdenes de servicio</p>
                            <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">Seguimiento de reparaciones</p>
                        </div>
                    </div>
                    <i class="pi pi-angle-right !text-xs text-gray-400" aria-hidden="true"></i>
                </div>

                <div class="mt-3 grid grid-cols-2 gap-2">
                    <div v-for="status in serviceOrderStatuses" :key="status.key"
                        class="rounded-xl bg-gray-50 px-3 py-2 text-center dark:bg-[#1a1a1a]">
                        <p class="m-0 text-lg font-light leading-tight" :class="status.valueClass">
                            {{ statusCount(status.key) }}
                        </p>
                        <p class="m-0 text-2xs uppercase tracking-widest text-gray-500">{{ status.label }}</p>
                    </div>
                </div>
            </Link>
        </div>
    </FormSectionCard>
</template>
