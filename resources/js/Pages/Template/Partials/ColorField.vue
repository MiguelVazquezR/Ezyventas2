<script setup>
import { computed } from 'vue';

/**
 * A color of the document: the picker and the hexadecimal field are one value,
 * so the merchant can either pick or type it and the template always stores
 * `#RRGGBB` —the format the print views write into their inline styles.
 */
const props = defineProps({
    modelValue: { type: String, default: '#000000' },
    label: { type: String, default: '' },
    id: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);

const toHex = (value) => String(value ?? '').replace('#', '').toUpperCase();

const hex = computed({
    get: () => toHex(props.modelValue) || '000000',
    set: (value) => emit('update:modelValue', `#${toHex(value)}`),
});

const picker = computed({
    get: () => `#${hex.value}`,
    set: (value) => {
        hex.value = value;
    },
});
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label v-if="label" :for="id" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
            {{ label }}
        </label>
        <div class="flex items-center gap-2">
            <ColorPicker v-model="picker" format="hex" aria-label="Elegir color" />
            <InputText :id="id" v-model="hex" class="w-24 font-mono uppercase" maxlength="6" />
        </div>
    </div>
</template>
