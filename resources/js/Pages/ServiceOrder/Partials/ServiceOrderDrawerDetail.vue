<script setup>
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

const props = defineProps({
    order: {
        type: Object,
        required: true,
    },
    canSeeDetails: {
        type: Boolean,
        default: false,
    },
    canEdit: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['go-to-details', 'go-to-edit']);

// --- Helpers ---
const formatCurrency = (value) => {
    const num = Number(value);

    if (isNaN(num)) return '$0.00';

    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num);
};

const formatFriendlyDate = (dateString) => {
    if (!dateString) return 'N/A';

    try {
        const date = new Date(dateString);
        const day = date.getDate();
        const month = new Intl.DateTimeFormat('es-MX', { month: 'short' }).format(date);
        let hour = date.getHours();
        const minute = date.getMinutes().toString().padStart(2, '0');
        const ampm = hour >= 12 ? 'pm' : 'am';
        hour = hour % 12;
        hour = hour ? hour : 12;

        return `${day} ${month}, ${hour}:${minute} ${ampm}`;
    } catch (e) {
        return dateString;
    }
};

const getStatusSeverity = (status) => {
    if (!status) return 'secondary';

    const map = {
        cancelado: 'danger',
        pendiente: 'warn',
        en_progreso: 'info',
        esperando_refaccion: 'secondary',
        terminado: 'success',
        entregado: 'success',
    };

    return map[status] || 'secondary';
};

const formatStatusLabel = (status) => {
    if (!status) return 'Sin estatus';

    const label = status.replace(/_/g, ' ');

    return label.charAt(0).toUpperCase() + label.slice(1);
};

const getPayments = (order) => (Array.isArray(order?.transaction?.payments) ? order.transaction.payments : []);

const getOrderTotalPaid = (order) => getPayments(order)
    .reduce((sum, payment) => sum + parseFloat(payment.amount || 0), 0);

const getOrderPending = (order) => {
    if (!order) return 0;

    const total = parseFloat(order.final_total || 0);
    const paid = getOrderTotalPaid(order);

    return Math.max(0, total - paid);
};

// --- TESLA UI PASS-THROUGH (PT) ---
const tagPt = {
    root: { class: '!px-2 !py-0.5 !text-3xs !uppercase !tracking-widest !font-bold' },
};
</script>

<template>
    <div class="flex h-full flex-col">
        <!-- Contenedor scrolleable -->
        <div class="custom-scrollbar flex-1 space-y-4 overflow-y-auto p-4 pb-6 md:p-6">

            <!-- Identidad -->
            <section class="rounded-3xl border border-gray-200 bg-white p-5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent-blue-soft">
                        <i class="pi pi-clipboard !text-xl text-accent-blue-strong" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h3 class="m-0 truncate text-lg font-semibold leading-tight text-gray-900 dark:text-white">
                            Orden {{ order.folio }}
                        </h3>
                        <p class="m-0 mt-1 flex items-center gap-1 truncate text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            <i class="pi pi-user !text-3xs" aria-hidden="true"></i> {{ order.customer_name || 'Público general' }}
                        </p>
                    </div>
                    <Tag class="shrink-0" :value="formatStatusLabel(order.status)" :severity="getStatusSeverity(order.status)" :pt="tagPt" />
                </div>
            </section>

            <!-- Parámetros de servicio -->
            <FormSectionCard title="Parámetros de servicio" description="Fechas comprometidas y técnico responsable.">
                <dl class="m-0 flex flex-col divide-y divide-gray-200 dark:divide-[#3a3a3a]">
                    <div class="flex items-center justify-between gap-4 py-3 first:pt-0">
                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Ingreso</dt>
                        <dd class="m-0 flex items-center gap-1.5 text-sm font-medium text-gray-900 dark:text-white">
                            <i class="pi pi-calendar-plus !text-xs text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                            {{ formatFriendlyDate(order.received_at) }}
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-3">
                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Entrega promesa</dt>
                        <dd class="m-0 flex items-center gap-1.5 text-sm font-medium text-accent-orange-strong">
                            <i class="pi pi-flag !text-xs" aria-hidden="true"></i>
                            {{ formatFriendlyDate(order.promised_at) }}
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-3 last:pb-0">
                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Técnico asignado</dt>
                        <dd class="m-0 max-w-[60%] truncate text-sm font-medium text-gray-900 dark:text-white" :title="order.technician_name">
                            {{ order.technician_name || 'Sin asignar' }}
                        </dd>
                    </div>
                </dl>
            </FormSectionCard>

            <!-- Equipo o dispositivo -->
            <FormSectionCard title="Equipo o dispositivo" description="Lo que el cliente entregó para revisión.">
                <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">{{ order.item_description }}</p>

                <div v-if="order.reported_problems" class="mt-4 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                    <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Falla reportada</p>
                    <p class="m-0 mt-1 text-sm leading-relaxed text-gray-700 dark:text-gray-300">{{ order.reported_problems }}</p>
                </div>
            </FormSectionCard>

            <!-- Conceptos registrados -->
            <FormSectionCard title="Conceptos registrados" description="Servicios y refacciones cargados a la orden.">
                <ul v-if="order.items && order.items.length" class="m-0 flex list-none flex-col divide-y divide-gray-200 p-0 dark:divide-[#3a3a3a]">
                    <li v-for="item in order.items" :key="item.id" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <p class="m-0 text-sm leading-tight text-gray-900 dark:text-white">
                                <span class="mr-1 font-mono text-2xs text-gray-500 dark:text-gray-400">{{ Math.round(item.quantity) }}x</span>
                                {{ item.description }}
                            </p>
                        </div>
                        <span class="shrink-0 font-mono text-sm text-gray-900 dark:text-white">{{ formatCurrency(item.line_total) }}</span>
                    </li>
                </ul>

                <p v-else class="m-0 text-sm italic text-gray-500 dark:text-gray-400">
                    No hay conceptos agregados a esta orden.
                </p>
            </FormSectionCard>

            <!-- Historial de pagos -->
            <FormSectionCard title="Historial de pagos" description="Anticipos y abonos aplicados a la orden.">
                <ul v-if="getPayments(order).length > 0"
                    class="m-0 ml-1 flex list-none flex-col gap-4 border-l border-gray-200 py-1 pl-4 pr-0 dark:border-[#3a3a3a]">
                    <li v-for="payment in getPayments(order)" :key="payment.id" class="relative flex flex-col">
                        <span class="absolute -left-[21px] top-1.5 h-2 w-2 rounded-full bg-accent-green" aria-hidden="true"></span>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-medium capitalize text-gray-900 dark:text-white">{{ (payment.payment_method || 'Desconocido').replace(/_/g, ' ') }}</span>
                            <span class="font-mono text-sm font-semibold text-accent-green-strong">{{ formatCurrency(payment.amount) }}</span>
                        </div>
                        <span class="mt-1 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">{{ formatFriendlyDate(payment.created_at) }}</span>
                    </li>
                </ul>

                <p v-else class="m-0 text-sm italic text-gray-500 dark:text-gray-400">
                    No se han registrado pagos (anticipos).
                </p>
            </FormSectionCard>

            <!-- Resumen financiero -->
            <FormSectionCard title="Resumen financiero" description="Totales de la orden y saldo pendiente.">
                <div class="flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-4 border-b border-gray-200 pb-3 text-sm text-gray-700 dark:border-[#3a3a3a] dark:text-gray-300">
                        <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Total de la orden</span>
                        <span class="font-mono">{{ formatCurrency(order.final_total) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4 border-b border-gray-200 pb-3 text-sm text-gray-700 dark:border-[#3a3a3a] dark:text-gray-300">
                        <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Abonado</span>
                        <span class="font-mono">{{ formatCurrency(getOrderTotalPaid(order)) }}</span>
                    </div>
                    <div class="flex items-end justify-between gap-4 pt-1">
                        <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Resta por pagar</span>
                        <span class="m-0 text-3xl font-light leading-none tracking-tight"
                            :class="getOrderPending(order) > 0 ? 'text-red-600 dark:text-red-400' : 'text-accent-green-strong'">
                            {{ formatCurrency(getOrderPending(order)) }}
                        </span>
                    </div>
                </div>
            </FormSectionCard>
        </div>

        <!-- Acciones fijas del drawer -->
        <div class="flex flex-col gap-2 border-t border-gray-200 bg-white p-4 dark:border-[#3a3a3a] dark:bg-[#232323] md:p-6">
            <Button v-if="canSeeDetails"
                label="Ver detalles completos"
                icon="pi pi-eye"
                rounded
                fluid
                @click="$emit('go-to-details')" />
            <Button v-if="canEdit"
                label="Editar orden"
                icon="pi pi-pencil"
                severity="secondary"
                outlined
                rounded
                fluid
                @click="$emit('go-to-edit')" />
        </div>
    </div>
</template>

