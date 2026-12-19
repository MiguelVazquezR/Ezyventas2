<script setup>
defineProps({
    selectedRange: { type: String, default: 'month' },
    dates: { type: Array, default: () => [] },
    periodLabel: { type: String, default: '' },
    branches: { type: Array, default: () => [] },
    selectedBranchId: { type: Number, default: null },
    isExporting: { type: Boolean, default: false },
    showExport: { type: Boolean, default: true },
});

const emit = defineEmits(['preset-change', 'shift', 'custom-range-change', 'branch-change', 'export']);

const presets = [
    { label: 'Hoy', value: 'day' },
    { label: 'Semana', value: 'week' },
    { label: 'Mes', value: 'month' },
    { label: 'Año', value: 'year' },
    { label: 'Personalizado', value: 'custom' },
];
</script>

<template>
    <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-1 bg-white dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-full p-1">
                <Button
                    icon="pi pi-chevron-left"
                    text
                    rounded
                    aria-label="Periodo anterior"
                    @click="emit('shift', -1)"
                    class="!w-8 !h-8"
                />

                <Select
                    :model-value="selectedRange"
                    :options="presets"
                    option-label="label"
                    option-value="value"
                    aria-label="Periodo del reporte"
                    class="!w-auto !min-w-28"
                    :pt="{
                        root: { class: '!bg-transparent !border-0 !shadow-none !rounded-full' },
                        label: { class: '!text-sm !font-medium !pl-2 !pr-1' },
                        panel: { class: '!min-w-44' },
                    }"
                    @update:modelValue="emit('preset-change', $event)"
                >
                    <template #dropdownicon>
                        <i class="pi pi-calendar !text-xs text-gray-500"></i>
                    </template>
                </Select>

                <Button
                    icon="pi pi-chevron-right"
                    text
                    rounded
                    aria-label="Periodo siguiente"
                    @click="emit('shift', 1)"
                    class="!w-8 !h-8"
                />
            </div>

            <span class="text-sm text-gray-500 dark:text-gray-400">{{ periodLabel }}</span>

            <DatePicker
                v-if="selectedRange === 'custom'"
                :model-value="dates"
                selection-mode="range"
                date-format="dd/mm/yy"
                show-icon
                icon-display="input"
                aria-label="Rango de fechas personalizado"
                class="!w-64"
                :pt="{
                    input: {
                        root: {
                            class: '!rounded-full !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !text-sm',
                        },
                    },
                }"
                @update:modelValue="emit('custom-range-change', $event)"
            />
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Select
                v-if="branches.length > 1"
                :model-value="selectedBranchId"
                :options="branches"
                option-label="name"
                option-value="id"
                aria-label="Sucursal del reporte"
                class="!w-56"
                :pt="{
                    root: {
                        class: '!rounded-full !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !text-sm',
                    },
                }"
                @update:modelValue="emit('branch-change', $event)"
            >
                <template #dropdownicon>
                    <i class="pi pi-shop !text-xs text-gray-500"></i>
                </template>
            </Select>

            <div
                v-else-if="branches.length === 1"
                class="flex items-center gap-2 rounded-full border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#232323] px-4 py-2 text-sm text-gray-700 dark:text-gray-300"
            >
                <i class="pi pi-shop !text-xs text-gray-500"></i>
                {{ branches[0].name }}
            </div>

            <Button
                v-if="showExport"
                label="Exportar"
                icon="pi pi-file-excel"
                severity="secondary"
                :loading="isExporting"
                class="!rounded-full !text-sm !font-semibold"
                @click="emit('export')"
            />
        </div>
    </div>
</template>
