<script setup>
import { computed } from 'vue';
import { format } from 'date-fns';

const props = defineProps({
    detailedTransactions: Array,
    detailedPayments: Array,
    detailedExpenses: Array,
    paymentMethods: { type: Array, default: () => [] },
    expensesByMethod: { type: Object, default: () => ({ internal: [], external: [] }) },
});

const isSalesVisible = defineModel('isSalesVisible', { type: Boolean });
const isPaymentsVisible = defineModel('isPaymentsVisible', { type: Boolean });
const isExpensesVisible = defineModel('isExpensesVisible', { type: Boolean });
const isHelpVisible = defineModel('isHelpVisible', { type: Boolean });

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
const formatDate = (dateString) => format(new Date(dateString), 'dd/MM/yyyy');
const formatDateTime = (dateString) => format(new Date(dateString), 'dd/MM/yyyy HH:mm');

// Totals by money origin for the expenses modal. Derived from the backend
// aggregates (expensesByMethod), which have no row limit, so they always
// match the KPI values even when the detail list is truncated.
const internalExpensesTotal = computed(() => {
    return (props.expensesByMethod.internal || [])
        .reduce((sum, item) => sum + parseFloat(item.total), 0);
});

const externalExpensesTotal = computed(() => {
    return (props.expensesByMethod.external || [])
        .reduce((sum, item) => sum + parseFloat(item.total), 0);
});

const getOriginLabel = (expense) => {
    if (expense.is_external) {
        return { label: 'Dinero externo', icon: 'pi pi-wallet', severity: 'info', tooltip: 'Gasto con dinero externo. No afecta tu flujo de dinero.' };
    }
    if (expense.payment_method === 'efectivo') {
        return { label: 'Caja del negocio', icon: 'pi pi-inbox', severity: 'success', tooltip: 'Gasto con efectivo de la caja del negocio.' };
    }
    if (expense.bank_account) {
        return { label: 'Cuenta del negocio', icon: 'pi pi-building', severity: 'success', tooltip: 'Gasto con cuenta bancaria del negocio.' };
    }
    return { label: 'Cuenta del negocio', icon: 'pi pi-building', severity: 'success', tooltip: 'Gasto con cuenta bancaria del negocio.' };
};

const getPaymentMethodDetails = (method) => {
    const details = {
        efectivo: {
            name: 'Efectivo', icon: 'pi pi-money-bill', color: 'bg-green-500', textColor: 'text-green-500',
            cardClass: 'bg-green-50 dark:bg-green-900/10 border-green-100 dark:border-green-900/30'
        },
        tarjeta: {
            name: 'Tarjeta', icon: 'pi pi-credit-card', color: 'bg-blue-500', textColor: 'text-blue-500',
            cardClass: 'bg-blue-50 dark:bg-blue-900/10 border-blue-100 dark:border-blue-900/30'
        },
        transferencia: {
            name: 'Transferencia', icon: 'pi pi-arrows-h', color: 'bg-orange-400', textColor: 'text-orange-400',
            cardClass: 'bg-orange-50 dark:bg-orange-900/10 border-orange-100 dark:border-orange-900/30'
        },
        saldo: {
            name: 'Saldo a favor', icon: 'pi pi-wallet', color: 'bg-purple-500', textColor: 'text-purple-500',
            cardClass: 'bg-purple-50 dark:bg-purple-900/10 border-purple-100 dark:border-purple-900/30'
        },
        intercambio: {
            name: 'Intercambio', icon: 'pi pi-refresh', color: 'bg-gray-500', textColor: 'text-gray-500',
            cardClass: 'bg-gray-50 dark:bg-[#1a1a1a] border-gray-100 dark:border-[#3a3a3a]'
        },
        default: {
            name: method || 'Otro', icon: 'pi pi-question-circle', color: 'bg-gray-500', textColor: 'text-gray-500',
            cardClass: 'bg-gray-50 dark:bg-[#1a1a1a] border-gray-100 dark:border-[#3a3a3a]'
        }
    };
    return details[method] || details.default;
};

// Ordena y enriquece los totales agrupados por método de pago
const orderPaymentMethodTotals = (totals) => {
    const preferredOrder = ['efectivo', 'tarjeta', 'transferencia'];

    return Object.entries(totals)
        .map(([method, total]) => ({ method, total, ...getPaymentMethodDetails(method) }))
        .sort((a, b) => {
            const aIndex = preferredOrder.indexOf(a.method);
            const bIndex = preferredOrder.indexOf(b.method);
            if (aIndex !== -1 && bIndex !== -1) return aIndex - bIndex;
            if (aIndex !== -1) return -1;
            if (bIndex !== -1) return 1;
            return b.total - a.total;
        });
};

// Totales por método de pago para el modal de pagos
const paymentMethodTotals = computed(() => {
    const totals = (props.paymentMethods || []).reduce((acc, payment) => {
        const method = payment.method || 'default';
        acc[method] = (acc[method] || 0) + parseFloat(payment.total);
        return acc;
    }, {});

    return orderPaymentMethodTotals(totals);
});

// Breakdown by payment method and money origin for the expenses modal.
// Uses the backend aggregates (no row limit) instead of the detailed list
// (truncated to 1000 rows) so the totals always match the KPIs.
const expensesByMethod = computed(() => {
    const toTotalsObject = (items) => {
        const totals = {};
        (items || []).forEach((item) => {
            const method = item.method || 'default';
            totals[method] = (totals[method] || 0) + parseFloat(item.total);
        });
        return totals;
    };

    return {
        internal: orderPaymentMethodTotals(toTotalsObject(props.expensesByMethod.internal)),
        external: orderPaymentMethodTotals(toTotalsObject(props.expensesByMethod.external)),
    };
});

const getChannelDetails = (channel) => {
    const details = {
        punto_de_venta: { name: 'Punto de venta', icon: 'pi pi-shopping-cart', verb: 'Ventas realizadas' },
        tienda_en_linea: { name: 'Tienda en línea', icon: 'pi pi-mobile', verb: 'Ventas realizadas' },
        orden_de_servicio: { name: 'Orden de servicio', icon: 'pi pi-wrench', verb: 'Órdenes completadas' },
        cotizacion: { name: 'Cotización', icon: 'pi pi-file', verb: 'Cotizaciones aceptadas' },
        manual: { name: 'Manual', icon: 'pi pi-pencil', verb: 'Ventas registradas' },
        abono_a_saldo: { name: 'Abono a saldo', icon: 'pi pi-wallet', verb: 'Abonos recibidos' }
    };
    return details[channel] || { name: channel || 'Desconocido', icon: 'pi pi-question-circle', verb: 'Transacciones' };
};

const getTransactionStatusTagSeverity = (status) => {
    switch (status) {
        case 'completado': return 'success';
        case 'pendiente': return 'warn';
        case 'cancelado': return 'danger';
        case 'reembolsado': return 'info';
        case 'cambiado': return 'secondary';
        case 'apartado': return 'info';
        case 'por_entregar': return 'warn';
        case 'en_ruta': return 'info';
        case 'entregado_por_pagar': return 'warn';
        default: return 'secondary';
    }
};

// --- TESLA UI PASS-THROUGH (PT) CONFIGURATIONS ---
const dialogPt = {
    root: { class: 'overflow-hidden' },
    header: { class: 'px-6 py-5' },
    title: { class: 'text-lg font-medium tracking-tight m-0' },
    content: { class: 'p-6 lg:p-8' },
    closeButton: { class: 'transition-colors w-8 h-8 flex items-center justify-center' },
    closeButtonIcon: { class: '!text-sm' },
    mask: { class: 'backdrop-blur-sm' }
};

const dataTablePt = {
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-2xs uppercase tracking-widest font-bold py-4 px-4' },
    bodyRow: { class: 'transition-colors text-sm' },
    bodyCell: { class: 'py-4 px-4' },
    paginator: { root: { class: 'p-3' } }
};

const accordionPt = {
    root: { class: 'space-y-4' },
    panel: { class: 'overflow-hidden' },
    headerAction: { class: 'p-5 transition-colors flex items-center justify-between text-sm font-medium' },
    content: { class: 'p-5 pt-0' }
};

const tagPt = {
    root: { class: '!px-3 !py-1 !text-2xs !uppercase !tracking-widest !font-bold' }
};
</script>

<template>
    <!-- MODAL: Detalle de Ventas -->
    <Dialog v-model:visible="isSalesVisible" header="Detalle de ventas del periodo" modal class="w-full max-w-5xl mx-4" :pt="dialogPt">
        <Message v-if="detailedTransactions.length >= 1000" severity="secondary" variant="simple" size="small" class="mb-4">
            Mostrando hasta 1,000 ventas. Exporta el reporte para consultar el detalle completo del periodo.
        </Message>
        <DataTable :value="detailedTransactions" paginator :rows="15" sortMode="multiple"
            :multiSortMeta="[{ field: 'created_at', order: -1 }]" responsiveLayout="scroll" :pt="dataTablePt">
            <Column field="folio" header="Folio" sortable>
                <template #body="{ data }"> <span class="font-mono text-base dark:text-gray-400">{{ data.folio }}</span> </template>
            </Column>
            <Column field="created_at" header="Fecha" sortable>
                <template #body="{ data }"> <span class="text-base">{{ formatDateTime(data.created_at) }}</span> </template>
            </Column>
            <Column field="customer.name" header="Cliente" sortable>
                <template #body="{ data }"> <span class="font-medium">{{ data.customer?.name || 'Público general' }}</span> </template>
            </Column>
            <Column field="channel" header="Canal" sortable>
                <template #body="{ data }">
                    <div class="flex items-center gap-2">
                        <i :class="getChannelDetails(data.channel).icon" class="!text-2xs text-gray-400"></i>
                        <span class="text-base">{{ getChannelDetails(data.channel).name }}</span>
                    </div>
                </template>
            </Column>
            <Column field="total" header="Total" sortable>
                <template #body="{ data }"> <span class="text-lg font-light tracking-tight dark:text-white">{{ formatCurrency(data.total) }}</span> </template>
            </Column>
            <Column field="status" header="Estado" sortable>
                <template #body="{ data }"> <Tag :value="data.status" :severity="getTransactionStatusTagSeverity(data.status)" :pt="tagPt" /> </template>
            </Column>
            <template #empty>
                <div class="py-10 flex flex-col items-center justify-center text-center">
                    <i class="pi pi-inbox !text-3xl text-gray-400 mb-3"></i>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Sin registros</p>
                    <p class="text-xs text-gray-400 mt-1">No hay ventas registradas en este periodo.</p>
                </div>
            </template>
        </DataTable>
    </Dialog>

    <!-- MODAL: Detalle de Pagos -->
    <Dialog v-model:visible="isPaymentsVisible" header="Detalle de pagos recibidos" modal class="w-full max-w-5xl mx-4" :pt="dialogPt">
        <Message severity="info" variant="simple" size="small" class="mb-4">
            Los totales por método incluyen todos los pagos completados del periodo, incluso saldo a favor e intercambio. No incluye pagos de ventas canceladas, reembolsadas o cambiadas. La tabla muestra hasta 1,000 movimientos.
        </Message>
        <!-- Indicadores: total por método de pago -->
        <div v-if="paymentMethodTotals.length > 0" class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 mb-6">
            <div v-for="item in paymentMethodTotals" :key="item.method"
                class="border rounded-2xl p-5 flex flex-col gap-2"
                :class="item.cardClass">
                <div class="flex items-center gap-2">
                    <i :class="`${item.icon} ${item.textColor} !text-sm`"></i>
                    <span class="text-2xs uppercase tracking-widest font-bold m-0" :class="item.textColor">{{ item.name }}</span>
                </div>
                <p class="text-3xl font-light tracking-tight m-0" :class="item.textColor">{{ formatCurrency(item.total) }}</p>
            </div>
        </div>

        <DataTable :value="detailedPayments" paginator :rows="15" sortMode="multiple"
            :multiSortMeta="[{ field: 'payment_date', order: -1 }]" responsiveLayout="scroll" :pt="dataTablePt">
            <Column field="payment_date" header="Fecha" sortable>
                <template #body="{ data }"> <span class="text-base">{{ formatDateTime(data.payment_date) }}</span> </template>
            </Column>
            <Column field="transaction.folio" header="Venta folio" sortable>
                <template #body="{ data }"> <span class="font-mono text-base dark:text-gray-400">{{ data.transaction?.folio }}</span> </template>
            </Column>
            <Column field="transaction.customer.name" header="Cliente" sortable>
                <template #body="{ data }"> <span class="font-medium">{{ data.transaction?.customer?.name || 'Público general' }}</span> </template>
            </Column>
            <Column field="payment_method" header="Método" sortable>
                <template #body="{ data }">
                    <div class="flex flex-col gap-1">
                        <div class="flex items-center gap-2">
                            <i :class="`${getPaymentMethodDetails(data.payment_method).icon} ${getPaymentMethodDetails(data.payment_method).textColor} !text-base`"></i>
                            <span class="text-base">{{ getPaymentMethodDetails(data.payment_method).name }}</span>
                        </div>
                        <div v-if="(data.payment_method === 'tarjeta' || data.payment_method === 'transferencia') && data.bank_account"
                            class="text-2xs text-gray-500 dark:text-gray-500 uppercase tracking-widest flex items-center gap-1" v-tooltip.bottom="`${data.bank_account.bank_name}`">
                            <i class="pi pi-building !text-3xs"></i> {{ data.bank_account.account_name }}
                        </div>
                    </div>
                </template>
            </Column>
            <Column field="amount" header="Monto" sortable>
                <template #body="{ data }"> <span class="text-lg font-light tracking-tight dark:text-white">{{ formatCurrency(data.amount) }}</span> </template>
            </Column>
            <template #empty>
                <div class="py-10 flex flex-col items-center justify-center text-center">
                    <i class="pi pi-wallet !text-3xl text-gray-400 mb-3"></i>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Sin ingresos</p>
                    <p class="text-xs text-gray-400 mt-1">No hay pagos registrados en este periodo.</p>
                </div>
            </template>
        </DataTable>
    </Dialog>

    <!-- MODAL: Detalle de Gastos Totales -->
    <Dialog v-model:visible="isExpensesVisible" header="Detalle de gastos totales" modal class="w-full max-w-5xl mx-4" :pt="dialogPt">
        <!-- Resumen por origen del dinero -->
        <div class="grid grid-cols-2 gap-4 mb-6">
            <div class="bg-green-50 dark:bg-green-900/10 border border-green-100 dark:border-green-900/30 rounded-2xl p-5">
                <div class="flex items-center gap-2 mb-2">
                    <i class="pi pi-building !text-sm text-green-600 dark:text-green-400"></i>
                    <span class="text-2xs uppercase tracking-widest font-bold text-green-700 dark:text-green-400 m-0">Gastos de dinero del negocio</span>
                </div>
                <p class="text-3xl font-light tracking-tight text-green-700 dark:text-green-300 m-0 mb-3">{{ formatCurrency(internalExpensesTotal) }}</p>
                <div v-if="expensesByMethod.internal.length > 0" class="border-t border-green-200 dark:border-green-900/30 pt-3 space-y-2">
                    <div v-for="item in expensesByMethod.internal" :key="item.method" class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <i :class="`${item.icon} ${item.textColor} !text-xs`"></i>
                            <span class="text-2xs uppercase tracking-widest font-bold text-gray-600 dark:text-gray-400 m-0">{{ item.name }}</span>
                        </div>
                        <span class="text-sm font-medium tracking-tight text-gray-900 dark:text-white whitespace-nowrap">{{ formatCurrency(item.total) }}</span>
                    </div>
                </div>
            </div>
            <div class="bg-blue-50 dark:bg-blue-900/10 border border-blue-100 dark:border-blue-900/30 rounded-2xl p-5">
                <div class="flex items-center gap-2 mb-2">
                    <i class="pi pi-wallet !text-sm text-blue-600 dark:text-blue-400"></i>
                    <span class="text-2xs uppercase tracking-widest font-bold text-blue-700 dark:text-blue-400 m-0">Gastos de dinero externo</span>
                </div>
                <p class="text-3xl font-light tracking-tight text-blue-700 dark:text-blue-300 m-0 mb-3">{{ formatCurrency(externalExpensesTotal) }}</p>
                <div v-if="expensesByMethod.external.length > 0" class="border-t border-blue-200 dark:border-blue-900/30 pt-3 space-y-2">
                    <div v-for="item in expensesByMethod.external" :key="item.method" class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <i :class="`${item.icon} ${item.textColor} !text-xs`"></i>
                            <span class="text-2xs uppercase tracking-widest font-bold text-gray-600 dark:text-gray-400 m-0">{{ item.name }}</span>
                        </div>
                        <span class="text-sm font-medium tracking-tight text-gray-900 dark:text-white whitespace-nowrap">{{ formatCurrency(item.total) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <Message v-if="detailedExpenses.length >= 1000" severity="secondary" variant="simple" size="small" class="mb-4">
            Mostrando hasta 1,000 gastos. Los totales superiores se calculan sobre todos los gastos del periodo; exporta el reporte para el detalle completo.
        </Message>
        <DataTable :value="detailedExpenses" paginator :rows="10" sortMode="multiple"
            :multiSortMeta="[{ field: 'expense_date', order: -1 }]" responsiveLayout="scroll" :pt="dataTablePt">
            <Column field="folio" header="Folio" sortable>
                <template #body="{ data }"> <span class="font-mono text-base dark:text-gray-400">{{ data.folio }}</span> </template>
            </Column>
            <Column field="expense_date" header="Fecha" sortable>
                <template #body="{ data }"> <span class="text-base">{{ formatDate(data.expense_date) }}</span> </template>
            </Column>
            <Column field="category.name" header="Categoría" sortable>
                <template #body="{ data }"> <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">{{ data.category?.name }}</span> </template>
            </Column>
            <Column field="description" header="Descripción" style="max-width: 120px">
                <template #body="{ data }"> <span class="text-base dark:text-gray-300 truncate block max-w-[120px]" :title="data.description">{{ data.description }}</span> </template>
            </Column>
            <Column field="payment_method" header="Método de pago" sortable>
                <template #body="{ data }">
                    <div class="flex flex-col gap-1">
                        <div class="flex items-center gap-2">
                            <i :class="`${getPaymentMethodDetails(data.payment_method).icon} ${getPaymentMethodDetails(data.payment_method).textColor} !text-base`"></i>
                            <span class="text-base">{{ getPaymentMethodDetails(data.payment_method).name }}</span>
                        </div>
                        <div v-if="(data.payment_method === 'tarjeta' || data.payment_method === 'transferencia') && data.bank_account"
                            class="text-2xs text-gray-500 dark:text-gray-500 uppercase tracking-widest flex items-center gap-1" v-tooltip.bottom="`${data.bank_account.bank_name}`">
                            <i class="pi pi-building !text-3xs"></i> {{ data.bank_account.account_name }}
                        </div>
                    </div>
                </template>
            </Column>
            <Column field="is_external" header="Origen de dinero" sortable>
                <template #body="{ data }">
                    <Tag :value="getOriginLabel(data).label" :severity="getOriginLabel(data).severity" :pt="tagPt" class="capitalize" v-tooltip.top="getOriginLabel(data).tooltip">
                        <i :class="getOriginLabel(data).icon" class="mr-1"></i>
                    </Tag>
                </template>
            </Column>
            <Column field="amount" header="Monto" sortable>
                <template #body="{ data }"> <span class="text-lg font-light tracking-tight dark:text-white">{{ formatCurrency(data.amount) }}</span> </template>
            </Column>
            <template #empty>
                <div class="py-10 flex flex-col items-center justify-center text-center">
                    <i class="pi pi-receipt !text-3xl text-gray-400 mb-3"></i>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Sin egresos</p>
                    <p class="text-xs text-gray-400 mt-1">No hay gastos registrados en este periodo.</p>
                </div>
            </template>
        </DataTable>
    </Dialog>

    <!-- MODAL DE AYUDA -->
    <Dialog v-model:visible="isHelpVisible" header="Glosario de métricas financieras" modal class="w-full max-w-3xl mx-4" :pt="dialogPt">
        <Accordion value="0" :pt="accordionPt">

            <AccordionPanel value="0">
                <AccordionHeader>Ganancia</AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 text-sm leading-relaxed">
                        <p class="m-0 dark:text-gray-300"> Mide la <span class="font-bold text-gray-900 dark:text-white">utilidad bruta</span> de los productos vendidos: lo que cobraste menos lo que te costó cada pieza. </p>
                        <div class="bg-white dark:bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] rounded-2xl p-4 text-center">
                            <p class="font-mono text-sm tracking-tight text-teal-600 dark:text-teal-400 m-0">
                                (Venta de productos) - (Costo de productos)
                            </p>
                        </div>
                        <div>
                            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-2">Utilidad para el negocio</p>
                            <p class="m-0 mb-2">Responde a la pregunta: <span class="font-medium text-gray-900 dark:text-white">"¿Cuánto me deja realmente lo que vendo?"</span>.</p>
                            <ul class="list-disc pl-5 m-0 space-y-1 dark:text-gray-400">
                                <li> Usa el costo registrado en cada producto para calcular el margen de las piezas vendidas. </li>
                                <li> Los servicios no se incluyen porque no tienen costo de compra. </li>
                                <li> Si un producto no tiene costo, se toma como cero y la ganancia se muestra más alta de lo real: actualiza sus costos en el catálogo. </li>
                                <li> Los gastos operativos se muestran en la tarjeta de gastos y en el margen de utilidad del negocio. </li>
                            </ul>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <AccordionPanel value="3">
                <AccordionHeader>% Margen de utilidad</AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 text-sm leading-relaxed">
                        <p class="m-0 dark:text-gray-300"> Indica qué porcentaje de tus ventas se convierte en ganancia del negocio. </p>
                        <div class="bg-white dark:bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] rounded-2xl p-4 text-center">
                            <p class="font-mono text-sm tracking-tight text-orange-600 dark:text-orange-400 m-0">
                                (Ganancia del negocio / Ventas totales) * 100
                            </p>
                        </div>
                        <div>
                            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-2">Ejemplo</p>
                            <p class="m-0 mb-2"> Si vendes $1,000 y gastas $800 con dinero del negocio, tu ganancia es $200. Tu margen es del <span class="font-bold text-gray-900 dark:text-white">20%</span>. Significa que de cada peso que vendes, te quedas con 20 centavos de ganancia. </p>
                            <p class="m-0"> Si además pagaste $100 con dinero externo, tu ganancia total baja, pero esta métrica se enfoca en los gastos pagados con dinero del negocio. La tarjeta secundaria muestra el margen actual y su comparación con el periodo anterior. </p>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <AccordionPanel value="1">
                <AccordionHeader>Pagos recibidos y gastos del negocio</AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 text-sm leading-relaxed">
                        <p class="m-0 dark:text-gray-300"> Compara el <span class="font-bold text-gray-900 dark:text-white">dinero que cobraste</span> contra el <span class="font-bold text-gray-900 dark:text-white">dinero que gastaste</span> para operar en el periodo. </p>
                        <div class="bg-white dark:bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] rounded-2xl p-4 text-center">
                            <p class="font-mono text-sm tracking-tight text-green-600 dark:text-green-400 m-0">
                                (Pagos recibidos) - (Gastos del negocio)
                            </p>
                        </div>
                        <div>
                            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-2">Utilidad para el negocio</p>
                            <p class="m-0 mb-2">Responde a la pregunta: <span class="font-medium text-gray-900 dark:text-white">"¿Tengo dinero para operar y pagar mis cuentas?"</span>.</p>
                            <ul class="list-disc pl-5 m-0 space-y-1 dark:text-gray-400">
                                <li> Los pagos recibidos incluyen saldo a favor e intercambio: liquidan ventas, aunque no representen dinero nuevo. </li>
                                <li> Los gastos del negocio son los pagados desde caja o cuentas bancarias; los gastos con dinero externo se muestran aparte. </li>
                                <li> Un negocio puede ser rentable y aun así quedarse sin liquidez si los clientes no pagan a tiempo. </li>
                            </ul>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <AccordionPanel value="2">
                <AccordionHeader>Ticket promedio</AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 text-sm leading-relaxed">
                        <p class="m-0 dark:text-gray-300"> Mide cuánto gasta un cliente en promedio en cada transacción que realiza. </p>
                        <div class="bg-white dark:bg-[#232323] border border-gray-100 dark:border-[#3a3a3a] rounded-2xl p-4 text-center">
                            <p class="font-mono text-sm tracking-tight text-blue-600 dark:text-blue-400 m-0">
                                (Ventas totales) / (Número total de ventas)
                            </p>
                        </div>
                        <div>
                            <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-2">Utilidad para el negocio</p>
                            <p class="m-0 mb-2">Responde a la pregunta: <span class="font-medium text-gray-900 dark:text-white">"¿Cuánto gastan mis clientes en promedio por compra?"</span>.</p>
                            <ul class="list-disc pl-5 m-0 space-y-1 dark:text-gray-400">
                                <li> Es un indicador clave para el crecimiento. Aumentar el ticket promedio (con estrategias de upselling o paquetes) puede ser más fácil que conseguir nuevos clientes. </li>
                                <li> Te ayuda a entender el poder adquisitivo de tus clientes y a probar el impacto de nuevas estrategias de precios o promociones. </li>
                            </ul>
                        </div>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <AccordionPanel value="4">
                <AccordionHeader>Ventas, pagos y gastos</AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 text-sm leading-relaxed">
                        <ul class="list-disc pl-5 m-0 space-y-2 dark:text-gray-400">
                            <li><span class="font-bold text-gray-900 dark:text-white">Ventas totales:</span> ventas válidas del periodo. No incluyen ventas canceladas, reembolsadas ni cambiadas.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Total de pagos:</span> pagos completados de ventas válidas. Incluye saldo a favor e intercambio, aunque no representen dinero nuevo.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Total de gastos:</span> gastos pagados con dinero del negocio (caja o cuentas bancarias).</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Gastos externos:</span> gastos pagados con dinero personal. Se muestran aparte y no afectan el flujo del negocio.</li>
                        </ul>
                    </div>
                </AccordionContent>
            </AccordionPanel>

            <AccordionPanel value="5">
                <AccordionHeader>Comparación de periodos</AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 text-sm leading-relaxed">
                        <p class="m-0 dark:text-gray-300">Cada tarjeta compara el periodo seleccionado con un periodo anterior equivalente:</p>
                        <ul class="list-disc pl-5 m-0 space-y-1 dark:text-gray-400">
                            <li><span class="font-bold text-gray-900 dark:text-white">Día:</span> contra el día anterior.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Semana:</span> contra la semana anterior.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Mes:</span> contra el mes anterior.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Año:</span> contra el año anterior.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Personalizado:</span> contra un periodo de la misma duración inmediatamente anterior.</li>
                        </ul>
                    </div>
                </AccordionContent>
            </AccordionPanel>
            <AccordionPanel value="6">
                <AccordionHeader>Tendencias, listas y mapa de calor</AccordionHeader>
                <AccordionContent>
                    <div class="space-y-4 text-sm leading-relaxed">
                        <ul class="list-disc pl-5 m-0 space-y-2 dark:text-gray-400">
                            <li><span class="font-bold text-gray-900 dark:text-white">Gráficas de tendencia:</span> muestran el monto vendido, el número de tickets y la ganancia por día. Los periodos de un solo día se agrupan por hora y los mayores a un mes, por mes.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Lo más vendido:</span> suma las piezas de cada producto (incluidas sus variantes) y ordena de mayor a menor.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Ventas por categoría:</span> reparte el total vendido entre las categorías de tus productos; los productos sin categoría se agrupan como "Sin categoría".</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Tus mejores clientes:</span> ordena a los clientes por monto comprado. Si cobras sin asignar cliente, verás cuántas ventas quedaron sin nombre.</li>
                            <li><span class="font-bold text-gray-900 dark:text-white">Cuándo vendes más:</span> mapa de calor de lunes a domingo entre 8 a.m. y 8 p.m.; la intensidad del naranja representa el monto vendido.</li>
                        </ul>
                        <p class="m-0 dark:text-gray-400"> Todas las tarjetas usan ventas válidas del periodo (sin canceladas, reembolsadas ni cambiadas) y respetan la sucursal seleccionada. </p>
                    </div>
                </AccordionContent>
            </AccordionPanel>

        </Accordion>
    </Dialog>
</template>