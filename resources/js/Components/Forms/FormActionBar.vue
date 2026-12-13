<script setup>
/**
 * Sticky action bar used on top of every merchant facing form. Height is fixed
 * (h-14) so it does not grow while scrolling, and the explicit width keeps the
 * lateral bleed (-mx-3) from creating a horizontal scrollbar. The -mt-4 aligns
 * it right below the app topbar so it does not jump 16px when it sticks.
 */
defineProps({
    title: { type: String, required: true },
    dirty: { type: Boolean, default: false },
    processing: { type: Boolean, default: false },
    submitLabel: { type: String, required: true },
    submitLabelCompact: { type: String, default: 'Guardar' },
    cancelLabel: { type: String, default: 'Cancelar' },
    submitDisabled: { type: Boolean, default: false },
    // The bar is centred on the form below it, so both share the same width.
    maxWidthClass: { type: String, default: 'max-w-3xl' },
});

const emit = defineEmits(['submit', 'cancel']);
</script>

<template>
    <div
        class="sticky top-16 z-30 -mx-3 -mt-4 mb-4 w-[calc(100%+1.5rem)] border-b border-gray-200 bg-page px-3 dark:border-[#3a3a3a]">
        <div class="mx-auto flex h-14 items-center justify-between gap-2" :class="maxWidthClass">
            <div class="flex min-w-0 items-center gap-2">
                <span class="h-2 w-2 shrink-0 rounded-full"
                    :class="dirty ? 'bg-accent-orange animate-pulse' : 'bg-accent-green'" aria-hidden="true"></span>
                <h1 class="m-0 truncate text-base font-semibold text-gray-900 sm:text-lg dark:text-white">
                    {{ title }}
                </h1>
                <Tag v-if="dirty" value="Sin guardar" severity="warn" class="hidden shrink-0 sm:inline-flex" />
            </div>

            <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                <Button type="button" :label="cancelLabel" icon="pi pi-times" text severity="secondary"
                    @click="emit('cancel')" />

                <div class="hidden sm:flex">
                    <Button type="button" :label="submitLabel" icon="pi pi-check" :loading="processing"
                        :disabled="submitDisabled" @click="emit('submit')" />
                </div>

                <div class="flex sm:hidden">
                    <Button type="button" :label="submitLabelCompact" icon="pi pi-check" :loading="processing"
                        :disabled="submitDisabled" @click="emit('submit')" />
                </div>
            </div>
        </div>
    </div>
</template>
