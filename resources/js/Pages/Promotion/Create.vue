<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

/**
 * Promotion builder for a single product. The page owns the payload because the
 * shape changes with the selected promotion type: every branch keeps its own
 * fields so switching types never sends stale data to the backend.
 */
const props = defineProps({
    product: { type: Object, required: true },
    otherProducts: { type: Array, default: () => [] },
});

const home = ref({ icon: 'pi pi-home', url: route('dashboard') });

const breadcrumbItems = computed(() => [
    { label: 'Productos', url: route('products.index') },
    { label: props.product.name, url: route('products.show', props.product.id) },
    { label: 'Nueva promoción' },
]);

const promotionTypes = [
    { label: 'Descuento en este producto', value: 'ITEM_DISCOUNT' },
    { label: 'Compra X, llévate Y', value: 'BOGO' },
    { label: 'Paquete o combo', value: 'BUNDLE_PRICE' },
];

const discountTypes = [
    { label: 'Porcentaje (%)', value: 'PERCENTAGE_DISCOUNT' },
    { label: 'Monto fijo ($)', value: 'FIXED_DISCOUNT' },
];

const initialBundle = () => [{ id: props.product.id, name: props.product.name, quantity: 1 }];

const form = useForm({
    name: '',
    description: '',
    start_date: null,
    end_date: null,
    is_active: true,
    type: 'ITEM_DISCOUNT',
    // Discount fields
    effect_type: 'PERCENTAGE_DISCOUNT',
    effect_value: null,
    // Buy X, get Y fields
    required_product_id: props.product.id,
    required_quantity: 1,
    free_product_id: props.product.id,
    free_quantity: 1,
    // Bundle fields
    bundle_products: initialBundle(),
    bundle_price: null,
});

const allAvailableProducts = computed(() => [props.product, ...props.otherProducts]);

const productToAdd = ref(null);

const addProductToBundle = () => {
    if (productToAdd.value && !form.bundle_products.some(item => item.id === productToAdd.value.id)) {
        form.bundle_products.push({
            id: productToAdd.value.id,
            name: productToAdd.value.name,
            quantity: 1,
        });
    }

    productToAdd.value = null;
};

const removeProductFromBundle = (index) => {
    form.bundle_products.splice(index, 1);
};

// Switching the type resets every rule so the previous branch cannot leak data.
watch(() => form.type, () => {
    form.clearErrors();
    form.effect_type = 'PERCENTAGE_DISCOUNT';
    form.effect_value = null;
    form.required_product_id = props.product.id;
    form.required_quantity = 1;
    form.free_product_id = props.product.id;
    form.free_quantity = 1;
    form.bundle_products = initialBundle();
    form.bundle_price = null;
});

// Formats a Date as local "Y-m-d H:i:s" so the backend never shifts the timezone.
const formatToLocalString = (date) => {
    if (!date) return null;

    const value = date instanceof Date ? date : new Date(date);
    const year = value.getFullYear();
    const month = String(value.getMonth() + 1).padStart(2, '0');
    const day = String(value.getDate()).padStart(2, '0');
    const hours = String(value.getHours()).padStart(2, '0');
    const minutes = String(value.getMinutes()).padStart(2, '0');
    const seconds = String(value.getSeconds()).padStart(2, '0');

    return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
};

const submit = () => {
    form.transform((data) => ({
        ...data,
        start_date: formatToLocalString(data.start_date),
        end_date: formatToLocalString(data.end_date),
    })).post(route('products.promotions.store', props.product.id));
};

const cancel = () => router.visit(route('products.show', props.product.id));
</script>
<template>
    <Head title="Nueva promoción" />
    <AppLayout>
        <FormActionBar :title="`Nueva promoción · ${product.name}`" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Crear promoción" submit-label-compact="Crear" @submit="submit" @cancel="cancel" />

        <div class="mx-auto w-full max-w-3xl pb-8">
            <Breadcrumb :home="home" :model="breadcrumbItems" class="!p-0 mb-4" />

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <FormSectionCard title="Información general"
                    description="Cómo se llama la promoción y si debe mostrarse a los clientes.">
                    <div class="flex flex-col gap-4">
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="promotion-name"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Nombre de la promoción *
                            </label>
                            <InputText id="promotion-name" v-model="form.name" fluid
                                placeholder="Ej. Descuento de temporada" />
                            <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                                {{ form.errors.name }}
                            </Message>
                        </div>

                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="promotion-description"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Descripción
                            </label>
                            <Textarea id="promotion-description" v-model="form.description" rows="3" fluid
                                placeholder="Describe brevemente en qué consiste esta promoción" />
                            <Message v-if="form.errors.description" severity="error" variant="simple" size="small">
                                {{ form.errors.description }}
                            </Message>
                        </div>

                        <div
                            class="flex items-start justify-between gap-4 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Promoción activa</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                                    Si la desactivas se guarda, pero no se aplica en caja ni en la tienda en línea.
                                </p>
                            </div>
                            <ToggleSwitch v-model="form.is_active" class="shrink-0" aria-label="Promoción activa" />
                        </div>
                    </div>
                </FormSectionCard>

                <FormSectionCard title="Vigencia"
                    description="Programa cuándo empieza y cuándo termina. Si lo dejas vacío aplica de inmediato.">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="promotion-start"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Inicio programado
                            </label>
                            <DatePicker id="promotion-start" v-model="form.start_date" showTime hourFormat="12" fluid />
                            <Message v-if="form.errors.start_date" severity="error" variant="simple" size="small">
                                {{ form.errors.start_date }}
                            </Message>
                        </div>

                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="promotion-end"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Fin programado
                            </label>
                            <DatePicker id="promotion-end" v-model="form.end_date" showTime hourFormat="12" fluid />
                            <Message v-if="form.errors.end_date" severity="error" variant="simple" size="small">
                                {{ form.errors.end_date }}
                            </Message>
                        </div>
                    </div>
                </FormSectionCard>

                <FormSectionCard title="Tipo de promoción" description="Elige el beneficio y define su regla.">
                    <div class="flex flex-col gap-4">
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="promotion-type"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Tipo de promoción *
                            </label>
                            <Select id="promotion-type" v-model="form.type" :options="promotionTypes" optionLabel="label"
                                optionValue="value" fluid />
                            <Message v-if="form.errors.type" severity="error" variant="simple" size="small">
                                {{ form.errors.type }}
                            </Message>
                        </div>

                        <div v-if="form.type === 'ITEM_DISCOUNT'"
                            class="grid grid-cols-1 gap-4 rounded-2xl border border-gray-200 p-4 sm:grid-cols-2 dark:border-[#3a3a3a]">
                            <div class="flex min-w-0 flex-col gap-1.5">
                                <label for="promotion-effect-type"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Forma del descuento
                                </label>
                                <Select id="promotion-effect-type" v-model="form.effect_type" :options="discountTypes"
                                    optionLabel="label" optionValue="value" fluid />
                                <Message v-if="form.errors.effect_type" severity="error" variant="simple" size="small">
                                    {{ form.errors.effect_type }}
                                </Message>
                            </div>

                            <div class="flex min-w-0 flex-col gap-1.5">
                                <label for="promotion-effect-value"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Valor del descuento
                                </label>
                                <InputNumber id="promotion-effect-value" v-model="form.effect_value" fluid
                                    :mode="form.effect_type === 'PERCENTAGE_DISCOUNT' ? 'decimal' : 'currency'"
                                    :currency="form.effect_type === 'PERCENTAGE_DISCOUNT' ? undefined : 'MXN'"
                                    :locale="form.effect_type === 'PERCENTAGE_DISCOUNT' ? undefined : 'es-MX'"
                                    :suffix="form.effect_type === 'PERCENTAGE_DISCOUNT' ? ' %' : undefined" :min="0"
                                    :maxFractionDigits="2" class="w-full" />
                                <Message v-if="form.errors.effect_value" severity="error" variant="simple" size="small">
                                    {{ form.errors.effect_value }}
                                </Message>
                            </div>
                        </div>

                        <div v-if="form.type === 'BOGO'" class="flex flex-col gap-4">
                            <div class="rounded-2xl border border-gray-200 p-4 dark:border-[#3a3a3a]">
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Regla: compra</p>
                                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                                    <div class="flex min-w-0 flex-col gap-1.5 sm:w-28">
                                        <label for="promotion-required-quantity"
                                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                            Cantidad
                                        </label>
                                        <InputNumber id="promotion-required-quantity" v-model="form.required_quantity"
                                            :min="1" fluid />
                                    </div>
                                    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                                        <label for="promotion-required-product"
                                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                            Producto
                                        </label>
                                        <Select id="promotion-required-product" v-model="form.required_product_id"
                                            :options="allAvailableProducts" optionLabel="name" optionValue="id" filter
                                            fluid placeholder="Selecciona un producto" />
                                    </div>
                                </div>
                                <Message v-if="form.errors.required_quantity" severity="error" variant="simple"
                                    size="small" class="mt-3">
                                    {{ form.errors.required_quantity }}
                                </Message>
                                <Message v-if="form.errors.required_product_id" severity="error" variant="simple"
                                    size="small" class="mt-3">
                                    {{ form.errors.required_product_id }}
                                </Message>
                            </div>

                            <div class="rounded-2xl border border-gray-200 p-4 dark:border-[#3a3a3a]">
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Efecto: se lleva
                                </p>
                                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                                    <div class="flex min-w-0 flex-col gap-1.5 sm:w-28">
                                        <label for="promotion-free-quantity"
                                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                            Cantidad gratis
                                        </label>
                                        <InputNumber id="promotion-free-quantity" v-model="form.free_quantity"
                                            :min="1" fluid />
                                    </div>
                                    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                                        <label for="promotion-free-product"
                                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                            Producto de regalo
                                        </label>
                                        <Select id="promotion-free-product" v-model="form.free_product_id"
                                            :options="allAvailableProducts" optionLabel="name" optionValue="id" filter
                                            fluid placeholder="Selecciona un producto" />
                                    </div>
                                </div>
                                <Message v-if="form.errors.free_quantity" severity="error" variant="simple" size="small"
                                    class="mt-3">
                                    {{ form.errors.free_quantity }}
                                </Message>
                                <Message v-if="form.errors.free_product_id" severity="error" variant="simple"
                                    size="small" class="mt-3">
                                    {{ form.errors.free_product_id }}
                                </Message>
                            </div>
                        </div>

                        <div v-if="form.type === 'BUNDLE_PRICE'" class="flex flex-col gap-4">
                            <div class="rounded-2xl border border-gray-200 p-4 dark:border-[#3a3a3a]">
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Productos del paquete
                                </p>
                                <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                                    <Select v-model="productToAdd" :options="allAvailableProducts" optionLabel="name"
                                        placeholder="Selecciona un producto para agregar" filter fluid class="flex-1" />
                                    <Button type="button" icon="pi pi-plus" label="Agregar" :disabled="!productToAdd"
                                        class="!rounded-full" @click="addProductToBundle" />
                                </div>

                                <div v-if="form.bundle_products.length > 0" class="mt-4 flex flex-col gap-2">
                                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                                        Ajusta la cantidad de cada producto en el paquete.
                                    </p>
                                    <div v-for="(item, index) in form.bundle_products" :key="item.id"
                                        class="flex items-center gap-3 rounded-2xl bg-gray-50 px-3 py-2 dark:bg-[#1a1a1a]">
                                        <span class="min-w-0 flex-1 truncate text-sm text-gray-900 dark:text-white">
                                            {{ item.name }}
                                        </span>
                                        <InputNumber v-model="item.quantity" :min="1" showButtons
                                            buttonLayout="horizontal" class="!w-32" />
                                        <Button type="button" icon="pi pi-trash" severity="danger" text rounded
                                            aria-label="Quitar producto" v-tooltip.top="'Quitar del paquete'"
                                            @click="removeProductFromBundle(index)" />
                                    </div>
                                </div>
                                <Message v-if="form.errors.bundle_products" severity="error" variant="simple"
                                    size="small" class="mt-3">
                                    {{ form.errors.bundle_products }}
                                </Message>
                            </div>

                            <div class="flex min-w-0 flex-col gap-1.5">
                                <label for="promotion-bundle-price"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Precio final del paquete
                                </label>
                                <InputNumber id="promotion-bundle-price" v-model="form.bundle_price" mode="currency"
                                    currency="MXN" locale="es-MX" :min="0" fluid placeholder="Precio del paquete" />
                                <Message v-if="form.errors.bundle_price" severity="error" variant="simple" size="small">
                                    {{ form.errors.bundle_price }}
                                </Message>
                            </div>
                        </div>
                    </div>
                </FormSectionCard>
            </form>
        </div>
    </AppLayout>
</template>
