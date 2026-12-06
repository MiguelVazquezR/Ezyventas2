<script setup>
import { nextTick } from 'vue';
import InputNumber from 'primevue/inputnumber';

/**
 * PrimeVue InputNumber only writes the model on blur, Enter, spinner clicks and
 * paste: while typing it just fires `input`. Every form that recalculates
 * amounts on the fly (cash count difference, change due, subtotals) needs the
 * parsed value on each keystroke, so this wrapper forwards it as soon as it
 * changes.
 *
 * It is registered as the app-wide `InputNumber` through the Vite resolver, so
 * templates keep using the PrimeVue API: every prop and event falls through.
 *
 * The model is bound straight through to the inner input on purpose: PrimeVue
 * renders the text from its own value, and Vue rewrites the `value` property of
 * the input on every re-render (Vue's `patchProps` always forwards it, even when
 * it did not change). A live emit re-renders the parent on each keystroke, so if
 * the inner input kept a frozen value the text would be reset to the amount the
 * field had before typing, the caret would jump to the end and further digits
 * would land on the cents and be dropped. Keeping the value in sync makes that
 * re-render a no-op.
 */
defineOptions({ inheritAttrs: false });

defineProps({
    modelValue: { type: [Number, String], default: null },
});

const emit = defineEmits(['update:modelValue']);

const toNumber = (value) => {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const parsed = Number(value);

    return Number.isNaN(parsed) ? null : parsed;
};

/**
 * A partial entry such as "$15.5" is formatted as "$15.50" by PrimeVue, and that
 * reformat moves the caret to the end, where the next digit is dropped by the
 * decimals limit. Writing the text the cashier actually typed and its caret back
 * right after the re-render keeps typing untouched; PrimeVue still normalises
 * the field on blur, Enter and spinner clicks.
 */
const keepTypedText = (event) => {
    const target = event?.originalEvent?.target;

    if (target?.tagName !== 'INPUT' || target.selectionStart === null) {
        return;
    }

    const typedText = target.value;
    const selectionStart = target.selectionStart;
    const selectionEnd = target.selectionEnd;

    nextTick(() => {
        if (target.value === typedText) {
            return;
        }

        target.value = typedText;
        target.setSelectionRange(
            Math.min(selectionStart, typedText.length),
            Math.min(selectionEnd, typedText.length),
        );
    });
};

const handleInput = (event) => {
    emit('update:modelValue', toNumber(event?.value));
    keepTypedText(event);
};

const handleModelUpdate = (value) => emit('update:modelValue', toNumber(value));
</script>

<template>
    <InputNumber v-bind="$attrs" :model-value="modelValue"
        @update:model-value="handleModelUpdate" @input="handleInput" />
</template>

