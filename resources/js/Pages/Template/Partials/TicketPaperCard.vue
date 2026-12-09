<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import { PAPER_WIDTH_OPTIONS, paperProfile } from '@/Support/printing/paperMetrics';

/**
 * Paper of the ticket. The width is not cosmetic: it decides how many
 * characters fit per line (48 at 80 mm, 32 at 58 mm), so the preview updates
 * with it and the merchant sees the same cut the printer will make.
 */
const props = defineProps({
    config: { type: Object, required: true },
});

const profile = computed(() => paperProfile(props.config.paperWidth));
</script>

<template>
    <FormSectionCard title="Papel" description="Define cuántos caracteres caben en cada renglón.">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-1.5">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Ancho del rollo *
                </span>
                <SelectButton v-model="config.paperWidth" :options="PAPER_WIDTH_OPTIONS" option-label="label"
                    option-value="value" :allow-empty="false" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1">
                    {{ profile.chars }} caracteres por línea · {{ profile.printableMm }} mm útiles de
                    {{ profile.paperMm }} mm.
                </p>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="template-feed-lines" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Espacio antes del corte
                </label>
                <InputNumber id="template-feed-lines" v-model="config.feedLines" :min="0" :max="10" show-buttons
                    placeholder="0" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    Renglones en blanco que avanza el papel después del último dato.
                </p>
            </div>

            <div class="rounded-2xl border border-gray-200 px-3 py-2.5 dark:border-[#3a3a3a]">
                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Cómo imprime esta plantilla</p>
                <ul class="m-0 mt-1.5 flex list-none flex-col gap-1 p-0 text-xs text-gray-600 dark:text-gray-400">
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        Letra de 1.5 mm de ancho: los textos se cortan solos al llegar al borde.
                    </li>
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        Las imágenes siempre salen centradas al ancho del papel.
                    </li>
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        El ticket cierra con la leyenda ** ezyventas.com **.
                    </li>
                </ul>
            </div>
        </div>
    </FormSectionCard>
</template>
