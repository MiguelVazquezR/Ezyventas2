<script setup>
import { computed, nextTick, ref } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import BarcodeScannerModal from '@/Components/Scanner/BarcodeScannerModal.vue';
import { DETAIL_ATTRIBUTE, formatCurrency, isManualVariant, variantImageKey, variantPrice, variantTitle } from './variantMatrix';

const props = defineProps({
    visible: { type: Boolean, default: false },
    form: { type: Object, required: true },
    variantId: { type: String, default: null },
    existingImages: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['update:visible', 'update:variantId']);

// Wide screens keep the dialog centered; on phones it slides from the bottom so
// one combination at a time stays readable.
const isWideScreen = useMediaQuery('(min-width: 640px)');

const dialogVisible = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

const dialogPosition = computed(() => (isWideScreen.value ? 'center' : 'bottom'));

const dialogStyle = computed(() => (isWideScreen.value ? { width: '34rem' } : { width: '100%' }));

const variants = computed(() => props.form.variants_matrix ?? []);

const index = computed(() => variants.value.findIndex((variant) => variant._localId === props.variantId));

const current = computed(() => (index.value === -1 ? null : variants.value[index.value]));

const isFirst = computed(() => index.value <= 0);

const isLast = computed(() => index.value === variants.value.length - 1);

// Sequential navigation: capture a batch of combinations without closing.
const goTo = (target) => {
    const next = variants.value[target];

    if (next) {
        emit('update:variantId', next._localId);
    }
};

const price = computed(() => (current.value ? variantPrice(current.value) : null));

const basePrice = computed(() => {
    const base = Number(props.form.selling_price);

    return Number.isFinite(base) && base > 0 ? base : 0;
});

// The backend stores a modifier relative to the product price, never the price.
const setPrice = (value) => {
    if (!current.value) {
        return;
    }

    current.value.final_price = value ?? null;

    const relativeToBase = basePrice.value > 0 && current.value.final_price !== null;

    current.value.selling_price_modifier = relativeToBase ? Number(current.value.final_price) - basePrice.value : 0;
};

const priceHint = computed(() => {
    if (!current.value) {
        return '';
    }

    if (basePrice.value === 0) {
        return 'Aún no defines el precio al público del producto.';
    }

    if (price.value === null) {
        return `El producto se vende en ${formatCurrency(basePrice.value)}.`;
    }

    const difference = price.value - basePrice.value;

    if (difference === 0) {
        return 'Igual al precio al público del producto.';
    }

    return difference > 0
        ? `${formatCurrency(difference)} más que el precio al público.`
        : `${formatCurrency(Math.abs(difference))} menos que el precio al público.`;
});

const fieldError = (field) => {
    if (index.value === -1) {
        return null;
    }

    return props.form.errors?.[`variants_matrix.${index.value}.${field}`] ?? null;
};

// --- Foto, SKU y ubicación ---
const isScannerVisible = ref(false);

const uploadRef = ref(null);

// Cada combinación guarda su propia foto: la clave sale de sus atributos, así
// la imagen se encuentra igual al crear y al editar el producto.
const imageKey = computed(() => (current.value ? variantImageKey(current.value) : null));

const pendingImage = computed(() => {
    const key = imageKey.value;

    return key ? props.form.variant_images?.[key] ?? null : null;
});

const storedImage = computed(() => {
    const key = imageKey.value;

    return key ? props.existingImages?.[key] ?? null : null;
});

const imagePreview = computed(() => pendingImage.value?.objectURL ?? storedImage.value?.original_url ?? null);

const onImageSelect = (event) => {
    const file = event.files?.[0];
    const key = imageKey.value;

    if (!file || !key) {
        return;
    }

    if (Array.isArray(props.form.variant_images)) {
        props.form.variant_images = {};
    }

    props.form.variant_images ??= {};
    props.form.variant_images[key] = file;

    // El selector nativo se vacía para que el mismo archivo se pueda volver a elegir.
    nextTick(() => uploadRef.value?.clear());
};

const removeImage = () => {
    const key = imageKey.value;

    if (!key) {
        return;
    }

    delete props.form.variant_images?.[key];

    if (storedImage.value) {
        props.form.deleted_media_ids ??= [];

        if (!props.form.deleted_media_ids.includes(storedImage.value.id)) {
            props.form.deleted_media_ids.push(storedImage.value.id);
        }
    }

    nextTick(() => uploadRef.value?.clear());
};

// La cámara decodifica un código y lo deja en el SKU de la combinación.
const handleScannedSku = (code) => {
    if (current.value) {
        current.value.sku = String(code ?? '').trim();
    }

    isScannerVisible.value = false;
};

const priceTiers = computed(() => props.form.price_tiers ?? []);
</script>

<template>
    <Dialog v-model:visible="dialogVisible" modal :position="dialogPosition" :style="dialogStyle" :draggable="false"
        dismissableMask>
        <template #header="{ headerId }">
            <div :id="headerId" class="flex min-w-0 flex-col">
                <p class="m-0 truncate text-lg font-semibold text-gray-900 dark:text-white">
                    {{ current ? variantTitle(current) : 'Combinación' }}
                </p>
                <p class="m-0 mt-0.5 text-2xs uppercase tracking-widest font-bold text-gray-500">
                    Combinación {{ index + 1 }} de {{ variants.length }}
                </p>
            </div>
        </template>

        <div v-if="current" class="flex flex-col gap-6">
            <div v-if="isManualVariant(current)" class="flex flex-col gap-1.5">
                <label for="variant-name" class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                    Nombre de la variante
                </label>
                <InputText id="variant-name" v-model="current.attributes[DETAIL_ATTRIBUTE]" fluid
                    placeholder="Ej: Playera roja talla M" />
            </div>

            <section class="flex flex-col gap-1.5">
                <div class="flex flex-wrap items-baseline justify-between gap-1">
                    <label for="variant-price" class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                        Precio de venta
                    </label>
                    <span class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Precio con IVA</span>
                </div>

                <InputNumber id="variant-price" :modelValue="current.final_price" mode="currency" currency="MXN"
                    locale="es-MX" :min="0" size="large" fluid placeholder="$0.00"
                    @update:model-value="setPrice" />

                <p class="m-0 text-xs text-gray-500 dark:text-gray-400">{{ priceHint }}</p>

                <Message v-if="fieldError('selling_price_modifier')" severity="error" variant="simple" size="small">
                    {{ fieldError('selling_price_modifier') }}
                </Message>
            </section>

            <section class="flex flex-col gap-1.5">
                <label for="variant-stock" class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                    Existencias
                </label>
                <InputNumber id="variant-stock" v-model="current.current_stock" :min="0" :minFractionDigits="0"
                    :maxFractionDigits="0" fluid />
                <p class="m-0 text-xs text-gray-500 dark:text-gray-400">
                    Piezas disponibles de esta combinación en tu sucursal.
                </p>

                <Message v-if="fieldError('current_stock')" severity="error" variant="simple" size="small">
                    {{ fieldError('current_stock') }}
                </Message>
            </section>

            <section class="flex flex-col gap-3">
                <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Identificación</p>

                <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                    <div
                        class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-dashed border-gray-300 bg-product-image dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                        <img v-if="imagePreview" :src="imagePreview" alt="" class="h-full w-full object-cover" />
                        <i v-else class="pi pi-image !text-lg text-gray-400" aria-hidden="true"></i>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="m-0 truncate text-sm font-medium text-gray-900 dark:text-white">
                            Foto de esta variante
                        </p>
                        <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            Solo se muestra en esta combinación. Puedes dejarla sin foto.
                        </p>
                    </div>

                    <FileUpload ref="uploadRef" mode="basic" :auto="false" accept="image/*" chooseLabel="Foto"
                        class="shrink-0" @select="onImageSelect">
                        <template #filelabel>
                            <span class="text-xs text-gray-500 dark:text-gray-400">
                                {{ imagePreview ? 'Foto lista' : 'Sin foto' }}
                            </span>
                        </template>
                    </FileUpload>

                    <Button v-if="imagePreview" type="button" icon="pi pi-times" text rounded severity="danger"
                        aria-label="Quitar foto" @click="removeImage" />
                </div>

                <Message v-if="form.errors.variant_images" severity="error" variant="simple" size="small">
                    {{ form.errors.variant_images }}
                </Message>

                <div class="flex flex-col gap-1.5">
                    <label for="variant-sku" class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                        Código SKU
                    </label>
                    <div class="flex items-center gap-2">
                        <InputText id="variant-sku" v-model="current.sku" fluid class="flex-1"
                            placeholder="Ej: PLAY-ROJA-M" />
                        <Button type="button" icon="pi pi-camera" severity="secondary" outlined rounded
                            aria-label="Escanear código con la cámara" v-tooltip.top="'Escanear con la cámara'"
                            @click="isScannerVisible = true" />
                    </div>

                    <Message v-if="fieldError('sku')" severity="error" variant="simple" size="small">
                        {{ fieldError('sku') }}
                    </Message>
                </div>
            </section>

            <Accordion :multiple="true">
                <AccordionPanel value="inventory">
                    <AccordionHeader>Inventario avanzado</AccordionHeader>
                    <AccordionContent>
                        <div class="grid grid-cols-2 gap-3 pt-1">
                            <div class="flex flex-col gap-1.5">
                                <label for="variant-min-stock"
                                    class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                    Stock mínimo
                                </label>
                                <InputNumber id="variant-min-stock" v-model="current.min_stock" :min="0"
                                    :minFractionDigits="0" :maxFractionDigits="0" fluid />
                                <Message v-if="fieldError('min_stock')" severity="error" variant="simple" size="small">
                                    {{ fieldError('min_stock') }}
                                </Message>
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <label for="variant-max-stock"
                                    class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                    Stock máximo
                                </label>
                                <InputNumber id="variant-max-stock" v-model="current.max_stock" :min="0"
                                    :minFractionDigits="0" :maxFractionDigits="0" fluid />
                                <Message v-if="fieldError('max_stock')" severity="error" variant="simple" size="small">
                                    {{ fieldError('max_stock') }}
                                </Message>
                            </div>

                            <div class="col-span-2 flex flex-col gap-1.5">
                                <label for="variant-location"
                                    class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                                    Ubicación
                                </label>
                                <InputText id="variant-location" v-model="current.location" fluid
                                    placeholder="Ej: Pasillo 3" />
                                <Message v-if="fieldError('location')" severity="error" variant="simple" size="small">
                                    {{ fieldError('location') }}
                                </Message>
                            </div>
                        </div>
                    </AccordionContent>
                </AccordionPanel>

                <AccordionPanel value="wholesale">
                    <AccordionHeader>Mayoreo</AccordionHeader>
                    <AccordionContent>
                        <p v-if="priceTiers.length === 0" class="m-0 text-sm text-gray-500 dark:text-gray-400">
                            Sin niveles de mayoreo: todas las combinaciones usan el precio al público.
                        </p>

                        <ul v-else class="m-0 flex list-none flex-col gap-1.5 p-0">
                            <li v-for="(tier, tierIndex) in priceTiers" :key="tierIndex"
                                class="flex items-center justify-between gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <span>Desde {{ tier.min_quantity }} piezas</span>
                                <span class="font-semibold text-gray-900 dark:text-white">
                                    {{ formatCurrency(tier.price) }}
                                </span>
                            </li>
                        </ul>

                        <p class="m-0 mt-3 text-xs text-gray-500 dark:text-gray-400">
                            Los niveles se aplican al producto completo y se editan en la tarjeta de precios.
                        </p>
                    </AccordionContent>
                </AccordionPanel>
            </Accordion>
        </div>

        <template #footer>
            <div class="flex w-full items-center justify-between gap-2">
                <div class="flex items-center gap-1">
                    <Button type="button" icon="pi pi-chevron-left" text rounded :disabled="isFirst"
                        aria-label="Combinación anterior" @click="goTo(index - 1)" />
                    <span class="text-xs text-gray-500 tabular-nums dark:text-gray-400">
                        {{ index + 1 }} de {{ variants.length }}
                    </span>
                    <Button type="button" icon="pi pi-chevron-right" text rounded :disabled="isLast"
                        aria-label="Siguiente combinación" @click="goTo(index + 1)" />
                </div>

                <Button type="button" label="Listo" icon="pi pi-check" @click="dialogVisible = false" />
            </div>
        </template>

        <BarcodeScannerModal v-model:visible="isScannerVisible" @detected="handleScannedSku" />
    </Dialog>
</template>

