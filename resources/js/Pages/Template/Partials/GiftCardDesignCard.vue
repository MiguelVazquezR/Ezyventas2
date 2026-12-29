<script setup>
import { computed } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import ColorField from './ColorField.vue';
import {
    GIFT_CARD_COLOR_KEYS,
    GIFT_CARD_ORNAMENTS,
    GIFT_CARD_PALETTES,
    GIFT_CARD_PATTERNS,
    matchesGiftCardPalette,
} from '@/Support/printing/giftCardDesign';

/**
 * Artwork of the gift card: the three colors, the ornament and the background.
 *
 * The card writes nothing but these five values, so the merchant designs it
 * here and the preview next to the form paints exactly what the point of sale
 * will print. A ready-made palette sets the three colors at once; editing any
 * of them by hand simply stops matching its palette.
 */
const props = defineProps({
    form: { type: Object, required: true },
});

const config = computed(() => props.form.content.config);

const selectedPalette = computed({
    get: () => GIFT_CARD_PALETTES.find((palette) => matchesGiftCardPalette(config.value, palette))?.value ?? null,
    set: (value) => {
        const palette = GIFT_CARD_PALETTES.find((item) => item.value === value);

        if (!palette) {
            return;
        }

        GIFT_CARD_COLOR_KEYS.forEach((key) => {
            config.value[key] = palette[key];
        });
    },
});

const colorFields = [
    { key: 'from', label: 'Color inicial *' },
    { key: 'to', label: 'Color final *' },
    { key: 'accent', label: 'Color del adorno *' },
];
</script>

<template>
    <FormSectionCard title="Diseño de la tarjeta"
        description="Elige los colores, el adorno y el fondo con los que se pinta la tarjeta de regalo.">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-2">
                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Paleta</span>
                <SelectButton v-model="selectedPalette" :options="GIFT_CARD_PALETTES" option-label="label"
                    option-value="value" :allow-empty="false" fluid>
                    <template #option="slotProps">
                        <span class="flex items-center justify-center gap-2 text-2xs font-bold uppercase tracking-widest">
                            <span class="flex h-4 w-4 shrink-0 overflow-hidden rounded-full ring-1 ring-inset ring-black/10"
                                aria-hidden="true">
                                <span class="h-full w-1/2" :style="{ background: slotProps.option.from }"></span>
                                <span class="h-full w-1/2" :style="{ background: slotProps.option.to }"></span>
                            </span>
                            {{ slotProps.option.label }}
                        </span>
                    </template>
                </SelectButton>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                <div v-for="field in colorFields" :key="field.key" class="flex min-w-0 flex-col gap-1.5">
                    <ColorField :id="`gift-card-${field.key}`" v-model="config[field.key]" :label="field.label" />
                    <Message v-if="form.errors[`content.config.${field.key}`]" severity="error" variant="simple"
                        size="small">
                        {{ form.errors[`content.config.${field.key}`] }}
                    </Message>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="gift-card-ornament"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Adorno *
                    </label>
                    <Select id="gift-card-ornament" v-model="config.ornament" :options="GIFT_CARD_ORNAMENTS"
                        option-label="label" option-value="value" placeholder="Elige un adorno" fluid />
                    <Message v-if="form.errors['content.config.ornament']" severity="error" variant="simple"
                        size="small">
                        {{ form.errors['content.config.ornament'] }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="gift-card-pattern"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Patrón de fondo *
                    </label>
                    <Select id="gift-card-pattern" v-model="config.pattern" :options="GIFT_CARD_PATTERNS"
                        option-label="label" option-value="value" placeholder="Elige un patrón" fluid />
                    <Message v-if="form.errors['content.config.pattern']" severity="error" variant="simple"
                        size="small">
                        {{ form.errors['content.config.pattern'] }}
                    </Message>
                </div>
            </div>

            <Message v-if="form.errors.type" severity="error" variant="simple" size="small">
                {{ form.errors.type }}
            </Message>
        </div>
    </FormSectionCard>
</template>
