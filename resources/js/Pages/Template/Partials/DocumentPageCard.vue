<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import {
    DOCUMENT_FONT_OPTIONS,
    MARGIN_PRESETS,
    ORIENTATION_OPTIONS,
    PAGE_SIZE_OPTIONS,
    printableArea,
} from '@/Support/printing/documentMetrics';

/**
 * Sheet of the document. The size, the orientation and the margins are not
 * cosmetic: they decide how much room the content has before it spills to a
 * second page, so the preview below follows them.
 */
const props = defineProps({
    config: { type: Object, required: true },
    /** Page profile computed by the page. */
    profile: { type: Object, required: true },
});

const area = computed(() => printableArea(props.profile, props.config.margins));

/** Presets plus the value the template already had, if it is not one of them. */
const marginOptions = computed(() => {
    const stored = String(props.config.margins ?? '').trim();
    const known = MARGIN_PRESETS.some((preset) => preset.value === stored);

    return known || stored === '' ? MARGIN_PRESETS : [...MARGIN_PRESETS, { value: stored, label: stored }];
});

const sheetSummary = computed(
    () => `${props.profile.label} · ${props.profile.widthMm} × ${props.profile.heightMm} mm`,
);

const areaSummary = computed(
    () => `${area.value.widthMm.toFixed(1)} × ${area.value.heightMm.toFixed(1)} mm de área útil`,
);
</script>

<template>
    <FormSectionCard title="Hoja" description="Elige el tamaño del papel y cuánto espacio dejan los márgenes.">
        <div class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Tamaño *</span>
                    <SelectButton v-model="config.pageSize" :options="PAGE_SIZE_OPTIONS" option-label="label"
                        option-value="value" :allow-empty="false" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Orientación *</span>
                    <SelectButton v-model="config.orientation" :options="ORIENTATION_OPTIONS" option-label="label"
                        option-value="value" :allow-empty="false" />
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <label for="document-margins"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Márgenes *</label>
                    <Select id="document-margins" v-model="config.margins" :options="marginOptions"
                        option-label="label" option-value="value" editable fluid />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="document-font"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Tipografía</label>
                    <Select id="document-font" v-model="config.fontFamily" :options="DOCUMENT_FONT_OPTIONS"
                        option-label="label" option-value="value" fluid />
                </div>
            </div>

            <div class="rounded-2xl border border-gray-200 px-3 py-2.5 dark:border-[#3a3a3a]">
                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    {{ sheetSummary }}
                </p>
                <ul class="m-0 mt-1.5 flex list-none flex-col gap-1 p-0 text-xs text-gray-600 dark:text-gray-400">
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        {{ areaSummary }} con los márgenes actuales.
                    </li>
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        Si el contenido no cabe, la impresión continúa en otra hoja en vez de cortarse.
                    </li>
                    <li class="flex items-start gap-1.5">
                        <i class="pi pi-check !text-3xs text-accent-green-strong mt-0.5" aria-hidden="true"></i>
                        Los márgenes aceptan medidas de CSS: 1.5cm, 20px o 10mm.
                    </li>
                </ul>
            </div>
        </div>
    </FormSectionCard>
</template>
