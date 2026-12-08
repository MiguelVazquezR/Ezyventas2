<script setup>
import { computed, ref, watch } from 'vue';
import { useConfirm } from 'primevue/useconfirm';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import VariantRow from './VariantRow.vue';
import VariantEditorDialog from './VariantEditorDialog.vue';
import AddVariantDialog from './AddVariantDialog.vue';
import {
    buildCombinations,
    groupsFromVariants,
    hasVariantCombinations,
    isManualVariant,
    variantImageKey,
    variantSignature,
    variantTitle,
} from './variantMatrix';

const props = defineProps({
    form: { type: Object, required: true },
    productMedia: { type: Array, default: () => [] },
});

const confirm = useConfirm();

const ROWS_PER_PAGE = 10;

// Only used to key the rows inside the current session.
let localIdCounter = 0;

const basePrice = computed(() => {
    const price = Number(props.form.selling_price);

    return Number.isFinite(price) && price > 0 ? price : 0;
});

const createVariant = (attributes) => ({
    _localId: `variant_${localIdCounter++}`,
    attributes,
    sku: '',
    location: '',
    selling_price_modifier: 0,
    final_price: basePrice.value > 0 ? basePrice.value : null,
    current_stock: 0,
    min_stock: null,
    max_stock: null,
});

// Sin interruptor aparte: el producto es variante mientras exista al menos una
// combinación capturada, y vuelve a simple cuando se elimina la última.
const syncProductType = () => {
    if (hasVariantCombinations(props.form.variants_matrix)) {
        props.form.product_type = 'variant';

        return;
    }

    if (props.form.product_type === 'variant') {
        props.form.product_type = 'simple';
        props.form.variant_images = {};
    }
};

// --- Grupos de atributos (talla, color, ...) ---
// Las variantes ya no dependen de la categoría: los grupos se capturan aquí y
// se reconstruyen desde las combinaciones guardadas al editar el producto.
const groups = ref(groupsFromVariants(props.form.variants_matrix));

const activeSelections = computed(() =>
    groups.value.filter((group) => group.values.length > 0).map((group) => [group.name, group.values]),
);

const combinationCount = computed(() => {
    if (activeSelections.value.length === 0) {
        return 0;
    }

    return activeSelections.value.reduce((total, [, values]) => total * values.length, 1);
});

// El producto cartesiano se recalcula solo: no hay botón de "generar".
const syncMatrix = () => {
    const manualVariants = props.form.variants_matrix.filter(isManualVariant);

    if (activeSelections.value.length === 0) {
        props.form.variants_matrix = manualVariants;
        syncProductType();

        return;
    }

    // Se conserva cada combinación ya capturada: el comerciante no pierde datos
    // al agregar o quitar un valor.
    const existing = new Map();

    props.form.variants_matrix
        .filter((variant) => !isManualVariant(variant))
        .forEach((variant) => existing.set(variantSignature(variant.attributes), variant));

    props.form.variants_matrix = [
        ...manualVariants,
        ...buildCombinations(activeSelections.value).map(
            (attributes) => existing.get(variantSignature(attributes)) ?? createVariant(attributes),
        ),
    ];

    syncProductType();
};

watch(groups, syncMatrix, { deep: true });

// --- Alta y edición de un grupo ---
const groupDialogVisible = ref(false);
const editingGroupIndex = ref(null);

const editingGroup = computed(() => (
    editingGroupIndex.value === null ? null : groups.value[editingGroupIndex.value] ?? null
));

const openGroupDialog = (index = null) => {
    editingGroupIndex.value = index;
    groupDialogVisible.value = true;
};

const saveGroup = ({ name, values, addAnother = false }) => {
    const index = editingGroupIndex.value;

    if (index === null) {
        const existing = groups.value.find((group) => group.name.toLowerCase() === name.toLowerCase());

        if (existing) {
            existing.values = Array.from(new Set([...existing.values, ...values]));
        } else {
            groups.value.push({ name, values });
        }
    } else {
        const group = groups.value[index];
        const previousName = group.name;

        if (previousName !== name) {
            props.form.variants_matrix.forEach((variant) => {
                const attributes = variant.attributes ?? {};

                if (Object.prototype.hasOwnProperty.call(attributes, previousName)) {
                    attributes[name] = attributes[previousName];
                    delete attributes[previousName];
                }
            });
        }

        group.name = name;
        group.values = values;
    }

    // «Guardar y agregar otra» deja el diálogo abierto: la siguiente captura es
    // un atributo nuevo, nunca una edición de la combinación recién guardada.
    if (addAnother) {
        editingGroupIndex.value = null;
    }
};

const removeGroup = (index) => {
    const group = groups.value[index];

    if (!group) {
        return;
    }

    confirm.require({
        header: `Quitar ${group.name}`,
        message: `Se eliminarán las combinaciones que usan ${group.name.toLowerCase()}.`,
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, quitar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => groups.value.splice(index, 1),
    });
};

// --- Editor individual ---
const editorVisible = ref(false);
const editorVariantId = ref(null);

const openEditor = (variant) => {
    editorVariantId.value = variant._localId;
    editorVisible.value = true;
};

// El editor nunca debe apuntar a una combinación que ya no existe.
watch(() => props.form.variants_matrix, (matrix) => {
    if (editorVisible.value && !matrix.some((variant) => variant._localId === editorVariantId.value)) {
        editorVisible.value = false;
    }
});

const removeVariant = (variant) => {
    confirm.require({
        header: 'Eliminar combinación',
        message: `¿Eliminar la combinación ${variantTitle(variant)}?`,
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => {
            const index = props.form.variants_matrix.indexOf(variant);

            if (index !== -1) {
                props.form.variants_matrix.splice(index, 1);
            }

            // Sin combinaciones no hay variantes: los atributos que las generaban
            // también desaparecen, así el formulario nunca queda a medio camino.
            if (props.form.variants_matrix.length === 0) {
                groups.value = [];
            }
        },
    });
};

// --- Fotos: una por combinación, nunca por valor de atributo ---
const existingImages = computed(() => {
    const deleted = props.form.deleted_media_ids ?? [];
    const map = {};

    props.productMedia.forEach((media) => {
        if (media.collection_name !== 'product-variant-images' || deleted.includes(media.id)) {
            return;
        }

        const key = media.custom_properties?.variant_key;

        if (key) {
            map[key] = media;
        }
    });

    return map;
});

const variantImageUrl = (variant) => {
    const key = variantImageKey(variant);

    return props.form.variant_images?.[key]?.objectURL ?? existingImages.value[key]?.original_url ?? null;
};

// --- Lista compacta ---
const search = ref('');
const first = ref(0);
const rows = ref(ROWS_PER_PAGE);

const filteredVariants = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return props.form.variants_matrix;
    }

    return props.form.variants_matrix.filter((variant) => {
        const title = variantTitle(variant).toLowerCase();
        const sku = String(variant.sku ?? '').toLowerCase();

        return title.includes(term) || sku.includes(term);
    });
});

const paginatedVariants = computed(() => filteredVariants.value.slice(first.value, first.value + rows.value));

const onPage = (event) => {
    first.value = event.first;
    rows.value = event.rows;
};

watch(search, () => {
    first.value = 0;
});

watch(filteredVariants, (variants) => {
    if (first.value >= variants.length) {
        first.value = 0;
    }
});

// El precio base manda: al cambiarlo se recalculan los precios de la matriz.
watch(() => props.form.selling_price, (newPrice) => {
    const base = Number(newPrice) || 0;

    if (base <= 0) {
        return;
    }

    props.form.variants_matrix.forEach((variant) => {
        variant.final_price = base + Number(variant.selling_price_modifier || 0);
    });
});

// Cada combinación tiene una sola foto: se publica la lista de claves vigentes
// para que el servidor elimine las fotos huérfanas, y se descartan las capturas
// de combinaciones que ya no existen.
watch(() => props.form.variants_matrix.map(variantImageKey).join('|'), () => {
    const keys = props.form.variants_matrix.map(variantImageKey);

    props.form.variant_image_keys = keys;

    Object.keys(props.form.variant_images ?? {}).forEach((key) => {
        if (!keys.includes(key)) {
            delete props.form.variant_images[key];
        }
    });
}, { immediate: true });
</script>

<template>
    <FormSectionCard title="Variantes"
        description="Solo si el producto cambia de precio o stock según talla, color u otra opción.">
        <template #action>
            <Button type="button" label="Agregar variante" icon="pi pi-plus" size="small" outlined
                @click="openGroupDialog()" />
        </template>

        <div class="flex flex-col gap-5">
            <div v-if="groups.length > 0" class="flex flex-col gap-2">
                <div v-for="(group, index) in groups" :key="group.name"
                    class="flex flex-wrap items-center gap-3 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                    <div class="min-w-0 flex-1">
                        <p class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                            {{ group.name }}
                        </p>
                        <div class="mt-1.5 flex flex-wrap items-center gap-1">
                            <Tag v-for="value in group.values" :key="value" :value="value" severity="secondary" />
                            <span v-if="group.values.length === 0" class="text-sm text-gray-500 dark:text-gray-400">
                                Sin valores
                            </span>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1">
                        <Button type="button" icon="pi pi-pencil" text rounded size="small"
                            aria-label="Editar valores" @click="openGroupDialog(index)" />
                        <Button type="button" icon="pi pi-trash" text rounded size="small" severity="danger"
                            aria-label="Quitar atributo" @click="removeGroup(index)" />
                    </div>
                </div>

                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">
                    {{ combinationCount }} combinaciones
                </span>
            </div>

            <p v-else
                class="m-0 rounded-2xl border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
                Aún no hay variantes: usa «Agregar variante» para definir qué cambia.
            </p>

            <Message v-if="form.errors.variants_matrix" severity="error" variant="simple" size="small">
                {{ form.errors.variants_matrix }}
            </Message>

            <div v-if="form.variants_matrix.length > 0" class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <IconField>
                        <InputIcon class="pi pi-search !text-sm" />
                        <InputText v-model="search" size="small" placeholder="Buscar combinación" />
                    </IconField>

                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">
                        {{ filteredVariants.length }} en total
                    </span>
                </div>

                <div class="flex flex-col gap-2">
                    <VariantRow v-for="variant in paginatedVariants" :key="variant._localId" :variant="variant"
                        :image-url="variantImageUrl(variant)" @edit="openEditor(variant)"
                        @remove="removeVariant(variant)" />
                </div>

                <Paginator v-if="filteredVariants.length > ROWS_PER_PAGE" :first="first" :rows="rows"
                    :totalRecords="filteredVariants.length" :rowsPerPageOptions="[10, 20, 50]"
                    template="PrevPageLink CurrentPageReport NextPageLink"
                    currentPageReportTemplate="Página {currentPage} de {totalPages}" @page="onPage" />
            </div>
        </div>

        <AddVariantDialog v-model:visible="groupDialogVisible" :group="editingGroup" @save="saveGroup" />

        <VariantEditorDialog v-model:visible="editorVisible" v-model:variantId="editorVariantId" :form="form"
            :existing-images="existingImages" />
    </FormSectionCard>
</template>

