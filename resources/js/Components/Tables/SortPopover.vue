<script setup>
import { computed, ref } from 'vue';
import { menuPt } from './pt';

/**
 * Compact "Ordenar" trigger for phones and tablets, where the DataTable columns
 * (and therefore its sort headers) are hidden behind the card list.
 */
// The component renders two root nodes (trigger + menu), so the fallthrough
// attributes have to be forwarded manually to the trigger button.
defineOptions({ inheritAttrs: false });

const props = defineProps({
    /** [{ label: 'Más recientes', value: 'created_at:desc' }, ...] */
    options: { type: Array, default: () => [] },
    modelValue: { type: String, default: '' },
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
        v-bind="$attrs"
        icon="pi pi-sort-alt"
        severity="secondary"
        outlined
        aria-haspopup="true"
        aria-controls="sort-menu"
        v-tooltip.bottom="'Ordenar'"
        @click="toggle"
    />
    <Menu id="sort-menu" ref="menu" :model="items" :popup="true" :pt="menuPt" />
</template>
