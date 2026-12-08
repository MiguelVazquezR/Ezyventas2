<script setup>
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';

const props = defineProps({
    form: { type: Object, required: true },
});

const confirm = useConfirm();

const hasBilling = computed(() => usePage().props.auth.active_modules?.includes('module_billing'));
const hasOnlineStore = computed(() => usePage().props.auth.active_modules?.includes('module_online_store'));

const openPills = ref([]);

const pills = computed(() => [
    { key: 'cost', label: 'Costo' },
    ...(hasBilling.value ? [{ key: 'taxes', label: 'Impuestos (SAT)' }] : []),
    { key: 'channels', label: 'Canales de venta' },
]);

const satUnitOptions = [
    { value: 'H87', label: 'H87 - Pieza', description: 'Artículos individuales / productos físicos' },
    { value: 'E48', label: 'E48 - Unidad de servicio', description: 'Servicios (consultoría, honorarios, comisiones)' },
    { value: 'KGM', label: 'KGM - Kilogramo', description: 'Materiales, alimentos a granel, peso' },
    { value: 'LTR', label: 'LTR - Litro', description: 'Líquidos, insumos' },
    { value: 'MTR', label: 'MTR - Metro', description: 'Telas, cables, construcción' },
    { value: 'XBX', label: 'XBX - Caja', description: 'Empaques o ventas agrupadas' },
    { value: 'XPK', label: 'XPK - Paquete', description: 'Kits o venta agrupada' },
    { value: 'DAY', label: 'DAY - Día', description: 'Arrendamiento de equipo, hospedaje' },
    { value: 'HUR', label: 'HUR - Hora', description: 'Soporte por tiempo, asesorías' },
    { value: 'MON', label: 'MON - Mes', description: 'Suscripciones, rentas' },
    { value: 'ACT', label: 'ACT - Actividad', description: 'Servicios por avance' },
];

const isBulk = computed(() => props.form.product_type === 'bulk');

// StoreProductRequest exige al menos 2 piezas por nivel; a granel la cantidad
// admite decimales (2.5 kg), por eso solo cambia la precisión.
const VOLUME_MIN_QUANTITY = 2;

const volumeDecimals = computed(() => (isBulk.value ? 3 : 0));

// Margen sobre el costo: solo se muestra cuando el comerciante captura ambos precios.
const profit = computed(() => {
    const cost = Number(props.form.cost_price);
    const price = Number(props.form.selling_price);

    if (!cost || cost <= 0 || !price || price <= 0) {
        return null;
    }

    const amount = price - cost;

    return { amount, percentage: (amount / cost) * 100, isLoss: amount < 0 };
});

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);

// Ahorro que recibe el cliente frente al precio al público: ayuda a detectar
// niveles mal capturados antes de guardar.
const tierSaving = (tier) => {
    const basePrice = Number(props.form.selling_price);
    const tierPrice = Number(tier.price);

    if (!basePrice || basePrice <= 0 || !tierPrice || tierPrice <= 0 || tierPrice >= basePrice) {
        return null;
    }

    return (((basePrice - tierPrice) / basePrice) * 100).toFixed(1);
};

const addVolumePrice = () => {
    if (!props.form.price_tiers) {
        props.form.price_tiers = [];
    }

    props.form.price_tiers.push({ min_quantity: VOLUME_MIN_QUANTITY, price: null });
};

const removeVolumePrice = (index) => {
    confirm.require({
        header: 'Eliminar precio por volumen',
        message: '¿Eliminar este nivel de precio? Los demás niveles se conservan.',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => props.form.price_tiers.splice(index, 1),
    });
};

// Un error de validación nunca debe quedar oculto dentro de una píldora.
const revealPill = (key) => {
    if (!openPills.value.includes(key)) {
        openPills.value.push(key);
    }
};

watch(() => props.form.errors, () => {
    if (props.form.errors.cost_price) {
        revealPill('cost');
    }

    if (hasBilling.value && (props.form.errors.sat_product_code || props.form.errors.sat_unit_code)) {
        revealPill('taxes');
    }

    if (hasOnlineStore.value && props.form.errors.online_price) {
        revealPill('channels');
    }
}, { deep: true });
</script>

<template>
    <FormSectionCard title="Precios" description="Un solo precio basta para vender en caja.">
        <div
            class="hidden items-center justify-between gap-2 px-1 text-2xs uppercase tracking-widest font-bold text-gray-500 sm:flex">
            <span>Lista</span>
            <span>Precio con IVA</span>
        </div>

        <div
            class="mt-2 flex flex-col gap-2 border-t border-gray-200 pt-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4 dark:border-[#3a3a3a]">
            <div class="min-w-0">
                <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Precio al público</p>
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                    Se usa en el punto de venta y en la tienda en línea.
                </p>
            </div>

            <div class="w-full shrink-0 sm:w-40">
                <InputNumber v-model="form.selling_price" mode="currency" currency="MXN" locale="es-MX" :min="0"
                    size="large" fluid placeholder="$0.00" />
            </div>
        </div>

        <Message v-if="form.errors.selling_price" severity="error" variant="simple" size="small">
            {{ form.errors.selling_price }}
        </Message>

        <p v-if="profit" class="text-sm m-0 mt-2"
            :class="profit.isLoss ? 'text-red-600 dark:text-red-400' : 'text-accent-green-strong'">
            {{ profit.isLoss ? 'Pérdida' : 'Utilidad' }} de {{ formatCurrency(profit.amount) }} por pieza
            ({{ profit.percentage.toFixed(1) }}% sobre el costo).
        </p>

        <!-- Lista de precios: cada nivel se guarda en products.price_tiers -->
        <div class="mt-4 pt-3 border-t border-gray-200 dark:border-[#3a3a3a]">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Lista de precios por volumen</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                        Cobra otro precio cuando te compran cierta cantidad. Se guarda junto con el producto.
                    </p>
                </div>

                <Button type="button" text size="small" icon="pi pi-plus" label="Agregar nivel" class="shrink-0"
                    @click="addVolumePrice" />
            </div>

            <p v-if="!form.price_tiers?.length"
                class="mt-3 mb-0 rounded-2xl border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
                Sin niveles de precio: todos pagan el precio al público.
            </p>

            <div v-else class="mt-3 flex flex-col gap-3">
                <div v-for="(tier, index) in form.price_tiers" :key="index"
                    class="rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                    <div class="flex items-end gap-2">
                        <div class="flex w-24 shrink-0 flex-col gap-1">
                            <label :for="`product-tier-quantity-${index}`"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Desde
                            </label>
                            <InputNumber :inputId="`product-tier-quantity-${index}`" v-model="tier.min_quantity"
                                :min="VOLUME_MIN_QUANTITY" :minFractionDigits="0" :maxFractionDigits="volumeDecimals"
                                size="small" fluid />
                        </div>

                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <label :for="`product-tier-price-${index}`"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                Precio unitario
                            </label>
                            <InputNumber :inputId="`product-tier-price-${index}`" v-model="tier.price" mode="currency"
                                currency="MXN" locale="es-MX" :min="0" size="small" fluid placeholder="$0.00" />
                        </div>

                        <Button type="button" icon="pi pi-trash" text rounded severity="danger"
                            aria-label="Eliminar nivel de precio" @click="removeVolumePrice(index)" />
                    </div>

                    <p v-if="tierSaving(tier)" class="text-xs text-accent-green-strong m-0 mt-2">
                        {{ tierSaving(tier) }}% menos que el precio al público.
                    </p>

                    <Message v-if="form.errors[`price_tiers.${index}.min_quantity`]" severity="error"
                        variant="simple" size="small">
                        {{ form.errors[`price_tiers.${index}.min_quantity`] }}
                    </Message>
                    <Message v-if="form.errors[`price_tiers.${index}.price`]" severity="error" variant="simple"
                        size="small">
                        {{ form.errors[`price_tiers.${index}.price`] }}
                    </Message>
                </div>
            </div>

            <Message v-if="form.errors.price_tiers" severity="error" variant="simple" size="small">
                {{ form.errors.price_tiers }}
            </Message>
        </div>
        <template #footer>
            <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
                <div v-if="isOpen('cost')" class="mt-4 flex flex-col gap-1.5">
                    <label for="product-cost" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Costo de compra
                    </label>
                    <InputNumber id="product-cost" v-model="form.cost_price" mode="currency" currency="MXN"
                        locale="es-MX" :min="0" fluid placeholder="$0.00" />
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                        Lo que te cuesta a ti. Nunca se muestra al cliente.
                    </p>
                    <Message v-if="form.errors.cost_price" severity="error" variant="simple" size="small">
                        {{ form.errors.cost_price }}
                    </Message>
                </div>

                <div v-if="isOpen('taxes')" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="product-sat-code"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Clave de producto (SAT)
                        </label>
                        <InputText id="product-sat-code" v-model="form.sat_product_code" :maxlength="8" fluid
                            placeholder="01010101" />
                        <p class="text-xs text-gray-500 dark:text-gray-400 m-0">Solo si emites facturas.</p>
                        <Message v-if="form.errors.sat_product_code" severity="error" variant="simple" size="small">
                            {{ form.errors.sat_product_code }}
                        </Message>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="product-sat-unit"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            Clave de unidad (SAT)
                        </label>
                        <Select id="product-sat-unit" v-model="form.sat_unit_code" :options="satUnitOptions"
                            optionLabel="label" optionValue="value" placeholder="Selecciona una clave" filter showClear
                            fluid>
                            <template #option="slotProps">
                                <div class="flex flex-col">
                                    <span class="text-sm font-medium">{{ slotProps.option.label }}</span>
                                    <span class="text-xs text-gray-500">{{ slotProps.option.description }}</span>
                                </div>
                            </template>
                        </Select>
                        <p class="text-xs text-gray-500 dark:text-gray-400 m-0">Solo si emites facturas.</p>
                        <Message v-if="form.errors.sat_unit_code" severity="error" variant="simple" size="small">
                            {{ form.errors.sat_unit_code }}
                        </Message>
                    </div>
                </div>
                <div v-if="isOpen('channels')" class="mt-4 flex flex-col gap-3">
                    <div
                        class="flex items-start justify-between gap-4 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] p-3">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900 dark:text-white m-0">
                                Mostrar en punto de venta
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                                Si lo desactivas se trata como insumo interno: controlas su stock, pero no aparece en
                                caja.
                            </p>
                        </div>
                        <ToggleSwitch v-model="form.show_in_pos" class="shrink-0"
                            aria-label="Mostrar en punto de venta" />
                    </div>

                    <template v-if="hasOnlineStore">
                        <div
                            class="flex items-start justify-between gap-4 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] p-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white m-0">
                                    Mostrar en tienda en línea
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                                    Aparece en tu tienda pública y puede tener un precio distinto al de caja.
                                </p>
                            </div>
                            <ToggleSwitch v-model="form.show_online" class="shrink-0"
                                aria-label="Mostrar en tienda en línea" />
                        </div>

                        <div v-if="form.show_online" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="flex flex-col gap-1.5">
                                <label for="product-online-price"
                                    class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Precio en línea
                                </label>
                                <InputNumber id="product-online-price" v-model="form.online_price" mode="currency"
                                    currency="MXN" locale="es-MX" :min="0" fluid placeholder="Igual al de caja" />
                                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                                    Déjalo vacío para usar el precio al público.
                                </p>
                                <Message v-if="form.errors.online_price" severity="error" variant="simple"
                                    size="small">
                                    {{ form.errors.online_price }}
                                </Message>
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                                    Destacar en tienda
                                </span>
                                <div class="flex items-center gap-3">
                                    <ToggleSwitch v-model="form.is_featured" class="shrink-0"
                                        aria-label="Destacar en tienda" />
                                    <span class="text-sm text-gray-600 dark:text-gray-400">
                                        Aparece en la sección de destacados.
                                    </span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </DisclosurePills>
        </template>
    </FormSectionCard>
</template>
