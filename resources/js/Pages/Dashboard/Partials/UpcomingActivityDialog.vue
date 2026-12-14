<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import UpcomingActivityTable from './UpcomingActivityTable.vue';

/**
 * Single panel for the two date driven lists of the dashboard (layaways and
 * deliveries). The data is fetched on open so the page payload stays small;
 * the type decides the endpoint, the columns and the filter row.
 */
const props = defineProps({
    visible: { type: Boolean, default: false },
    type: { type: String, default: 'layaways' },
});

const emit = defineEmits(['update:visible']);

const isLoading = ref(false);
const items = ref([]);
const typeFilter = ref('todos');
const customerFilter = ref(null);

const typeFilterOptions = [
    { label: 'Todos', value: 'todos' },
    { label: 'Créditos', value: 'credito' },
    { label: 'Apartados', value: 'apartado' },
];

const isLayaways = computed(() => props.type === 'layaways');

const title = computed(() => (isLayaways.value ? 'Vencimientos próximos' : 'Próximas entregas'));

const dialogPt = {
    root: { class: '!rounded-3xl !border !border-gray-200 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323]' },
    header: { class: '!pb-0' },
    title: { class: '!text-base !font-semibold' },
    content: { class: '!pt-4' },
};

const visibleModel = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

// Filtros de cliente construidos con los clientes que aparecen en la lista,
// así el selector nunca ofrece opciones sin resultados.
const customerOptions = computed(() => {
    const seen = new Map();

    items.value.forEach((item) => {
        const value = item.customer_id ?? 'general';

        if (!seen.has(value)) {
            seen.set(value, { label: item.customer_name || 'Público en general', value });
        }
    });

    return Array.from(seen.values()).sort((a, b) => a.label.localeCompare(b.label, 'es'));
});

const filteredItems = computed(() => {
    if (!isLayaways.value) {
        return items.value;
    }

    return items.value.filter((item) => {
        const matchesType = typeFilter.value === 'todos' || item.type === typeFilter.value;
        const matchesCustomer = !customerFilter.value || (item.customer_id ?? 'general') === customerFilter.value;

        return matchesType && matchesCustomer;
    });
});

const load = async () => {
    isLoading.value = true;
    items.value = [];
    typeFilter.value = 'todos';
    customerFilter.value = null;

    try {
        const endpoint = isLayaways.value ? 'dashboard.expiring-layaways' : 'dashboard.upcoming-deliveries';
        const response = await axios.get(route(endpoint));
        items.value = response.data;
    } catch (error) {
        console.error('Failed to load the upcoming activity list:', error);
    } finally {
        isLoading.value = false;
    }
};

watch(() => props.visible, (isVisible) => {
    if (isVisible) {
        load();
    }
});
</script>

<template>
    <Dialog v-model:visible="visibleModel" :header="title" modal :style="{ width: '55rem' }"
        :breakpoints="{ '960px': '75vw', '640px': '95vw' }" :pt="dialogPt">
        <div v-if="isLoading" class="flex flex-col items-center justify-center gap-3 py-12">
            <i class="pi pi-spinner-dotted !text-2xl text-gray-400 animate-spin" aria-hidden="true"></i>
            <span class="text-sm text-gray-500 dark:text-gray-400">Cargando información…</span>
        </div>

        <div v-else-if="items.length > 0" class="flex flex-col gap-4">
            <div
                class="flex items-start gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                <i class="pi pi-info-circle mt-0.5 !text-sm text-gray-500" aria-hidden="true"></i>
                <p class="m-0 text-sm text-gray-600 dark:text-gray-400">
                    <template v-if="isLayaways">
                        Selecciona el folio para revisar detalles, aplicar extensiones o gestionar la cancelación.
                    </template>
                    <template v-else>
                        Selecciona el folio para verificar la ruta, contactar al destinatario o registrar la entrega.
                    </template>
                </p>
            </div>

            <div v-if="isLayaways" class="flex flex-col gap-3 sm:flex-row">
                <SelectButton v-model="typeFilter" :options="typeFilterOptions" optionLabel="label"
                    optionValue="value" :allowEmpty="false" />
                <div class="w-full sm:w-72">
                    <Select v-model="customerFilter" :options="customerOptions" optionLabel="label"
                        optionValue="value" placeholder="Todos los clientes" showClear filter fluid />
                </div>
            </div>

            <UpcomingActivityTable :key="typeFilter + '-' + (customerFilter ?? 'all')" :items="filteredItems"
                :is-layaways="isLayaways" />
        </div>

        <div v-else class="flex flex-col items-center gap-2 py-12 text-center">
            <span
                class="flex h-10 w-10 items-center justify-center rounded-xl bg-accent-green-soft text-accent-green-strong">
                <i class="pi pi-check !text-base" aria-hidden="true"></i>
            </span>
            <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">Todo en orden</p>
            <p class="m-0 text-xs text-gray-500 dark:text-gray-400">
                <template v-if="isLayaways">No se detectaron vencimientos en el rango de alerta.</template>
                <template v-else>No hay entregas programadas para los próximos días.</template>
            </p>
        </div>
    </Dialog>
</template>
