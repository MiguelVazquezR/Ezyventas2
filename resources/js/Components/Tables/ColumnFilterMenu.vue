<script setup>
import { computed, ref } from 'vue';
import { menuPt } from './pt';

/**
 * Header filter used by sortable columns (for example "Categoría"), so the
 * column itself hides the filter options. Built on the PrimeVue Menu.
 */
const props = defineProps({
    /** [{ label: 'Todas las categorías', value: null }, ...] */
    options: { type: Array, default: () => [] },
    modelValue: { type: [String, Number], default: null },
    tooltip: { type: String, default: 'Filtrar columna' },
});

const emit = defineEmits(['update:modelValue']);

const menu = ref();

const items = computed(() =>
    props.options.map((option) => ({
        label: option.label,
        icon: option.value === props.modelValue ? 'pi pi-check' : 'pi pi-minus',
        command: () => emit('update:modelValue', option.value),
    })),
);

const toggle = (event) => menu.value.toggle(event);
</script>

<template>
    <Button
        text
        rounded
        size="small"
        :class="[
            '!w-6 !h-6 !p-0 !text-gray-500 transition-colors',
            modelValue ? '!text-accent-orange-strong' : '',
        ]"
        :icon="modelValue ? 'pi pi-filter-fill' : 'pi pi-filter'"
        aria-haspopup="true"
        @click.stop="toggle"
        v-tooltip.top="tooltip"
    />
    <Menu ref="menu" :model="items" :popup="true" :pt="menuPt" />
</template>
