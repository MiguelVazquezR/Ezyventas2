<script setup>
import { computed } from 'vue';
import EmptyState from './EmptyState.vue';

/**
 * Mobile counterpart of the DataTable: same data, one card per row, plus the
 * PrimeVue Paginator at the bottom so paging behaves exactly like the table.
 */
const props = defineProps({
    items: { type: Array, default: () => [] },
    /** Laravel paginator (`products`, `customers`, ...). */
    paginator: { type: Object, default: null },
    rowsPerPageOptions: { type: Array, default: () => [20, 50, 100, 200] },
    currentPageReportTemplate: { type: String, default: '{first}-{last} de {totalRecords}' },
    emptyIcon: { type: String, default: 'pi pi-inbox' },
    emptyTitle: { type: String, default: 'Sin resultados' },
    emptyMessage: { type: String, default: 'No hay registros que coincidan con la búsqueda actual.' },
});

defineEmits(['page']);

const total = computed(() => props.paginator?.total ?? 0);
const perPage = computed(() => props.paginator?.per_page ?? 20);
const first = computed(() => ((props.paginator?.current_page ?? 1) - 1) * perPage.value);
</script>

<template>
    <div class="md:hidden flex flex-col gap-3">
        <div
            v-for="item in items"
            :key="item.id"
            class="bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border p-3.5 transition-colors"
        >
            <slot name="item" :item="item" />
        </div>

        <div
            v-if="!items.length"
            class="bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border"
        >
            <slot name="empty">
                <EmptyState :icon="emptyIcon" :title="emptyTitle" :message="emptyMessage" />
            </slot>
        </div>

        <Paginator
            v-if="paginator && total > 0"
            :rows="perPage"
            :totalRecords="total"
            :rowsPerPageOptions="rowsPerPageOptions"
            :first="first"
            template="FirstPageLink PrevPageLink CurrentPageReport NextPageLink LastPageLink"
            :currentPageReportTemplate="currentPageReportTemplate"
            @page="$emit('page', $event)"
        />
    </div>
</template>
