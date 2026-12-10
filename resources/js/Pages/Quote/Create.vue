<script setup>
import { ref, computed, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import CreateCustomerModal from '@/Components/CreateCustomerModal.vue';
import SelectVariantModal from '@/Components/SelectVariantModal.vue';
import ManageCustomFields from '@/Components/ManageCustomFields.vue';
import PatternLock from '@/Components/PatternLock.vue';
import { usePermissions } from '@/Composables';
import { formatAddress } from '@/Composables/orderAddress';
import { useConfirm } from "primevue/useconfirm";
import { menuPt } from '@/Components/Tables/pt';

const props = defineProps({
    customers: Array,
    products: Array,
    services: Array,
    customFieldDefinitions: Array,
});

// --- INICIO: Lógica añadida ---
const confirm = useConfirm();
const { hasPermission } = usePermissions();
const manageFieldsComponent = ref(null);

const openCustomFieldManager = () => {
    if (manageFieldsComponent.value) {
        manageFieldsComponent.value.open();
    }
};
// --- FIN: Lógica añadida ---

const form = useForm({
    customer_id: null,
    expiry_date: null,
    notes: '',
    subtotal: 0,
    total_discount: null,
    total_tax: 0,
    // Blank shows the "$0.00" placeholder; an empty value counts as zero.
    shipping_cost: null,
    total_amount: 0,
    items: [],
    custom_fields: {},
    recipient_name: '',
    recipient_email: '',
    recipient_phone: '',
    shipping_address: '',
    tax_type: null,
    tax_rate: null,
});

// --- Lógica de inicialización de campos personalizada ---
const initializeCustomFields = (definitions) => {
    const newCustomFields = {};
    definitions.forEach(field => {
        if (form.custom_fields.hasOwnProperty(field.key)) {
            newCustomFields[field.key] = form.custom_fields[field.key];
        } else {
            newCustomFields[field.key] = field.type === 'checkbox' ? [] : (field.type === 'boolean' ? false : (field.type === 'pattern' ? [] : null));
        }
    });
    form.custom_fields = newCustomFields;
};
initializeCustomFields(props.customFieldDefinitions);
watch(() => props.customFieldDefinitions, (newDefs) => {
    initializeCustomFields(newDefs);
}, { deep: true });
// --- FIN: Lógica de inicialización ---

// --- Lógica para Variantes ---
const showVariantModal = ref(false);
const productForVariantSelection = ref(null);
const itemIndexForVariantSelection = ref(null);
const variantModalType = ref('product');

const openVariantSelector = (index) => {
    const item = form.items[index];
    let product = null;
    let type = 'product';

    // 1. Si es un Producto base, buscarlo directamente
    if (item.itemable_type === 'App\\Models\\Product') {
        product = props.products.find(p => p.id === item.itemable_id);
        type = 'product';
    }
    // 2. Si ya es una Variante (ProductAttribute), buscar el producto padre que contiene esta variante
    else if (item.itemable_type === 'App\\Models\\ProductAttribute') {
        product = props.products.find(p => {
            const variants = p.product_attributes || p.productAttributes || [];
            return variants.some(attr => attr.id === item.itemable_id);
        });
        type = 'product';
    }
    // 3. Si es un Servicio base
    else if (item.itemable_type === 'App\\Models\\Service') {
        product = props.services.find(s => s.id === item.itemable_id);
        type = 'service';
    }
    // 4. Si ya es una Variante de Servicio
    else if (item.itemable_type === 'App\\Models\\ServiceVariant') {
        product = props.services.find(s => {
            const variants = s.variants || [];
            return variants.some(v => v.id === item.itemable_id);
        });
        type = 'service';
    }

    if (product) {
        // CORRECCIÓN: Garantizar que exista product_attributes (snake_case) para el Modal
        if (type === 'product' && product.productAttributes && !product.product_attributes) {
            product.product_attributes = product.productAttributes;
        }

        productForVariantSelection.value = product;
        itemIndexForVariantSelection.value = index;
        variantModalType.value = type;
        showVariantModal.value = true;
    } else {
        console.warn("No se pudo encontrar el producto/servicio para seleccionar variantes.");
    }
};

const handleVariantSelected = (variant) => {
    if (itemIndexForVariantSelection.value === null || !form.items[itemIndexForVariantSelection.value]) return;

    const item = form.items[itemIndexForVariantSelection.value];
    const parentItem = productForVariantSelection.value;

    if (variantModalType.value === 'product') {
        item.itemable_id = variant.id;
        item.itemable_type = 'App\\Models\\ProductAttribute';
        item.variant_details = variant.attributes;
        item.description = `${parentItem.name} (${Object.values(variant.attributes).join(', ')})`;
        item.unit_price = (parseFloat(parentItem.selling_price) || 0) + (parseFloat(variant.selling_price_modifier) || 0);
    } else if (variantModalType.value === 'service') {
        item.itemable_id = variant.id;
        item.itemable_type = 'App\\Models\\ServiceVariant';
        item.variant_details = { name: variant.name };
        item.description = `${parentItem.name} - ${variant.name}`;
        item.unit_price = variant.price !== undefined ? parseFloat(variant.price) : (parseFloat(parentItem.base_price) || 0);
    }
};


// --- Lógica para Items de la Cotización ---
const itemTypeOptions = ref([
    { label: 'Producto', value: 'App\\Models\\Product', icon: 'pi pi-box' },
    { label: 'Servicio', value: 'App\\Models\\Service', icon: 'pi pi-wrench' },
]);

// The type lives in a popup menu instead of a segmented track to keep the
// concept table narrow; the trigger already shows the current value.
const itemTypeMenu = ref(null);
const itemTypeMenuIndex = ref(null);

const normalizeItemType = (itemableType) => {
    if (['App\\Models\\Product', 'App\\Models\\ProductAttribute'].includes(itemableType)) {
        return 'App\\Models\\Product';
    }

    if (['App\\Models\\Service', 'App\\Models\\ServiceVariant'].includes(itemableType)) {
        return 'App\\Models\\Service';
    }

    return itemableType;
};

const selectedTypeOption = (item) => itemTypeOptions.value.find((option) => option.value === normalizeItemType(item?.itemable_type))
    || itemTypeOptions.value[0];

const activeTypeValue = computed(() => {
    const item = itemTypeMenuIndex.value === null ? null : form.items[itemTypeMenuIndex.value];

    return item ? normalizeItemType(item.itemable_type) : null;
});

const itemTypeMenuItems = computed(() =>
    itemTypeOptions.value.map((option) => ({
        label: option.label,
        icon: option.icon,
        selected: option.value === activeTypeValue.value,
        command: () => {
            const item = itemTypeMenuIndex.value === null ? null : form.items[itemTypeMenuIndex.value];

            if (item) {
                item.itemable_type = option.value;
            }
        },
    })),
);

const toggleItemTypeMenu = (event, index) => {
    itemTypeMenuIndex.value = index;
    itemTypeMenu.value.toggle(event);
};

const availableItems = computed(() => [
    ...props.products.map(p => ({ ...p, type: 'Producto', price: p.selling_price, itemable_type: 'App\\Models\\Product' })),
    ...props.services.map(s => ({ ...s, type: 'Servicio', price: s.base_price, itemable_type: 'App\\Models\\Service' }))
]);
const selectedItem = ref(null);
const filteredItems = ref([]);

const searchItems = (event) => {
    if (!event.query.trim().length) {
        filteredItems.value = [...availableItems.value];
    } else {
        filteredItems.value = availableItems.value.filter((item) => item.name.toLowerCase().includes(event.query.toLowerCase()));
    }
};

// Helper para saber si mostrar el botón de variante
const canSelectVariant = (item) => {
    if (!item.itemable_id) return false;

    if (item.itemable_type === 'App\\Models\\ProductAttribute') return true;
    if (item.itemable_type === 'App\\Models\\ServiceVariant') return true;

    if (item.itemable_type === 'App\\Models\\Product') {
         const p = props.products.find(p => p.id === item.itemable_id);
         const variants = p ? (p.product_attributes || p.productAttributes || []) : [];
         return variants.length > 0;
    }

    if (item.itemable_type === 'App\\Models\\Service') {
         const s = props.services.find(s => s.id === item.itemable_id);
         const variants = s ? (s.variants || []) : [];
         return variants.length > 0;
    }

    return false;
};

const addItem = () => {
    let itemToAdd = {
        itemable_id: null,
        itemable_type: 'App\\Models\\Service',
        description: '',
        quantity: 1,
        unit_price: null,
        line_total: 0,
        variant_details: null,
    };

    let triggerVariantModal = false;
    let productForModal = null;
    let modalType = 'product';

    if (typeof selectedItem.value === 'object' && selectedItem.value !== null) {
        const selected = selectedItem.value;
        itemToAdd = {
            ...itemToAdd,
            itemable_id: selected.id,
            itemable_type: selected.itemable_type,
            description: selected.name,
            unit_price: selected.price
        };

        if (selected.itemable_type === 'App\\Models\\Product') {
            const variants = selected.product_attributes || selected.productAttributes || [];
            if (variants.length > 0) {
                triggerVariantModal = true;
                if (selected.productAttributes && !selected.product_attributes) {
                    selected.product_attributes = selected.productAttributes;
                }
                productForModal = selected;
                modalType = 'product';
            }
        } else if (selected.itemable_type === 'App\\Models\\Service') {
            const variants = selected.variants || [];
            if (variants.length > 0) {
                triggerVariantModal = true;
                productForModal = selected;
                modalType = 'service';
            }
        }

    } else if (typeof selectedItem.value === 'string' && selectedItem.value.trim() !== '') {
        itemToAdd = {
            ...itemToAdd,
            itemable_id: 0,
            description: selectedItem.value
        };
    } else {
        return;
    }

    form.items.push(itemToAdd);

    if (triggerVariantModal) {
        productForVariantSelection.value = productForModal;
        itemIndexForVariantSelection.value = form.items.length - 1;
        variantModalType.value = modalType;
        showVariantModal.value = true;
    }

    selectedItem.value = null;
};


const removeItem = (index) => form.items.splice(index, 1);

const confirmRemoveItem = (event, index) => {
    confirm.require({
        target: event.currentTarget,
        message: '¿Estás seguro de que quieres eliminar este elemento?',
        group: 'concept-delete',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí',
        rejectLabel: 'No',
        accept: () => {
            removeItem(index);
        }
    });
};

// --- Lógica de Impuestos y Totales ---
const includeTax = ref(false);
const taxType = ref('added');
const taxOptions = [{ label: 'Precio + IVA', value: 'added' }, { label: 'Precio con IVA incluido', value: 'included' }];
const taxRate = 0.16;

watch([() => form.items, () => form.total_discount, () => form.shipping_cost, includeTax, taxType], () => {
    let grossSubtotal = 0;
    form.items.forEach(item => {
        item.line_total = (parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0);
        grossSubtotal += item.line_total;
    });

    const discount = parseFloat(form.total_discount) || 0;
    const shipping = parseFloat(form.shipping_cost) || 0;
    let baseSubtotal = grossSubtotal;
    let finalTax = 0;

    if (includeTax.value) {
        form.tax_rate = taxRate * 100;
        form.tax_type = taxType.value;
        const subtotalAfterDiscount = grossSubtotal - discount;

        if (taxType.value === 'added') {
            baseSubtotal = grossSubtotal;
            finalTax = subtotalAfterDiscount * taxRate;
        } else { // included
            baseSubtotal = subtotalAfterDiscount / (1 + taxRate);
            finalTax = subtotalAfterDiscount - baseSubtotal;
        }
    } else {
        form.tax_type = null;
        form.tax_rate = null;
    }

    form.subtotal = (taxType.value === 'included' && includeTax.value) ? baseSubtotal : grossSubtotal;
    form.total_tax = finalTax;

    let total = 0;
    if (includeTax.value && taxType.value === 'included') {
        total = (baseSubtotal + finalTax) + shipping;
    } else {
        total = (baseSubtotal - discount) + finalTax + shipping;
    }
    form.total_amount = total;

}, { deep: true, immediate: true });


// --- Lógica para Cliente ---
const localCustomers = ref([...props.customers]);
const showCustomerModal = ref(false);
const handleNewCustomer = (newCustomer) => {
    localCustomers.value.push(newCustomer);
    form.customer_id = newCustomer.id;
};

// Choosing a customer fills the recipient fields with the data on file;
// they stay editable because the quote may be delivered to someone else.
watch(() => form.customer_id, (newCustomerId) => {
    const selected = newCustomerId ? localCustomers.value.find(c => c.id === newCustomerId) : null;

    form.recipient_name = selected?.name || '';
    form.recipient_email = selected?.email || '';
    form.recipient_phone = selected?.phone || '';
    form.shipping_address = formatAddress(selected?.address);
});

const submit = () => {
    form.post(route('quotes.store'));
};

const cancel = () => router.visit(route('quotes.index'));

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
</script>

<template>
    <AppLayout>
        <FormActionBar title="Nueva cotización" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Crear cotización" submit-label-compact="Crear" @submit="submit" @cancel="cancel" />

        <div class="mx-auto w-full max-w-4xl pb-8">
            <form class="flex flex-col gap-4" @submit.prevent="submit">

                <FormSectionCard title="Cliente y vigencia"
                    description="A quién se le cotiza y hasta cuándo es válida la cotización.">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="quote-customer"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Cliente (opcional)
                            </label>
                            <Select id="quote-customer" v-model="form.customer_id" :options="localCustomers" filter
                                optionLabel="name" optionValue="id" placeholder="Selecciona un cliente" showClear
                                fluid>
                                <template #footer>
                                    <div class="p-1 pt-2 border-t border-gray-200 dark:border-[#3a3a3a]">
                                        <Button type="button" label="Agregar nuevo cliente" icon="pi pi-plus" text
                                            size="small" severity="secondary" fluid
                                            @click="showCustomerModal = true" />
                                    </div>
                                </template>
                            </Select>
                            <Message v-if="form.errors.customer_id" severity="error" variant="simple" size="small">
                                {{ form.errors.customer_id }}
                            </Message>
                        </div>

                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="quote-expiry-date"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Fecha de expiración
                            </label>
                            <DatePicker id="quote-expiry-date" v-model="form.expiry_date" dateFormat="dd/mm/yy"
                                fluid />
                            <Message v-if="form.errors.expiry_date" severity="error" variant="simple" size="small">
                                {{ form.errors.expiry_date }}
                            </Message>
                        </div>
                    </div>
                </FormSectionCard>

                <FormSectionCard title="Datos de quien recibe"
                    description="Se imprimen en la cotización. Se llenan solos al elegir un cliente.">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="quote-recipient-name"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Nombre de quien recibe *
                            </label>
                            <InputText id="quote-recipient-name" v-model="form.recipient_name" fluid />
                            <Message v-if="form.errors.recipient_name" severity="error" variant="simple"
                                size="small">
                                {{ form.errors.recipient_name }}
                            </Message>
                        </div>

                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="quote-recipient-phone"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Teléfono de quien recibe
                            </label>
                            <InputText id="quote-recipient-phone" v-model="form.recipient_phone" fluid />
                            <Message v-if="form.errors.recipient_phone" severity="error" variant="simple"
                                size="small">
                                {{ form.errors.recipient_phone }}
                            </Message>
                        </div>

                        <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                            <label for="quote-recipient-email"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Email de quien recibe
                            </label>
                            <InputText id="quote-recipient-email" v-model="form.recipient_email" type="email"
                                fluid />
                            <Message v-if="form.errors.recipient_email" severity="error" variant="simple"
                                size="small">
                                {{ form.errors.recipient_email }}
                            </Message>
                        </div>
                    </div>
                </FormSectionCard>

                <FormSectionCard title="Conceptos"
                    description="Agrega productos o servicios; puedes escribir un concepto libre.">
                    <div class="mb-4 flex flex-col gap-2 sm:flex-row">
                        <AutoComplete v-model="selectedItem" :suggestions="filteredItems" @complete="searchItems"
                            field="name" optionLabel="name" placeholder="Busca o escribe un concepto..."
                            class="min-w-0 flex-1" dropdown>
                            <template #option="slotProps">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm">{{ slotProps.option.name }}</span>
                                    <Tag :value="slotProps.option.type"
                                        :severity="slotProps.option.type === 'Servicio' ? 'success' : 'info'" />
                                </div>
                            </template>
                        </AutoComplete>
                        <Button type="button" icon="pi pi-plus" label="Agregar" :disabled="!selectedItem"
                            class="!rounded-full" @click="addItem" />
                    </div>

                <DataTable :value="form.items" class="p-datatable-sm">
                <template #empty>
                    <div class="text-center p-4">No se han agregado conceptos.</div>
                </template>
                <Column header="Tipo" style="width: 9rem">
                    <template #body="{ data, index }">
                        <!-- Product/Service variants keep showing their parent type in the label. -->
                        <Button type="button" :label="selectedTypeOption(form.items[index]).label"
                            :icon="selectedTypeOption(form.items[index]).icon" iconPos="left" severity="secondary"
                            text size="small" class="!px-0 !whitespace-nowrap"
                            :disabled="data.itemable_id !== 0 && data.itemable_id !== null"
                            aria-haspopup="true" aria-controls="quote-item-type-menu"
                            @click="toggleItemTypeMenu($event, index)" />
                    </template>
                </Column>
                <Column field="description" header="Descripción">
                        <template #body="{ index }">
                            <InputText v-model="form.items[index].description" fluid class="w-full" />
                        </template>
                    </Column>
                    <Column header="Variante" style="width: 4.5rem">
                        <template #body="{ data, index }">
                            <!-- Icon-only trigger keeps the column narrow; the tooltip carries the label. -->
                            <Button v-if="canSelectVariant(data)" @click="openVariantSelector(index)" icon="pi pi-sitemap"
                                text rounded size="small" severity="secondary"
                                :aria-label="data.variant_details ? 'Cambiar variante' : 'Seleccionar variante'"
                                v-tooltip.top="data.variant_details ? 'Cambiar variante' : 'Seleccionar variante'" />
                        </template>
                    </Column>
                    <Column field="quantity" header="Cantidad" style="width: 9.5rem">
                        <template #body="{ index }">
                            <InputNumber v-model="form.items[index].quantity" fluid class="w-full" showButtons
                                buttonLayout="horizontal" :step="1" :min="1" />
                        </template>
                    </Column>
                    <Column field="unit_price" header="Precio Unit." style="width: 9.5rem">
                        <template #body="{ index }">
                            <InputNumber placeholder="$0.00" v-model="form.items[index].unit_price"
                                mode="currency" currency="MXN" locale="es-MX" fluid class="w-full" />
                        </template>
                    </Column>
                    <Column field="line_total" header="Total">
                        <template #body="{ data }">{{ formatCurrency(data.line_total) }}</template>
                    </Column>
                    <Column style="width: 4rem">
                        <template #body="{ index }">
                            <Button @click="confirmRemoveItem($event, index)" icon="pi pi-trash" text rounded
                                size="small" severity="danger" />
                        </template>
                    </Column>
                </DataTable>
                    <Message v-if="form.errors.items" severity="error" variant="simple" size="small" class="mt-2">
                        {{ form.errors.items }}
                    </Message>

                    <div class="mt-4 flex flex-col gap-3 rounded-2xl bg-gray-50 p-4 dark:bg-[#1a1a1a]">
                        <div class="flex items-center justify-between gap-4">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white m-0">
                                    Desglosar impuestos (IVA 16%)
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                                    Suma el IVA al total o indícalo como incluido en tus precios.
                                </p>
                            </div>
                            <ToggleSwitch v-model="includeTax" inputId="include_tax" class="shrink-0" />
                        </div>

                        <SelectButton v-if="includeTax" v-model="taxType" :options="taxOptions" optionLabel="label"
                            optionValue="value" :allowEmpty="false" class="w-full sm:w-auto" />

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="flex min-w-0 flex-col gap-1.5">
                                <label for="quote-subtotal"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Subtotal
                                </label>
                                <InputNumber id="quote-subtotal" :modelValue="form.subtotal" mode="currency"
                                    currency="MXN" locale="es-MX" placeholder="$0.00" readonly fluid />
                            </div>

                            <div class="flex min-w-0 flex-col gap-1.5">
                                <label for="quote-discount"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Descuento
                                </label>
                                <InputNumber id="quote-discount" v-model="form.total_discount" mode="currency"
                                    currency="MXN" locale="es-MX" placeholder="$0.00" fluid />
                                <Message v-if="form.errors.total_discount" severity="error" variant="simple"
                                    size="small">
                                    {{ form.errors.total_discount }}
                                </Message>
                            </div>

                            <div class="flex min-w-0 flex-col gap-1.5">
                                <label for="quote-tax"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Impuestos
                                </label>
                                <InputNumber id="quote-tax" :modelValue="form.total_tax" mode="currency"
                                    currency="MXN" locale="es-MX" placeholder="$0.00" readonly fluid />
                            </div>

                            <div class="flex min-w-0 flex-col gap-1.5">
                                <label for="quote-shipping"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Costo de envío o visita
                                </label>
                                <InputNumber id="quote-shipping" v-model="form.shipping_cost" mode="currency"
                                    currency="MXN" locale="es-MX" placeholder="$0.00" fluid />
                                <Message v-if="form.errors.shipping_cost" severity="error" variant="simple"
                                    size="small">
                                    {{ form.errors.shipping_cost }}
                                </Message>
                            </div>
                        </div>

                        <div class="flex flex-col gap-1 border-t border-gray-200 pt-3 dark:border-[#3a3a3a]">
                            <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">Total</span>
                            <span class="text-3xl font-light tracking-tight text-gray-900 dark:text-white">
                                {{ formatCurrency(form.total_amount) }}
                            </span>
                        </div>
                    </div>
                </FormSectionCard>

                <FormSectionCard title="Envío y notas"
                    description="Dirección de entrega e indicaciones que verá tu cliente en la cotización.">
                    <div class="grid grid-cols-1 gap-4">
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="quote-shipping-address"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Dirección de envío
                            </label>
                            <Textarea id="quote-shipping-address" v-model="form.shipping_address" rows="3" fluid />
                            <Message v-if="form.errors.shipping_address" severity="error" variant="simple"
                                size="small">
                                {{ form.errors.shipping_address }}
                            </Message>
                        </div>

                        <div class="flex min-w-0 flex-col gap-1.5">
                            <label for="quote-notes"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Notas adicionales
                            </label>
                            <Textarea id="quote-notes" v-model="form.notes" rows="3" fluid />
                            <Message v-if="form.errors.notes" severity="error" variant="simple" size="small">
                                {{ form.errors.notes }}
                            </Message>
                        </div>
                    </div>
                </FormSectionCard>

                <FormSectionCard title="Detalles adicionales"
                    description="Campos que definiste para tus cotizaciones.">
                    <template #action>
                        <Button v-if="hasPermission('quotes.manage_custom_fields')" type="button" icon="pi pi-cog"
                            text rounded severity="secondary" aria-label="Gestionar campos personalizados"
                            v-tooltip.left="'Gestionar campos personalizados'" @click="openCustomFieldManager" />
                    </template>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div v-for="field in customFieldDefinitions" :key="field.id"
                            class="flex min-w-0 flex-col gap-1.5">
                            <label :for="field.key"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                {{ field.name }}
                            </label>
                            <InputText v-if="field.type === 'text'" :id="field.key"
                                v-model="form.custom_fields[field.key]" fluid />
                            <InputNumber v-if="field.type === 'number'" :id="field.key"
                                v-model="form.custom_fields[field.key]" fluid />
                            <Textarea v-if="field.type === 'textarea'" :id="field.key"
                                v-model="form.custom_fields[field.key]" rows="2" fluid />
                            <ToggleSwitch v-if="field.type === 'boolean'" :id="field.key"
                                v-model="form.custom_fields[field.key]" />
                            <PatternLock v-if="field.type === 'pattern'" :id="field.key"
                                v-model="form.custom_fields[field.key]" />
                            <Select v-if="field.type === 'select'" :id="field.key"
                                v-model="form.custom_fields[field.key]" :options="field.options"
                                placeholder="Selecciona una opción" fluid />
                            <div v-if="field.type === 'checkbox'" class="flex flex-col gap-2">
                                <div v-for="option in field.options" :key="option" class="flex items-center gap-2">
                                    <Checkbox :inputId="`${field.key}-${option}`"
                                        v-model="form.custom_fields[field.key]" :value="option" />
                                    <label :for="`${field.key}-${option}`"
                                        class="text-sm text-gray-700 dark:text-gray-300">
                                        {{ option }}
                                    </label>
                                </div>
                            </div>
                            <Message v-if="form.errors[`custom_fields.${field.key}`]" severity="error"
                                variant="simple" size="small">
                                {{ form.errors[`custom_fields.${field.key}`] }}
                            </Message>
                        </div>

                        <p v-if="!customFieldDefinitions.length"
                            class="col-span-full m-0 text-center text-sm text-gray-500 dark:text-gray-400">
                            Todavía no tienes campos adicionales.
                            <template v-if="hasPermission('quotes.manage_custom_fields')">
                                Agrégalos con el botón de configuración de esta tarjeta.
                            </template>
                            <template v-else>
                                Pide a un administrador que agregue los que necesites.
                            </template>
                        </p>
                    </div>
                </FormSectionCard>
            </form>
        </div>

        <CreateCustomerModal v-model:visible="showCustomerModal" @created="handleNewCustomer" />

        <Menu id="quote-item-type-menu" ref="itemTypeMenu" :model="itemTypeMenuItems" :popup="true" :pt="menuPt">
            <template #item="{ item }">
                <div class="flex w-full items-center gap-2">
                    <i :class="[item.icon, '!text-sm']" aria-hidden="true"></i>
                    <span class="flex-1 text-sm">{{ item.label }}</span>
                    <i v-if="item.selected" class="pi pi-check !text-xs text-accent-green-strong"
                        aria-hidden="true"></i>
                </div>
            </template>
        </Menu>

        <SelectVariantModal
            v-model:visible="showVariantModal"
            :item="productForVariantSelection"
            :type="variantModalType"
            @variant-selected="handleVariantSelected"
        />

        <ManageCustomFields ref="manageFieldsComponent" module="quotes" :definitions="props.customFieldDefinitions" />

        <ConfirmPopup group="concept-delete" />

    </AppLayout>
</template>