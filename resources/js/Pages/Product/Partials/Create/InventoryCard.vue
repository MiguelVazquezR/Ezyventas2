<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';

const props = defineProps({
    form: { type: Object, required: true },
    branches: { type: Array, default: () => [] },
});

const openPills = ref([]);

const pills = [{ key: 'branches', label: 'Sucursales' }];

const hasVariants = computed(() => props.form.product_type === 'variant');

// Sin stock el producto ya se puede vender: el inventario es opcional.
const trackInventory = ref(Number(props.form.current_stock) > 0);

const usesFractions = computed(() => props.form.product_type === 'bulk');

// product_type se escribe desde un solo lugar: granel y kit son excluyentes.
const isBulk = computed({
    get: () => props.form.product_type === 'bulk',
    set: (value) => {
        props.form.product_type = value ? 'bulk' : 'simple';
    },
});

const isKit = computed({
    get: () => props.form.product_type === 'composite',
    set: (value) => {
        props.form.product_type = value ? 'composite' : 'simple';
    },
});

watch(trackInventory, (enabled) => {
    props.form.current_stock = enabled ? Number(props.form.current_stock) || 0 : 0;
});

// Un error de validación nunca debe quedar oculto dentro de una píldora.
watch(() => props.form.errors.branch_ids, (message) => {
    if (message && !openPills.value.includes('branches')) {
        openPills.value.push('branches');
    }
});

// --- Búsqueda de componentes para kits ---
const searchResults = ref([]);
const selectedItemSearch = ref(null);
const isSearching = ref(false);

const searchProductsForKit = async (event) => {
    const query = event.query;

    if (!query || query.trim().length === 0) {
        searchResults.value = [];
        return;
    }

    isSearching.value = true;

    try {
        const response = await axios.get(route('transactions.search-products'), { params: { query } });
        const flatResults = [];

        response.data.forEach((product) => {
            if (product.variants && product.variants.length > 0) {
                product.variants.forEach((variant) => {
                    flatResults.push({
                        id: variant.id,
                        product_id: product.id,
                        type: 'App\\Models\\ProductAttribute',
                        name: `${product.name} - ${Object.values(variant.attributes).join(' ')}`,
                        sku: variant.sku_suffix || product.sku,
                        price: (product.selling_price || 0) + (variant.selling_price_modifier || 0),
                        stock: variant.current_stock,
                    });
                });
            } else {
                flatResults.push({
                    id: product.id,
                    type: 'App\\Models\\Product',
                    name: product.name,
                    sku: product.sku,
                    price: product.selling_price,
                    stock: product.current_stock,
                });
            }
        });

        searchResults.value = flatResults;
    } catch (error) {
        console.error('Error buscando productos:', error);
    } finally {
        isSearching.value = false;
    }
};

const onComponentSelect = (event) => {
    const item = event.value;

    if (!item) {
        return;
    }

    const existing = props.form.composite_items.find(
        (component) => component.id === item.id && component.type === item.type,
    );

    if (existing) {
        existing.quantity += 1;
    } else {
        props.form.composite_items.push({
            id: item.id,
            type: item.type,
            name: item.name,
            sku: item.sku,
            price: item.price,
            quantity: 1,
        });
    }

    setTimeout(() => {
        selectedItemSearch.value = null;
    }, 10);
};

const removeCompositeItem = (index) => props.form.composite_items.splice(index, 1);
</script>

<template>
    <FormSectionCard title="Inventario" description="Lleva el control del stock solo si lo necesitas.">
        <div class="flex items-start justify-between gap-4 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] p-3">
            <div class="min-w-0">
                <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Manejar existencias</p>
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                    Cuenta cuántas piezas tienes y avísame cuando el stock baje del mínimo.
                </p>
            </div>
            <ToggleSwitch v-model="trackInventory" :disabled="isKit" class="shrink-0"
                aria-label="Manejar existencias" />
        </div>

        <p v-if="!trackInventory" class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-2 px-1">
            Sin existencias el producto se puede vender igual; el stock iniciará en cero.
        </p>

        <div v-if="trackInventory && !isKit" class="mt-3 grid grid-cols-2 gap-3">
            <div class="flex flex-col gap-1.5">
                <label for="product-current-stock"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Stock actual *
                </label>
                <InputNumber id="product-current-stock" v-model="form.current_stock" :min="0" :minFractionDigits="0"
                    :maxFractionDigits="usesFractions ? 3 : 0" fluid />
                <Message v-if="form.errors.current_stock" severity="error" variant="simple" size="small">
                    {{ form.errors.current_stock }}
                </Message>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="product-min-stock" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Stock mínimo
                </label>
                <InputNumber id="product-min-stock" v-model="form.min_stock" :min="0" :minFractionDigits="0"
                    :maxFractionDigits="usesFractions ? 3 : 0" fluid />
                <Message v-if="form.errors.min_stock" severity="error" variant="simple" size="small">
                    {{ form.errors.min_stock }}
                </Message>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="product-max-stock" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Stock máximo
                </label>
                <InputNumber id="product-max-stock" v-model="form.max_stock" :min="0" :minFractionDigits="0"
                    :maxFractionDigits="usesFractions ? 3 : 0" fluid />
                <Message v-if="form.errors.max_stock" severity="error" variant="simple" size="small">
                    {{ form.errors.max_stock }}
                </Message>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="product-location" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Ubicación
                </label>
                <InputText id="product-location" v-model="form.location" fluid placeholder="Ej: Pasillo 3" />
                <Message v-if="form.errors.location" severity="error" variant="simple" size="small">
                    {{ form.errors.location }}
                </Message>
            </div>
        </div>
        <div class="mt-4 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex flex-col gap-3">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Se vende por peso o fracción</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                        Permite capturar cantidades con decimales, por ejemplo 1.5 kg o 0.250 l.
                    </p>
                </div>
                <ToggleSwitch v-model="isBulk" :disabled="hasVariants || isKit" class="shrink-0"
                    aria-label="Se vende por peso o fracción" />
            </div>

            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Es un kit o combo</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                        Agrupa varios productos: al venderlo se descuenta el stock de cada componente.
                    </p>
                </div>
                <ToggleSwitch v-model="isKit" :disabled="hasVariants" class="shrink-0"
                    aria-label="Es un kit o combo" />
            </div>

            <p v-if="hasVariants" class="text-xs text-gray-500 dark:text-gray-400 m-0">
                Este producto se vende con variantes: desactívalas en la tarjeta de variantes para usar granel o kit.
            </p>
        </div>

        <div v-if="isKit" class="mt-4 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex flex-col gap-3">
            <div class="flex flex-col gap-1.5">
                <label for="product-kit-search"
                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Productos que incluye el kit
                </label>
                <AutoComplete id="product-kit-search" v-model="selectedItemSearch" :suggestions="searchResults"
                    optionLabel="name" placeholder="Busca por nombre o SKU" forceSelection :delay="300" :minLength="1"
                    :loading="isSearching" fluid @complete="searchProductsForKit" @option-select="onComponentSelect">
                    <template #option="slotProps">
                        <div class="flex items-center justify-between gap-4 w-full">
                            <div class="min-w-0">
                                <div class="font-medium truncate">{{ slotProps.option.name }}</div>
                                <div class="text-xs text-gray-500">SKU: {{ slotProps.option.sku || 'Sin SKU' }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-semibold">{{ slotProps.option.price }}</div>
                                <div class="text-xs text-gray-500">Stock: {{ slotProps.option.stock }}</div>
                            </div>
                        </div>
                    </template>
                </AutoComplete>
            </div>

            <p v-if="!form.composite_items.length" class="text-sm text-gray-500 dark:text-gray-400 m-0">
                Aún no agregas componentes al kit.
            </p>

            <div v-for="(item, index) in form.composite_items" :key="index"
                class="flex items-center gap-3 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] p-3">
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ item.name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">SKU: {{ item.sku || 'Sin SKU' }}</p>
                </div>

                <div class="w-24 shrink-0">
                    <InputNumber v-model="item.quantity" :min="0.01" :maxFractionDigits="2" size="small" showButtons
                        fluid :aria-label="`Cantidad de ${item.name}`" />
                </div>

                <Button type="button" icon="pi pi-trash" text rounded severity="danger" class="shrink-0"
                    aria-label="Quitar del kit" @click="removeCompositeItem(index)" />
            </div>

            <Message v-if="form.errors.composite_items" severity="error" variant="simple" size="small">
                {{ form.errors.composite_items }}
            </Message>
        </div>

        <template #footer>
            <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
                <div v-if="isOpen('branches')" class="mt-4 flex flex-col gap-1.5">
                    <label for="product-branches" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Sucursales donde se vende *
                    </label>
                    <MultiSelect id="product-branches" v-model="form.branch_ids" :options="branches"
                        optionLabel="name" optionValue="id" placeholder="Selecciona las sucursales" display="chip"
                        fluid />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        Por defecto queda disponible en tu sucursal actual.
                    </p>
                    <Message v-if="form.errors.branch_ids" severity="error" variant="simple" size="small">
                        {{ form.errors.branch_ids }}
                    </Message>
                </div>
            </DisclosurePills>
        </template>
    </FormSectionCard>
</template>
