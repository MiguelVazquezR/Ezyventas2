<script setup>
import { inputPt } from './pt';
import QuickFilterMenu from './QuickFilterMenu.vue';
import SortPopover from './SortPopover.vue';

/**
 * Search + quick filter pills + filters trigger. When rows are selected the
 * whole bar is replaced by the contextual bulk actions row (PrimeVue switches
 * the content instead of stacking a second bar).
 */
defineProps({
    search: { type: String, default: '' },
    placeholder: { type: String, default: 'Buscar...' },
    /** [{ label: 'Todos', value: 'all' }, ...] */
    tabs: { type: Array, default: () => [] },
    activeTab: { type: [String, Number], default: null },
    filterCount: { type: Number, default: 0 },
    /** [{ label: 'Más recientes', value: 'created_at:desc' }, ...] */
    sortOptions: { type: Array, default: () => [] },
    sortValue: { type: String, default: '' },
    selectedCount: { type: Number, default: 0 },
    showFilters: { type: Boolean, default: true },
});

defineEmits(['update:search', 'update:activeTab', 'update:sortValue', 'open-filters', 'clear-selection']);
</script>

<template>
    <div
        class="bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border p-2.5 md:p-3"
    >
        <!-- Acciones masivas: sustituyen la barra de búsqueda mientras haya selección -->
        <div v-if="selectedCount > 0" class="flex flex-wrap items-center gap-2">
            <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">
                {{ selectedCount }} seleccionados
            </span>

            <div class="flex flex-wrap items-center gap-2">
                <slot name="bulk" />
            </div>

            <Button
                label="Cancelar"
                severity="secondary"
                text
                size="small"
                class="ml-auto"
                @click="$emit('clear-selection')"
            />
        </div>

        <div v-else class="flex flex-col lg:flex-row lg:items-center gap-2.5">
            <div class="flex items-center gap-2 w-full lg:w-[28%] lg:shrink-0 min-w-0">
                <IconField iconPosition="left" class="w-full min-w-0">
                    <InputIcon class="pi pi-search !text-sm" />
                    <InputText
                        :modelValue="search"
                        :placeholder="placeholder"
                        :pt="inputPt"
                        class="!pl-10"
                        @update:modelValue="$emit('update:search', $event)"
                    />
                </IconField>

                <!-- Acción compacta pegada al buscador (por ejemplo el escáner de cámara en móvil) -->
                <slot name="search-trailing" />
            </div>

            <div class="flex items-center gap-2 w-full lg:w-auto lg:flex-1 min-w-0">
                <QuickFilterMenu
                    v-if="tabs.length"
                    :options="tabs"
                    :modelValue="activeTab"
                    class="shrink-0"
                    @update:modelValue="$emit('update:activeTab', $event)"
                />

                <div class="flex items-center gap-2 shrink-0 ml-auto">
                    <SortPopover
                        v-if="sortOptions.length"
                        :options="sortOptions"
                        :modelValue="sortValue"
                        class="lg:!hidden"
                        @update:modelValue="$emit('update:sortValue', $event)"
                    />

                    <Button
                        v-if="showFilters"
                        icon="pi pi-filter"
                        label="Filtros"
                        severity="secondary"
                        outlined
                        :badge="filterCount > 0 ? String(filterCount) : undefined"
                        @click="$emit('open-filters')"
                    />
                </div>
            </div>

            <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2 shrink-0">
                <slot name="actions" />
            </div>
        </div>
    </div>
</template>
