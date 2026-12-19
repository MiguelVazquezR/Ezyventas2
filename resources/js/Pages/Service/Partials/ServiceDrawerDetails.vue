<script setup>
import { ref, computed, watch } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

const props = defineProps({
    service: {
        type: Object,
        required: true,
    },
    canSeeDetails: {
        type: Boolean,
        default: false,
    },
    canEdit: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['go-to-details', 'go-to-edit']);

const formatCurrency = (value) => {
    const num = Number(value);

    if (isNaN(num)) return '$0.00';

    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(num);
};

// --- LÓGICA DE PAGINACIÓN VIRTUAL Y BÚSQUEDA DE VARIANTES ---
const variantSearch = ref('');
const visibleVariantsCount = ref(50); // Mostramos solo 50 iniciales para no congelar el DOM

const filteredVariants = computed(() => {
    if (!props.service || !props.service.variants) return [];

    let variants = props.service.variants;

    if (variantSearch.value.trim()) {
        const term = variantSearch.value.toLowerCase().trim();
        variants = variants.filter((variant) => variant.name.toLowerCase().includes(term));
    }

    return variants;
});

const displayedVariants = computed(() => filteredVariants.value.slice(0, visibleVariantsCount.value));

watch(() => props.service, () => {
    variantSearch.value = '';
    visibleVariantsCount.value = 50;
});

const loadMoreVariants = () => {
    visibleVariantsCount.value += 50;
};

// --- TESLA UI PASS-THROUGH (PT) ---
const inputPt = {
    root: { class: 'transition-colors !py-2 !text-sm w-full' },
};

const tagPt = {
    root: { class: '!px-2 !py-0.5 !text-3xs !uppercase !tracking-widest !font-bold' },
};
</script>

<template>
    <div class="flex h-full flex-col">
        <!-- Contenedor scrolleable -->
        <div class="custom-scrollbar flex-1 space-y-4 overflow-y-auto p-4 pb-6 md:p-6">

            <!-- Identidad -->
            <section class="rounded-3xl border border-gray-200 bg-white p-5 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent-blue-soft">
                        <i class="pi pi-wrench !text-xl text-accent-blue-strong" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <h3 class="m-0 truncate text-lg font-semibold leading-tight text-gray-900 dark:text-white" :title="service.name">
                            {{ service.name }}
                        </h3>
                        <p class="m-0 mt-1 flex items-center gap-1 truncate text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            <i class="pi pi-tag !text-3xs" aria-hidden="true"></i> {{ service.category?.name || 'General' }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Parámetros operativos -->
            <FormSectionCard title="Parámetros operativos" description="Duración estimada y sucursales donde se ofrece.">
                <dl class="m-0 flex flex-col">
                    <div class="flex items-center justify-between gap-4 border-b border-gray-200 pb-4 dark:border-[#3a3a3a]">
                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Duración estimada</dt>
                        <dd class="m-0 flex items-center gap-1.5 text-sm font-medium text-gray-900 dark:text-white">
                            <i class="pi pi-clock !text-xs text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                            {{ service.duration_estimate || 'Variable' }}
                        </dd>
                    </div>

                    <div class="pt-4">
                        <dt class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Disponible en sucursales</dt>
                        <dd class="m-0 mt-2 flex flex-wrap gap-1.5">
                            <Tag v-for="branch in service.branches"
                                :key="branch.id"
                                :value="branch.name"
                                severity="secondary"
                                :pt="tagPt" />
                            <span v-if="!service.branches || service.branches.length === 0" class="text-sm italic text-gray-500 dark:text-gray-400">
                                No asignado
                            </span>
                        </dd>
                    </div>
                </dl>
            </FormSectionCard>

            <!-- Estructura de precios -->
            <FormSectionCard title="Estructura de precios"
                :description="parseFloat(service.base_price) > 0 ? 'Precio único para este servicio.' : 'El precio depende de la variante elegida.'">
                <!-- Precio fijo -->
                <div v-if="parseFloat(service.base_price) > 0" class="flex items-end justify-between gap-4">
                    <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">Precio general</p>
                    <p class="m-0 text-3xl font-light leading-none tracking-tight text-gray-900 dark:text-white">
                        {{ formatCurrency(service.base_price) }}
                    </p>
                </div>

                <!-- Variantes -->
                <div v-else class="flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-3">
                        <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            Variantes disponibles ({{ service.variants?.length || 0 }})
                        </p>
                        <i class="pi pi-sitemap !text-sm text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                    </div>

                    <!-- Buscador interno -->
                    <IconField v-if="service.variants && service.variants.length > 10" iconPosition="left" class="w-full">
                        <InputIcon class="pi pi-search !text-sm" />
                        <InputText v-model="variantSearch" placeholder="Buscar variante" :pt="inputPt" class="!pl-10" />
                    </IconField>

                    <!-- Lista de variantes -->
                    <ul v-if="displayedVariants.length > 0"
                        class="custom-scrollbar m-0 flex max-h-72 list-none flex-col overflow-y-auto border-t border-gray-200 p-0 pt-2 dark:border-[#3a3a3a]">
                        <li v-for="variant in displayedVariants" :key="variant.id"
                            class="flex items-center justify-between gap-3 rounded-xl px-2 py-2 transition-colors hover:bg-gray-50 dark:hover:bg-[#1a1a1a]">
                            <span class="truncate text-sm text-gray-700 dark:text-gray-300" :title="variant.name">{{ variant.name }}</span>
                            <span class="shrink-0 font-mono text-sm text-gray-900 dark:text-white">{{ formatCurrency(variant.price) }}</span>
                        </li>
                    </ul>

                    <p v-else-if="variantSearch" class="m-0 py-3 text-center text-sm italic text-gray-500 dark:text-gray-400">
                        No se encontraron coincidencias.
                    </p>

                    <div v-if="filteredVariants.length > visibleVariantsCount" class="border-t border-gray-200 pt-3 text-center dark:border-[#3a3a3a]">
                        <Button label="Cargar más modelos"
                            icon="pi pi-refresh"
                            size="small"
                            text
                            rounded
                            @click="loadMoreVariants" />
                    </div>
                </div>
            </FormSectionCard>

            <!-- Descripción -->
            <FormSectionCard title="Descripción del servicio" description="Detalle que ve el cliente al elegir el servicio.">
                <div v-if="service.description"
                    class="prose prose-sm m-0 max-w-none break-words text-gray-700 dark:prose-invert dark:text-gray-300"
                    v-html="service.description">
                </div>
                <p v-else class="m-0 text-sm italic text-gray-500 dark:text-gray-400">
                    No se ha proporcionado una descripción detallada.
                </p>
            </FormSectionCard>
        </div>

        <!-- Acciones fijas del drawer -->
        <div class="flex flex-col gap-2 border-t border-gray-200 bg-white p-4 dark:border-[#3a3a3a] dark:bg-[#232323] md:p-6">
            <Button v-if="canSeeDetails"
                label="Ver detalles completos"
                icon="pi pi-eye"
                rounded
                fluid
                @click="$emit('go-to-details')" />
            <Button v-if="canEdit"
                label="Editar información"
                icon="pi pi-pencil"
                severity="secondary"
                outlined
                rounded
                fluid
                @click="$emit('go-to-edit')" />
        </div>
    </div>
</template>

