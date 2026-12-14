<script setup>
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { formatCurrency } from '@/Support/currency';

defineProps({
    salesByChannel: { type: Array, default: () => [] },
});

const channelDetails = {
    punto_de_venta: { name: 'Punto de venta', icon: 'pi pi-shopping-cart', verb: 'Ventas realizadas' },
    tienda_en_linea: { name: 'Tienda en línea', icon: 'pi pi-mobile', verb: 'Ventas realizadas' },
    orden_de_servicio: { name: 'Orden de servicio', icon: 'pi pi-wrench', verb: 'Órdenes completadas' },
    cotizacion: { name: 'Cotización', icon: 'pi pi-file', verb: 'Cotizaciones aceptadas' },
    manual: { name: 'Manual', icon: 'pi pi-pencil', verb: 'Ventas registradas' },
    abono_a_saldo: { name: 'Abono a saldo', icon: 'pi pi-wallet', verb: 'Abonos recibidos' },
    whatsapp: { name: 'WhatsApp', icon: 'pi pi-whatsapp', verb: 'Ventas realizadas' },
};

const detailsFor = (channel) => channelDetails[channel] || {
    name: channel || 'Desconocido',
    icon: 'pi pi-question-circle',
    verb: 'Transacciones',
};
</script>

<template>
    <FormSectionCard
        title="Ventas por módulo"
        description="Canales que generaron los ingresos del periodo"
        class="h-full"
    >
        <ul v-if="salesByChannel.length" class="m-0 p-0 list-none flex flex-col gap-3">
            <li
                v-for="channel in salesByChannel"
                :key="channel.channel"
                class="rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] p-3"
            >
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full bg-accent-orange-soft flex items-center justify-center shrink-0">
                        <i :class="detailsFor(channel.channel).icon" class="!text-xs text-accent-orange-strong"></i>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            {{ detailsFor(channel.channel).name }}
                        </p>
                        <p class="text-xl font-light tracking-tight text-gray-900 dark:text-white m-0 tabular-nums">
                            {{ formatCurrency(channel.total) }}
                        </p>
                    </div>

                    <span class="rounded-full bg-white dark:bg-[#2a2a2a] border border-gray-200 dark:border-[#3a3a3a] px-2.5 py-1 text-2xs font-bold text-gray-700 dark:text-gray-300 tabular-nums">
                        {{ channel.count }}
                    </span>
                </div>

                <p class="text-2xs text-gray-500 dark:text-gray-400 m-0 mt-2">{{ detailsFor(channel.channel).verb }}</p>
            </li>
        </ul>

        <EmptyState
            v-else
            icon="pi pi-inbox"
            title="Sin operaciones de venta"
            description="Las ventas de cada canal aparecerán aquí al registrarse."
        />
    </FormSectionCard>
</template>
