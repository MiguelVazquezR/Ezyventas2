<script setup>
import { router } from '@inertiajs/vue3';
import { TEMPLATE_TYPE_OPTIONS } from '@/Support/printing/templateTypes';

/**
 * Type of the template being created.
 *
 * A merchant who opened the ticket editor by mistake does not have to go back to
 * the list: picking another type here opens its editor straight away. The
 * navigation keeps no local state on purpose, so the new editor starts with the
 * defaults of its own document instead of the data typed for the previous one.
 */
const props = defineProps({
    modelValue: { type: String, required: true },
});

const options = TEMPLATE_TYPE_OPTIONS;

const switchType = (type) => {
    if (!type || type === props.modelValue) {
        return;
    }

    router.get(route('print-templates.create', { type }), {}, { preserveState: false });
};
</script>

<template>
    <div
        class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white px-4 py-3 dark:border-[#3a3a3a] dark:bg-[#232323]">
        <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-accent-blue-soft">
            <i class="pi pi-arrow-right-arrow-left !text-sm text-accent-blue-strong" aria-hidden="true"></i>
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <label for="template-type-switcher"
                class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                Tipo de plantilla
            </label>
            <Select id="template-type-switcher" :model-value="modelValue" :options="options" option-label="label"
                option-value="value" size="small" fluid @update:model-value="switchType" />
        </div>
    </div>
</template>
