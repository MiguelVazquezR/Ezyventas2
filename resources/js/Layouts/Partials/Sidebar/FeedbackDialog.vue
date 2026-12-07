<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    visible: Boolean,
});

const emit = defineEmits(['update:visible']);

const MAX_DESCRIPTION_LENGTH = 2000;
const MIN_DESCRIPTION_LENGTH = 10;

// Categories the admin panel already understands (see Admin/Suggestions).
const feedbackTypes = [
    { label: 'Función', value: 'feature' },
    { label: 'Mejora', value: 'improvement' },
    { label: 'Problema', value: 'bug' },
    { label: 'Otro', value: 'other' },
];

const form = useForm({
    category: 'feature',
    description: '',
});

const descriptionLength = computed(() => (form.description || '').length);

// The backend rejects messages shorter than ten characters, so the send button
// stays disabled until the text is long enough.
const canSubmit = computed(() => form.description.trim().length >= MIN_DESCRIPTION_LENGTH);

const descriptionPlaceholder = computed(() => (form.category === 'bug'
    ? 'Cuéntanos qué intentabas hacer y qué salió mal'
    : 'Cuéntanos qué necesitas o cómo te gustaría que funcionara'));

// Every opening starts clean so a cancelled message is never resent by accident.
watch(() => props.visible, (isOpen) => {
    if (isOpen) {
        form.clearErrors();
        return;
    }

    form.reset();
});

const closeDialog = () => emit('update:visible', false);

const submit = () => {
    if (!canSubmit.value) return;

    form.post(route('suggestions.store'), {
        preserveScroll: true,
        onSuccess: () => closeDialog(),
    });
};
</script>

<template>
    <Dialog
        :visible="visible"
        @update:visible="emit('update:visible', $event)"
        modal
        class="w-full max-w-lg"
        :breakpoints="{ '1199px': '75vw', '575px': '92vw' }"
        :pt="{
            root: { class: 'overflow-hidden' },
            header: { class: 'px-6 pt-5 pb-4' },
            content: { class: '!p-0' }
        }"
    >
        <template #header>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-accent-orange-soft flex items-center justify-center flex-shrink-0">
                    <i class="pi pi-lightbulb text-accent-orange-strong !text-base"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-lg font-medium text-gray-900 dark:text-white tracking-tight m-0">Tu opinión nos ayuda</h2>
                    <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ideas y reportes del sistema</p>
                </div>
            </div>
        </template>

        <form class="flex flex-col" @submit.prevent="submit">
            <div class="flex flex-col px-6 py-5">
                <!-- Segmented control: the preset paints the track gray and lifts only the selected pill. -->
                <SelectButton
                    v-model="form.category"
                    :options="feedbackTypes"
                    optionLabel="label"
                    optionValue="value"
                    :allow-empty="false"
                    fluid
                    :pt="{
                        root: { class: '!flex !w-full !gap-1 !rounded-full !bg-gray-100 dark:!bg-[#1a1a1a] !border-none !p-1' },
                        pcToggleButton: {
                            root: { class: '!flex-1 !rounded-full !border-none !shadow-none !py-2 !px-2' },
                            label: { class: '!text-sm' }
                        }
                    }"
                />

                <Message v-if="form.errors.category" severity="error" variant="simple" size="small" class="mt-2">
                    {{ form.errors.category }}
                </Message>

                <div class="mt-5">
                    <label for="feedback-description" class="block text-sm font-medium text-gray-900 dark:text-white mb-2">
                        Tu mensaje
                    </label>
                    <Textarea
                        id="feedback-description"
                        v-model="form.description"
                        rows="7"
                        :maxlength="MAX_DESCRIPTION_LENGTH"
                        class="w-full resize-y !rounded-2xl !px-4 !py-3 !text-sm !leading-relaxed !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-200 dark:!border-[#3a3a3a] hover:!border-gray-300 dark:hover:!border-[#4a4a4a] focus:!border-accent-orange focus:!ring-0 transition-colors"
                        :placeholder="descriptionPlaceholder"
                    />

                    <div class="mt-2 flex items-center justify-between gap-2 min-h-4">
                        <p class="text-2xs tabular-nums text-gray-500 m-0">
                            {{ descriptionLength }}/{{ MAX_DESCRIPTION_LENGTH }}
                        </p>
                        <p v-if="descriptionLength > 0 && !canSubmit" class="text-2xs text-gray-500 m-0">
                            Escribe al menos {{ MIN_DESCRIPTION_LENGTH }} caracteres
                        </p>
                    </div>

                    <Message v-if="form.errors.description" severity="error" variant="simple" size="small" class="mt-1">
                        {{ form.errors.description }}
                    </Message>
                </div>
            </div>

            <div class="flex gap-3 border-t border-gray-200 dark:border-[#3a3a3a] px-6 py-4">
                <Button
                    type="button"
                    label="Cancelar"
                    severity="secondary"
                    outlined
                    class="flex-1 !rounded-xl !py-2.5"
                    @click="closeDialog"
                />
                <Button
                    type="submit"
                    label="Enviar"
                    :disabled="!canSubmit"
                    :loading="form.processing"
                    class="flex-1 !rounded-xl !py-2.5"
                />
            </div>
        </form>
    </Dialog>
</template>
