<script setup>
import { computed, ref } from 'vue';
import { menuPt } from './pt';

/**
 * Quick filters packed into a popup menu. The trigger shows the active option,
 * so the toolbar keeps one compact row instead of a full pill track that eats
 * the horizontal space reserved for search.
 */
// Two root nodes (trigger + menu): fallthrough attributes go to the trigger.
defineOptions({ inheritAttrs: false });

const props = defineProps({
    /** [{ label: 'Todos', value: 'all' }, ...] */
    options: { type: Array, default: () => [] },
    modelValue: { type: [String, Number], default: null },
});

const emit = defineEmits(['update:modelValue']);

const menu = ref();

const activeOption = computed(() =>
    props.options.find((option) => option.value === props.modelValue),
);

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
        v-bind="$attrs"
        :label="activeOption ? activeOption.label : 'Filtro rápido'"
        icon="pi pi-chevron-down"
        iconPos="right"
        severity="secondary"
        outlined
        aria-haspopup="true"
        aria-controls="quick-filter-menu"
        :pt="{ label: { class: 'max-w-32 sm:max-w-[14rem] truncate' } }"
        v-tooltip.bottom="'Cambiar filtro rápido'"
        @click="toggle"
    />
    <Menu id="quick-filter-menu" ref="menu" :model="items" :popup="true" :pt="menuPt" />
</template>
