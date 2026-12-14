<script setup>
import { computed } from 'vue';
import KpiCard from './KpiCard.vue';
import { usePermissions } from '@/Composables';
import { formatCurrency } from '@/Support/currency';

const props = defineProps({
    stats: { type: Object, required: true },
});

const emit = defineEmits(['select']);

const { hasPermission } = usePermissions();

const canSeeSales = computed(() => hasPermission('dashboard.see_sales'));
const canSeeLayaways = computed(() => hasPermission('dashboard.see_layaways'));
const canSeeOrders = computed(() => hasPermission('dashboard.see_orders'));
const canSeeBalances = computed(() => hasPermission('dashboard.see_outstanding_balances'));

// Variación contra el día anterior: se muestra como dato de contexto, nunca
// como una alerta, por eso los tonos se mantienen suaves.
const salesChange = computed(() => {
    if (props.stats.today_sales === undefined || props.stats.yesterday_sales === undefined) {
        return null;
    }

    if (Number(props.stats.yesterday_sales) === 0) {
        return { value: Number(props.stats.today_sales) > 0 ? 100 : 0, sign: '+' };
    }

    const change = ((props.stats.today_sales - props.stats.yesterday_sales) / props.stats.yesterday_sales) * 100;

    return {
        value: Math.abs(change).toFixed(1),
        sign: change >= 0 ? '+' : '-',
    };
});
</script>

<template>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
        <KpiCard v-if="stats.today_sales !== undefined && canSeeSales" label="Ventas de hoy"
            :value="formatCurrency(stats.today_sales)" icon="pi pi-dollar" tone="green">
            <template #footer>
                <div v-if="salesChange"
                    class="mt-3 flex items-center gap-2 border-t border-gray-200 pt-3 dark:border-[#3a3a3a]">
                    <span class="h-1.5 w-1.5 rounded-full"
                        :class="Number(salesChange.value) > 0 ? (salesChange.sign === '+' ? 'bg-accent-green' : 'bg-red-500') : 'bg-gray-400'"></span>
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        <template v-if="Number(salesChange.value) > 0">
                            {{ salesChange.sign }}{{ salesChange.value }} % respecto a ayer
                        </template>
                        <template v-else>Sin cambios respecto a ayer</template>
                    </span>
                </div>
            </template>
        </KpiCard>

        <KpiCard v-if="stats.expiring_debts_count !== undefined && canSeeLayaways" label="Vencimientos"
            :value="String(stats.expiring_debts_count)" icon="pi pi-clock" tone="purple" clickable
            @select="emit('select', 'layaways')">
            <template #footer>
                <p class="m-0 mt-3 border-t border-gray-200 pt-3 text-xs text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
                    Apartados y créditos próximos a vencer
                </p>
            </template>
        </KpiCard>

        <KpiCard v-if="stats.upcoming_deliveries_count !== undefined && canSeeOrders" label="Entregas"
            :value="String(stats.upcoming_deliveries_count)" icon="pi pi-truck" tone="blue" clickable
            @select="emit('select', 'deliveries')">
            <template #footer>
                <p class="m-0 mt-3 border-t border-gray-200 pt-3 text-xs text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
                    Pedidos pendientes de envío
                </p>
            </template>
        </KpiCard>

        <KpiCard v-if="stats.total_customer_debt !== undefined && canSeeBalances" label="Por cobrar"
            :value="formatCurrency(stats.total_customer_debt)" icon="pi pi-credit-card" tone="orange"
            :href="route('customers.index')">
            <template #footer>
                <p class="m-0 mt-3 border-t border-gray-200 pt-3 text-xs text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
                    Deuda total de clientes
                </p>
            </template>
        </KpiCard>
    </div>
</template>
