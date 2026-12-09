<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { LABEL_DPI_OPTIONS, LABEL_SIZE_PRESETS } from '@/Support/printing/labelMetrics';

/**
 * Paper of the label. Nothing here is cosmetic: the size decides how many
 * characters fit before the text is cut and the resolution decides how many dots
 * the printer uses for that same millimetre, so the preview follows both.
 */
const props = defineProps({
    config: { type: Object, required: true },
    /** Label profile computed by the page, with its dots ready. */
    profile: { type: Object, required: true },
});

const emit = defineEmits(['apply']);

const dpiOptions = LABEL_DPI_OPTIONS.map((dpi) => ({ value: dpi, label: `${dpi} dpi` }));

const matchesPreset = (preset) =>
    Number(props.config.width) === preset.width && Number(props.config.height) === preset.height;

const dotsSummary = computed(
    () => `${props.profile.widthDots} × ${props.profile.heightDots} puntos a ${props.profile.dpi} dpi`,
);
</script>

<template>
    <FormSectionCard title="Etiqueta" description="Define el tamaño del papel y la resolución de la impresora.">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-1.5">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Medidas usuales</span>
                <div class="flex flex-wrap gap-1.5">
                    <Button v-for="preset in LABEL_SIZE_PRESETS" :key="preset.label" :label="preset.label"
                        size="small" severity="secondary" :outlined="!matchesPreset(preset)"
                        @click="emit('apply', preset)" />
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="flex flex-col gap-1.5">
                    <label for="label-width"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Ancho (mm) *</label>
                    <InputNumber id="label-width" v-model="config.width" fluid :min="10" :max="300" :step="1"
                        :min-fraction-digits="0" :max-fraction-digits="1" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="label-height"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Alto (mm) *</label>
                    <InputNumber id="label-height" v-model="config.height" fluid :min="10" :max="300" :step="1"
                        :min-fraction-digits="0" :max-fraction-digits="1" />
                </div>
            </div>

            <div class="flex flex-col gap-1.5">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Resolución *</span>
                <SelectButton v-model="config.dpi" :options="dpiOptions" option-label="label" option-value="value"
                    :allow-empty="false" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1">
                    {{ dotsSummary }}: la impresora reparte esos puntos en los milímetros de la etiqueta.
                </p>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="label-gap" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Separación entre etiquetas
                </label>
                <InputNumber id="label-gap" v-model="config.gap" fluid suffix=" mm" :min="0" :max="10"
                    :step="0.5" :max-fraction-digits="1" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Espacio en blanco que hay entre una etiqueta y la siguiente en el rollo.
                </p>
            </div>

            <div class="rounded-2xl border border-gray-200 px-3 py-2.5 dark:border-[#3a3a3a]">
                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Cómo imprime esta etiqueta</p>
                <ul class="m-0 mt-1.5 flex list-none flex-col gap-1 p-0 text-xs text-gray-600 dark:text-gray-400">
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        El texto va en una sola línea: si no cabe, la impresora lo corta en el borde.
                    </li>
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        Las barras usan módulos de 2 puntos y el QR los puntos de su magnificación.
                    </li>
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        Las imágenes se ajustan al ancho de la etiqueta.
                    </li>
                </ul>
            </div>
        </div>
    </FormSectionCard>
</template>
