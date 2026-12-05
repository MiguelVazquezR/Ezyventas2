<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    visible: Boolean,
});

const emit = defineEmits(['update:visible']);

// The two categories the admin panel already understands (see Admin/Suggestions).
const feedbackTypes = [
    { label: 'Sugerencia', value: 'feature', icon: 'pi pi-lightbulb' },
    { label: 'Reporte de errores', value: 'bug', icon: 'pi pi-exclamation-triangle' },
];

const form = useForm({
    category: 'feature',
    description: '',
});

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
            header: { class: 'px-6 py-5' },
            content: { class: 'px-6 py-5' }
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

        <form class="space-y-5" @submit.prevent="submit">
            <div>
                <span class="block text-2xs uppercase tracking-widest font-bold text-gray-500 mb-2">
                    Tipo de mensaje *
                </span>
                <SelectButton
                    v-model="form.category"
                    :options="feedbackTypes"
                    optionLabel="label"
                    optionValue="value"
                    :allow-empty="false"
                    fluid
                >
                    <template #option="slotProps">
                        <span class="flex items-center justify-center gap-2 text-2xs font-bold uppercase">
                            <i :class="slotProps.option.icon + ' !text-xs'"></i>
                            {{ slotProps.option.label }}
                        </span>
                    </template>
                </SelectButton>

                <Message v-if="form.errors.category" severity="error" variant="simple" size="small" class="mt-1">
                    {{ form.errors.category }}
                </Message>
            </div>

            <div>
                <label for="feedback-description" class="block text-2xs uppercase tracking-widest font-bold text-gray-500 mb-2">
                    {{ form.category === 'bug' ? 'Describe el error que encontraste *' : 'Describe tu idea para Ezyventas *' }}
                </label>
                <Textarea
                    id="feedback-description"
                    v-model="form.description"
                    rows="5"
                    autoResize
                    class="w-full !rounded-2xl !text-sm !py-3 transition-colors"
                    :placeholder="form.category === 'bug'
                        ? 'Cuéntanos qué intentabas hacer y qué salió mal'
                        : 'Cuéntanos cómo te gustaría que funcionara'"
                />

                <Message v-if="form.errors.description" severity="error" variant="simple" size="small" class="mt-1">
                    {{ form.errors.description }}
                </Message>
            </div>

            <div class="flex items-center justify-end gap-3 pt-5 border-t border-gray-200 dark:border-[#3a3a3a]">
                <Button
                    type="button"
                    label="Cancelar"
                    severity="secondary"
                    text
                    class="!uppercase !tracking-widest !text-2xs !font-bold"
                    @click="closeDialog"
                />
                <Button
                    type="submit"
                    label="Enviar mensaje"
                    icon="pi pi-send"
                    :loading="form.processing"
                    class="!rounded-full !uppercase !tracking-widest !text-2xs !font-bold !px-6 !py-3"
                />
            </div>
        </form>
    </Dialog>
</template>
