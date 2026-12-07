<script setup>
import { computed, ref, watch } from 'vue';
import { useConfirm } from 'primevue/useconfirm';
import FormSectionCard from './FormSectionCard.vue';
import DisclosurePills from './DisclosurePills.vue';

const props = defineProps({
    form: { type: Object, required: true },
    attributeDefinitions: { type: Array, default: () => [] },
});

const emit = defineEmits(['open-attributes']);

const confirm = useConfirm();

let localIdCounter = 0;

const openPills = ref([]);

const imagePills = [{ key: 'images', label: 'Fotos por variante' }];

const isEnabled = computed(() => props.form.product_type === 'variant');

const enableVariants = () => {
    props.form.product_type = 'variant';
};

const disableVariants = () => {
    props.form.product_type = 'simple';
    props.form.variants_matrix = [];
    props.form.variant_images = {};
};

const categoryAttributes = computed(() => {
    if (!props.form.category_id) {
        return [];
    }

    return props.attributeDefinitions.filter((attribute) => attribute.category_id == props.form.category_id);
});

const selectedAttributeValues = ref({});

const getOptions = (attribute) => {
    if (!attribute || !attribute.options) {
        return [];
    }

    return attribute.options.map((option) => option.value);
};

// Al cambiar de categoría las selecciones anteriores dejan de ser válidas.
watch(() => props.form.category_id, (value, oldValue) => {
    if (oldValue !== null) {
        selectedAttributeValues.value = {};
    }
});

watch(categoryAttributes, (currentAttributes) => {
    const validNames = currentAttributes.map((attribute) => attribute.name);

    Object.keys(selectedAttributeValues.value).forEach((name) => {
        if (!validNames.includes(name)) {
            delete selectedAttributeValues.value[name];
        }
    });
});

const generateMatrix = () => {
    const keys = Object.keys(selectedAttributeValues.value).filter(
        (key) => selectedAttributeValues.value[key].length > 0,
    );

    if (keys.length === 0) {
        return;
    }

    const arrays = keys.map((key) => selectedAttributeValues.value[key].map((value) => ({ [key]: value })));
    const cartesian = arrays.reduce((accumulator, current) => accumulator.flatMap((combination) => current.map((item) => ({ ...combination, ...item }))), [{}]);

    props.form.variants_matrix = cartesian.map((combination) => {
        const existing = props.form.variants_matrix.find((variant) => {
            const existingKeys = Object.keys(variant.attributes);

            if (existingKeys.length !== keys.length) {
                return false;
            }

            return existingKeys.every((key) => variant.attributes[key] === combination[key]);
        });

        if (existing) {
            return existing;
        }

        return {
            _localId: `gen_${localIdCounter++}`,
            attributes: combination,
            sku: '',
            location: '',
            selling_price_modifier: 0,
            final_price: props.form.selling_price || 0,
            current_stock: 0,
            min_stock: null,
            max_stock: null,
        };
    });

    first.value = 0;
    variantSearch.value = '';
};

const addManualVariant = () => {
    props.form.variants_matrix.unshift({
        _localId: `new_${localIdCounter++}`,
        attributes: { Detalle: '' },
        sku: '',
        location: '',
        selling_price_modifier: 0,
        final_price: props.form.selling_price || 0,
        current_stock: 0,
        min_stock: null,
        max_stock: null,
    });
};

const removeVariant = (variant) => {
    confirm.require({
        header: 'Eliminar variante',
        message: '¿Eliminar esta variante de la lista?',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => {
            const index = props.form.variants_matrix.indexOf(variant);

            if (index !== -1) {
                props.form.variants_matrix.splice(index, 1);
            }
        },
    });
};

const updateModifier = (variant, finalPrice) => {
    variant.selling_price_modifier = (finalPrice || 0) - (props.form.selling_price || 0);
};

// El precio base manda: al cambiarlo se recalculan los precios finales de la matriz.
watch(() => props.form.selling_price, (newPrice) => {
    props.form.variants_matrix.forEach((variant) => {
        variant.final_price = (newPrice || 0) + Number(variant.selling_price_modifier || 0);
    });
});

const variantSearch = ref('');
const first = ref(0);
const rows = ref(10);

const filteredVariants = computed(() => {
    if (!variantSearch.value.trim()) {
        return props.form.variants_matrix;
    }

    const term = variantSearch.value.toLowerCase().trim();

    return props.form.variants_matrix.filter((variant) => {
        const attributes = Object.values(variant.attributes).join(' ').toLowerCase();
        const sku = (variant.sku || '').toLowerCase();

        return attributes.includes(term) || sku.includes(term);
    });
});

const paginatedVariants = computed(() => filteredVariants.value.slice(first.value, first.value + rows.value));

const onPage = (event) => {
    first.value = event.first;
    rows.value = event.rows;
};

watch(variantSearch, () => {
    first.value = 0;
});

// --- Fotos por variante: solo para atributos marcados con "requiere imagen" ---
const imagePreviews = ref({});

const attributesRequiringImages = computed(() =>
    categoryAttributes.value.filter((attribute) => attribute.requires_image),
);

const requiredVariantImagesList = computed(() => {
    const list = [];

    attributesRequiringImages.value.forEach((attribute) => {
        const uniqueValues = new Set();

        props.form.variants_matrix.forEach((variant) => {
            if (variant.attributes && variant.attributes[attribute.name]) {
                uniqueValues.add(variant.attributes[attribute.name]);
            }
        });

        uniqueValues.forEach((value) => {
            list.push({ attribute: attribute.name, value, key: `${attribute.name}_${value}` });
        });
    });

    return list;
});

watch(requiredVariantImagesList, (currentList) => {
    const validKeys = currentList.map((item) => item.key);

    Object.keys(props.form.variant_images || {}).forEach((key) => {
        if (!validKeys.includes(key)) {
            delete props.form.variant_images[key];
            delete imagePreviews.value[key];
        }
    });
}, { deep: true });

const onVariantImageSelect = (event, key) => {
    const file = event.files?.[0];

    if (!file) {
        return;
    }

    if (Array.isArray(props.form.variant_images)) {
        props.form.variant_images = {};
    }

    props.form.variant_images[key] = file;
    imagePreviews.value[key] = file.objectURL || null;
};

const removeVariantImage = (key) => {
    delete props.form.variant_images[key];
    delete imagePreviews.value[key];
};
</script>

<template>
    <FormSectionCard title="Variantes"
        description="Solo si el producto tiene tallas, colores u otra opción que cambie el precio o el stock.">
        <template #action>
            <Button v-if="!isEnabled" type="button" label="Agregar variantes" icon="pi pi-plus" size="small"
                outlined @click="enableVariants" />
            <Button v-else type="button" label="Quitar" icon="pi pi-times" size="small" text severity="secondary"
                @click="disableVariants" />
        </template>

        <div v-if="isEnabled" class="flex flex-col gap-4">
            <div class="rounded-2xl border border-gray-200 dark:border-[#3a3a3a] p-3 flex flex-col gap-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Generador de combinaciones</p>
                    <Button type="button" label="Configurar atributos" icon="pi pi-cog" size="small" outlined
                        severity="secondary" :disabled="!form.category_id" @click="emit('open-attributes')" />
                </div>

                <p v-if="!form.category_id" class="text-sm text-gray-500 dark:text-gray-400 m-0">
                    Selecciona primero una categoría en la tarjeta de identidad.
                </p>

                <p v-else-if="categoryAttributes.length === 0" class="text-sm text-gray-500 dark:text-gray-400 m-0">
                    La categoría no tiene atributos. Créalos con “Configurar atributos”.
                </p>

                <template v-else>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div v-for="attribute in categoryAttributes" :key="attribute.id" class="flex flex-col gap-1.5">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                {{ attribute.name }}
                            </label>
                            <MultiSelect v-model="selectedAttributeValues[attribute.name]"
                                :options="getOptions(attribute)" display="chip" fluid
                                :placeholder="`Selecciona ${attribute.name.toLowerCase()}`" />
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <Button type="button" label="Generar combinaciones" icon="pi pi-sync" severity="secondary"
                            :disabled="Object.keys(selectedAttributeValues).length === 0" @click="generateMatrix" />
                    </div>
                </template>
            </div>
            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0">
                        Combinaciones ({{ filteredVariants.length }})
                    </p>
                    <Button type="button" label="Agregar manual" icon="pi pi-plus" size="small" text
                        @click="addManualVariant" />
                </div>

                <IconField>
                    <InputIcon class="pi pi-search" />
                    <InputText v-model="variantSearch" placeholder="Buscar variante o SKU" fluid />
                </IconField>

                <p v-if="filteredVariants.length === 0"
                    class="text-sm text-gray-500 dark:text-gray-400 m-0 text-center py-4 rounded-2xl border border-dashed border-gray-200 dark:border-[#3a3a3a]">
                    Aún no hay combinaciones. Elige las opciones y genera la matriz.
                </p>

                <div v-for="variant in paginatedVariants" :key="variant._localId"
                    class="rounded-2xl border border-gray-200 dark:border-[#3a3a3a] p-3 flex flex-col gap-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1 min-w-0 flex-1">
                            <template v-if="Object.keys(variant.attributes).length === 1 && Object.keys(variant.attributes)[0] === 'Detalle'">
                                <InputText v-model="variant.attributes['Detalle']" fluid
                                    placeholder="Ej: 128 GB - Rojo" />
                            </template>
                            <template v-else>
                                <Tag v-for="(value, key) in variant.attributes" :key="key" :value="`${key}: ${value}`"
                                    severity="secondary" />
                            </template>
                        </div>

                        <Button type="button" icon="pi pi-trash" text rounded severity="danger"
                            aria-label="Eliminar variante" @click="removeVariant(variant)" />
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <div class="flex flex-col gap-1">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Precio final
                            </label>
                            <InputNumber v-model="variant.final_price" mode="currency" currency="MXN" locale="es-MX"
                                :min="0" fluid @update:model-value="updateModifier(variant, $event)" />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Stock
                            </label>
                            <InputNumber v-model="variant.current_stock" :min="0" fluid />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Mínimo
                            </label>
                            <InputNumber v-model="variant.min_stock" :min="0" fluid />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Máximo
                            </label>
                            <InputNumber v-model="variant.max_stock" :min="0" fluid />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div class="flex flex-col gap-1">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                SKU
                            </label>
                            <InputText v-model="variant.sku" fluid placeholder="Ej: SKU-001" />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Ubicación
                            </label>
                            <InputText v-model="variant.location" fluid placeholder="Ej: A-3" />
                        </div>
                    </div>
                </div>

                <Paginator v-if="filteredVariants.length > rows" :rows="rows"
                    :totalRecords="filteredVariants.length" :first="first" :rowsPerPageOptions="[10, 25, 50]"
                    @page="onPage" />

                <Message v-if="form.errors.variants_matrix" severity="error" variant="simple" size="small">
                    {{ form.errors.variants_matrix }}
                </Message>
            </div>
        </div>

        <p v-else class="text-sm text-gray-500 dark:text-gray-400 m-0">
            Sin variantes: el producto se vende con un solo precio y un solo stock.
        </p>

        <template #footer>
            <DisclosurePills v-if="isEnabled && requiredVariantImagesList.length" v-model="openPills"
                :pills="imagePills" v-slot="{ isOpen }">
                <div v-if="isOpen('images')" class="mt-4 flex flex-col gap-3">
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        La categoría pide una foto por cada opción de
                        <strong>{{ attributesRequiringImages.map((attribute) => attribute.name).join(', ') }}</strong>.
                    </p>

                    <div v-for="item in requiredVariantImagesList" :key="item.key"
                        class="flex items-center gap-3 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] p-3">
                        <img v-if="imagePreviews[item.key]" :src="imagePreviews[item.key]" alt=""
                            class="w-12 h-12 object-cover rounded-xl border border-gray-200 dark:border-[#3a3a3a]" />

                        <div v-else
                            class="w-12 h-12 rounded-xl flex items-center justify-center bg-gray-50 dark:bg-[#1a1a1a] border border-dashed border-gray-300 dark:border-[#3a3a3a] text-gray-400">
                            <i class="pi pi-image !text-lg" aria-hidden="true"></i>
                        </div>

                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">
                                {{ item.attribute }}: {{ item.value }}
                            </p>
                        </div>

                        <FileUpload mode="basic" :auto="false" accept="image/*" chooseLabel="Foto"
                            @select="onVariantImageSelect($event, item.key)" />

                        <Button v-if="imagePreviews[item.key]" type="button" icon="pi pi-times" text rounded
                            severity="danger" aria-label="Quitar foto"
                            @click="removeVariantImage(item.key)" />
                    </div>

                    <Message v-if="form.errors.variant_images" severity="error" variant="simple" size="small">
                        {{ form.errors.variant_images }}
                    </Message>
                </div>
            </DisclosurePills>
        </template>
    </FormSectionCard>
</template>
