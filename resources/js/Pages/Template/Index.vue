<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/Tables/PageHeader.vue';
import TableToolbar from '@/Components/Tables/TableToolbar.vue';
import FilterPanel from '@/Components/Tables/FilterPanel.vue';
import TableCardList from '@/Components/Tables/TableCardList.vue';
import EmptyState from '@/Components/Tables/EmptyState.vue';
import { dataTablePt, menuPt, selectPt, tagPt } from '@/Components/Tables/pt';
import { usePermissions } from '@/Composables';
import { TEMPLATE_TYPE_CATALOG } from '@/Support/printing/templateTypes';
import {
    TYPE_RANK_FIELD,
    sortTemplates,
    withTypeRank,
} from '@/Support/printing/templateOrder';

const props = defineProps({
    templates: { type: Array, default: () => [] },
    templateLimit: { type: Number, default: -1 },
    templateUsage: { type: Number, default: 0 },
});

const confirm = useConfirm();
const { hasPermission } = usePermissions();

// ──────────────────────────────────────
// Catálogos de presentación
// ──────────────────────────────────────
const TYPE_CATALOG = TEMPLATE_TYPE_CATALOG;

const UNKNOWN_TYPE = { label: 'Sin tipo', icon: 'pi pi-file', severity: 'secondary' };

const CONTEXT_CATALOG = {
    pos: 'Punto de venta',
    transaction: 'Historial de ventas',
    product: 'Productos',
    service_order: 'Órdenes de servicio',
    quote: 'Cotizaciones',
    customer: 'Clientes',
    cash_register: 'Corte de caja',
    gift_card: 'Tarjeta de regalo',
    general: 'General',
};

const typeConfig = (type) => TYPE_CATALOG[type] ?? UNKNOWN_TYPE;

// A template prints in one or several modules, so the label lists all of them.
const templateContexts = (template) =>
    template.context_types?.length ? template.context_types : [template.context_type ?? 'general'];

const contextLabel = (template) =>
    templateContexts(template)
        .map((contextType) => CONTEXT_CATALOG[contextType] ?? 'General')
        .join(' · ');

// El límite llega como -1 cuando el plan no lo restringe.
const limitReached = computed(
    () => props.templateLimit !== -1 && props.templateUsage >= props.templateLimit,
);

// ──────────────────────────────────────
// Búsqueda, filtro rápido y filtros (el listado por suscripción es corto)
// ──────────────────────────────────────
const search = ref('');
const activeType = ref('all');
const isFiltersOpen = ref(false);

const typeTabs = computed(() => {
    const counts = props.templates.reduce((totals, template) => {
        totals[template.type] = (totals[template.type] ?? 0) + 1;

        return totals;
    }, {});

    const tabs = [{ label: `Todas (${props.templates.length})`, value: 'all' }];

    Object.entries(TYPE_CATALOG).forEach(([value, config]) => {
        if (counts[value]) {
            tabs.push({ label: `${config.label} (${counts[value]})`, value });
        }
    });

    return tabs;
});

// Si desaparece el último registro de un tipo, la pestaña activa vuelve a "Todas".
watch(() => props.templates, (templates) => {
    if (activeType.value !== 'all' && !templates.some((template) => template.type === activeType.value)) {
        activeType.value = 'all';
    }
});

const DEFAULT_FILTERS = { contextType: null, branchId: null, autoSelected: null };
const filters = reactive({ ...DEFAULT_FILTERS });

const activeFilterCount = computed(
    () => Object.values(filters).filter((value) => value !== null && value !== '').length,
);

const contextOptions = computed(
    () => Object.entries(CONTEXT_CATALOG).map(([value, label]) => ({ value, label })),
);

const branchOptions = computed(() => {
    const branches = new Map();

    props.templates.forEach((template) => {
        (template.branches ?? []).forEach((branch) => branches.set(branch.id, branch.name));
    });

    return [...branches].map(([value, label]) => ({ value, label }));
});

const autoSelectOptions = [
    { label: 'Con autoselección', value: 'yes' },
    { label: 'Sin autoselección', value: 'no' },
];

const filteredTemplates = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.templates.filter((template) => {
        if (activeType.value !== 'all' && template.type !== activeType.value) {
            return false;
        }

        if (filters.contextType && !templateContexts(template).includes(filters.contextType)) {
            return false;
        }

        if (filters.branchId && !(template.branches ?? []).some((branch) => branch.id === filters.branchId)) {
            return false;
        }

        if (filters.autoSelected === 'yes' && !template.is_default) {
            return false;
        }

        if (filters.autoSelected === 'no' && template.is_default) {
            return false;
        }

        if (term === '') {
            return true;
        }

        const haystack = [
            template.name,
            typeConfig(template.type).label,
            contextLabel(template),
            ...(template.branches ?? []).map((branch) => branch.name),
        ];

        return haystack.filter(Boolean).some((value) => String(value).toLowerCase().includes(term));
    });
});

const resetFilters = () => Object.assign(filters, DEFAULT_FILTERS);

const resetAll = () => {
    search.value = '';
    activeType.value = 'all';
    resetFilters();
};

const hasActiveQuery = computed(
    () => search.value !== '' || activeType.value !== 'all' || activeFilterCount.value > 0,
);

const emptyMessage = computed(() => (hasActiveQuery.value
    ? 'No hay plantillas que coincidan con la búsqueda o los filtros aplicados.'
    : 'Aún no has creado ninguna plantilla de impresión.'));

// ──────────────────────────────────────
// Orden
// ──────────────────────────────────────
// By default the templates are grouped by type: a merchant finds the tickets
// together and the labels together instead of a list that looks shuffled
// (several templates share the same creation second, so ordering by date alone
// left them in an arbitrary order).
const sortField = ref(TYPE_RANK_FIELD);
const sortOrder = ref(1); // 1 = ascendente, -1 = descendente

const sortOptions = [
    { label: 'Tipo de documento', value: `${TYPE_RANK_FIELD}:asc` },
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Más antiguas', value: 'created_at:asc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Nombre (Z-A)', value: 'name:desc' },
    { label: 'Autoselección primero', value: 'is_default:desc' },
];

const sortValue = computed({
    get: () => `${sortField.value ?? TYPE_RANK_FIELD}:${sortOrder.value === 1 ? 'asc' : 'desc'}`,
    set: (value) => {
        const [field, order] = String(value ?? '').split(':');

        if (!field || !order) {
            return;
        }

        sortField.value = field;
        sortOrder.value = order === 'asc' ? 1 : -1;
    },
});

/** Active column and direction, read by the comparator of the support module. */
const activeSort = computed(() => ({ field: sortField.value, order: sortOrder.value }));

// La tabla ordena con PrimeVue; las tarjetas de móvil replican el mismo criterio.
const sortedTemplates = computed(() => sortTemplates(filteredTemplates.value, activeSort.value));

// The table sorts on its own, so it receives the place of the type as a field:
// the column "Tipo" is sortable without exposing the internal name of the type.
// The base list is already ordered, which settles the ties of PrimeVue.
const tableTemplates = computed(() => sortTemplates(withTypeRank(filteredTemplates.value), activeSort.value));

// ──────────────────────────────────────
// Crear, editar, autoselección y eliminar
// ──────────────────────────────────────
const canEditTemplates = computed(() => hasPermission('settings.templates.edit'));

const newTemplateMenu = ref();
const toggleNewTemplateMenu = (event) => newTemplateMenu.value.toggle(event);

const createTemplate = (type) => router.get(route('print-templates.create', { type }));

const editTemplate = (template) => router.get(route('print-templates.edit', template.id));

const newTemplateOptions = computed(() => {
    const options = [
        { label: 'Ticket de venta', icon: 'pi pi-receipt', command: () => createTemplate('ticket_venta') },
        { label: 'Etiqueta', icon: 'pi pi-tags', command: () => createTemplate('etiqueta') },
    ];

    if (hasPermission('quotes.access')) {
        options.push({
            label: 'Cotización (carta o A4)',
            icon: 'pi pi-file-pdf',
            command: () => createTemplate('cotizacion'),
        });
    }

    if (hasPermission('services.orders.access')) {
        options.push({
            label: 'Recibo de servicio (carta o A4)',
            icon: 'pi pi-wrench',
            command: () => createTemplate('recibo_servicio'),
        });
    }

    if (hasPermission('pos.sell_gift_cards')) {
        options.push({
            label: 'Tarjeta de regalo',
            icon: 'pi pi-gift',
            command: () => createTemplate('tarjeta_regalo'),
        });
    }

    return options;
});

const toggleDefault = (template) => {
    router.patch(route('print-templates.toggle-default', template.id), {}, { preserveScroll: true });
};

const confirmDelete = (template) => {
    confirm.require({
        header: 'Eliminar plantilla',
        message: `¿Eliminar la plantilla "${template.name}"? Esta acción no se puede deshacer.`,
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        acceptClass: 'p-button-danger',
        accept: () => router.delete(route('print-templates.destroy', template.id), { preserveScroll: true }),
    });
};

// Menú de acciones por fila
const rowMenu = ref();
const templateForMenu = ref(null);

const toggleRowMenu = (event, template) => {
    templateForMenu.value = template;
    rowMenu.value.toggle(event);
};

const rowMenuItems = computed(() => {
    const template = templateForMenu.value;

    if (!template) {
        return [];
    }

    return [
        {
            label: 'Editar plantilla',
            icon: 'pi pi-pencil',
            visible: canEditTemplates.value,
            command: () => editTemplate(template),
        },
        {
            label: template.is_default ? 'Quitar autoselección' : 'Usar como predeterminada',
            icon: 'pi pi-star',
            visible: canEditTemplates.value,
            command: () => toggleDefault(template),
        },
        { separator: true },
        {
            label: 'Eliminar',
            icon: 'pi pi-trash',
            class: 'text-red-500',
            visible: hasPermission('settings.templates.delete'),
            command: () => confirmDelete(template),
        },
    ];
});

// Toda la fila abre la plantilla, salvo que el click venga de un control.
const openTemplate = (template) => {
    if (canEditTemplates.value) {
        editTemplate(template);
    }
};

const onRowClick = (event) => {
    const target = event.originalEvent.target;

    if (target.closest('button') || target.closest('.p-button') || target.closest('.p-checkbox')) {
        return;
    }

    openTemplate(event.data);
};

// Punto de telemetría: verde y latiendo cuando la plantilla se autoselecciona.
const defaultDotClass = (isDefault) => (isDefault
    ? 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)] animate-pulse'
    : 'bg-gray-400 dark:bg-gray-500');
</script>

<template>
    <Head title="Plantillas personalizadas" />

    <AppLayout title="Plantillas personalizadas">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4">
            <PageHeader title="Plantillas personalizadas">
                <template #actions>
                    <Button
                        v-if="hasPermission('settings.templates.create')"
                        label="Nueva plantilla"
                        icon="pi pi-chevron-down"
                        iconPos="right"
                        severity="warning"
                        :disabled="limitReached"
                        class="flex-grow md:flex-none"
                        aria-haspopup="true"
                        aria-controls="new-template-menu"
                        v-tooltip.bottom="limitReached ? `Límite de ${templateLimit} plantillas alcanzado` : 'Crear plantilla'"
                        @click="toggleNewTemplateMenu"
                    />
                </template>
            </PageHeader>

            <!-- Aviso de límite del plan -->
            <div
                v-if="limitReached"
                class="bg-accent-orange-soft border border-gray-200 dark:border-[#3a3a3a] rounded-border p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4"
            >
                <div class="flex items-center gap-3">
                    <i class="pi pi-exclamation-circle text-accent-orange-strong !text-xl"></i>
                    <div>
                        <p class="font-bold text-sm text-gray-900 dark:text-white m-0">Límite de plantillas alcanzado</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400 m-0 mt-0.5">
                            Usas {{ templateUsage }} de {{ templateLimit }} plantillas incluidas en tu plan actual.
                        </p>
                    </div>
                </div>
                <Link :href="route('subscription.manage')">
                    <Button label="Mejorar plan" size="small" severity="warning" />
                </Link>
            </div>

            <TableToolbar
                v-model:search="search"
                placeholder="Buscar por nombre, tipo, módulo o sucursal..."
                :tabs="typeTabs"
                :active-tab="activeType"
                :filter-count="activeFilterCount"
                :sort-options="sortOptions"
                :sort-value="sortValue"
                @update:active-tab="activeType = $event"
                @update:sort-value="sortValue = $event"
                @open-filters="isFiltersOpen = true"
            />

            <FilterPanel
                v-model:visible="isFiltersOpen"
                title="Filtros de plantillas"
                :active-count="activeFilterCount"
                @clear="resetFilters"
                @apply="isFiltersOpen = false"
            >
                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Módulo</label>
                    <Select
                        v-model="filters.contextType"
                        :options="contextOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todos los módulos"
                        showClear
                        :pt="selectPt"
                    />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Sucursal</label>
                    <Select
                        v-model="filters.branchId"
                        :options="branchOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todas las sucursales"
                        showClear
                        :pt="selectPt"
                    />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Autoselección</label>
                    <Select
                        v-model="filters.autoSelected"
                        :options="autoSelectOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Todas las plantillas"
                        showClear
                        :pt="selectPt"
                    />
                </div>
            </FilterPanel>

            <!-- Tabla de plantillas (escritorio) -->
            <div class="hidden md:block bg-panel dark:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] rounded-border overflow-hidden">
                <DataTable
                    :value="tableTemplates"
                    v-model:sort-field="sortField"
                    v-model:sort-order="sortOrder"
                    dataKey="id"
                    removableSort
                    rowHover
                    :class="canEditTemplates ? 'cursor-pointer' : ''"
                    tableStyle="min-width: 60rem"
                    :pt="dataTablePt"
                    @row-click="onRowClick"
                >
                    <Column field="name" header="Plantilla" sortable style="min-width: 16rem">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="defaultDotClass(data.is_default)"></span>
                                <div class="flex flex-col gap-0.5 min-w-0">
                                    <span class="font-medium text-gray-900 dark:text-white truncate">{{ data.name }}</span>
                                    <span class="text-2xs text-gray-500 uppercase tracking-widest flex items-center gap-1 min-w-0">
                                        <i class="pi pi-box !text-3xs shrink-0"></i>
                                        <span class="truncate">{{ contextLabel(data) }}</span>
                                    </span>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column :field="TYPE_RANK_FIELD" header="Tipo" sortable style="min-width: 14rem">
                        <template #body="{ data }">
                            <Tag
                                :value="typeConfig(data.type).label"
                                :severity="typeConfig(data.type).severity"
                                :icon="typeConfig(data.type).icon"
                                :pt="tagPt"
                            />
                        </template>
                    </Column>

                    <Column field="is_default" header="Autoselección" sortable style="min-width: 11rem">
                        <template #body="{ data }">
                            <span
                                v-if="data.is_default"
                                class="flex items-center gap-1.5 text-accent-green-strong"
                                v-tooltip.top="'Se selecciona automáticamente al imprimir'"
                            >
                                <i class="pi pi-check-circle !text-sm"></i>
                                <span class="text-2xs uppercase tracking-widest font-bold">Predeterminada</span>
                            </span>
                            <span
                                v-else
                                class="flex items-center gap-1.5 text-gray-500"
                                v-tooltip.top="'Hay que elegirla al imprimir'"
                            >
                                <i class="pi pi-minus !text-xs"></i>
                                <span class="text-2xs uppercase tracking-widest font-bold">Manual</span>
                            </span>
                        </template>
                    </Column>

                    <Column header="Sucursales" style="min-width: 14rem">
                        <template #body="{ data }">
                            <div class="flex flex-wrap gap-1.5">
                                <Tag
                                    v-for="branch in data.branches"
                                    :key="branch.id"
                                    :value="branch.name"
                                    severity="secondary"
                                    :pt="tagPt"
                                />
                                <span v-if="!data.branches || data.branches.length === 0" class="text-sm text-gray-500 italic">
                                    Ninguna
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column headerStyle="width: 5rem; text-align: center">
                        <template #body="{ data }">
                            <Button
                                icon="pi pi-ellipsis-v"
                                text
                                rounded
                                class="!w-8 !h-8"
                                aria-haspopup="true"
                                aria-controls="template-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click.stop="toggleRowMenu($event, data)"
                            />
                        </template>
                    </Column>

                    <template #empty>
                        <EmptyState icon="pi pi-palette" :message="emptyMessage">
                            <template #actions>
                                <Button
                                    v-if="hasActiveQuery"
                                    label="Limpiar filtros"
                                    icon="pi pi-filter-slash"
                                    severity="secondary"
                                    outlined
                                    size="small"
                                    @click="resetAll"
                                />
                                <Button
                                    v-else-if="hasPermission('settings.templates.create')"
                                    label="Nueva plantilla"
                                    icon="pi pi-plus"
                                    severity="warning"
                                    size="small"
                                    @click="toggleNewTemplateMenu"
                                />
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
            </div>

            <!-- Tarjetas de plantillas (móvil) -->
            <TableCardList
                :items="sortedTemplates"
                empty-icon="pi pi-palette"
                :empty-message="emptyMessage"
            >
                <template #item="{ item: template }">
                    <div @click="openTemplate(template)">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="defaultDotClass(template.is_default)"></span>
                                    <p class="text-sm font-medium text-gray-900 dark:text-white truncate m-0">{{ template.name }}</p>
                                </div>
                                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mt-1 flex items-center gap-1 min-w-0">
                                    <i class="pi pi-box !text-3xs shrink-0"></i>
                                    <span class="truncate">{{ contextLabel(template) }}</span>
                                </p>
                            </div>
                            <Tag
                                :value="typeConfig(template.type).label"
                                :severity="typeConfig(template.type).severity"
                                :icon="typeConfig(template.type).icon"
                                :pt="tagPt"
                                class="shrink-0"
                            />
                        </div>

                        <div class="mt-3 flex flex-wrap gap-1.5">
                            <Tag
                                v-for="branch in template.branches"
                                :key="branch.id"
                                :value="branch.name"
                                severity="secondary"
                                :pt="tagPt"
                            />
                            <span
                                v-if="!template.branches || template.branches.length === 0"
                                class="text-2xs uppercase tracking-widest font-bold text-gray-500"
                            >
                                Sin sucursales
                            </span>
                        </div>

                        <div class="mt-3 flex items-center justify-between gap-2">
                            <span
                                class="flex items-center gap-1.5"
                                :class="template.is_default ? 'text-accent-green-strong' : 'text-gray-500'"
                            >
                                <span
                                    class="w-2 h-2 rounded-full"
                                    :class="template.is_default ? 'bg-emerald-500 animate-pulse' : 'bg-gray-400 dark:bg-gray-500'"
                                ></span>
                                <span class="text-2xs font-bold uppercase tracking-widest">
                                    {{ template.is_default ? 'Autoselección' : 'Selección manual' }}
                                </span>
                            </span>
                        </div>

                        <div
                            class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-center justify-end gap-1"
                            @click.stop
                        >
                            <Button
                                v-if="canEditTemplates"
                                icon="pi pi-pencil"
                                text
                                rounded
                                class="!w-9 !h-9"
                                v-tooltip.top="'Editar plantilla'"
                                @click="editTemplate(template)"
                            />
                            <Button
                                icon="pi pi-ellipsis-v"
                                text
                                rounded
                                class="!w-9 !h-9"
                                aria-haspopup="true"
                                aria-controls="template-overlay-menu"
                                v-tooltip.top="'Más acciones'"
                                @click="toggleRowMenu($event, template)"
                            />
                        </div>
                    </div>
                </template>

                <template #empty>
                    <EmptyState icon="pi pi-palette" :message="emptyMessage">
                        <template #actions>
                            <Button
                                v-if="hasActiveQuery"
                                label="Limpiar filtros"
                                icon="pi pi-filter-slash"
                                severity="secondary"
                                outlined
                                size="small"
                                @click="resetAll"
                            />
                            <Button
                                v-else-if="hasPermission('settings.templates.create')"
                                label="Nueva plantilla"
                                icon="pi pi-plus"
                                severity="warning"
                                size="small"
                                @click="toggleNewTemplateMenu"
                            />
                        </template>
                    </EmptyState>
                </template>
            </TableCardList>

            <Menu ref="newTemplateMenu" id="new-template-menu" :model="newTemplateOptions" :popup="true" :pt="menuPt" />
            <Menu ref="rowMenu" id="template-overlay-menu" :model="rowMenuItems" :popup="true" :pt="menuPt" />
        </div>
    </AppLayout>
</template>

