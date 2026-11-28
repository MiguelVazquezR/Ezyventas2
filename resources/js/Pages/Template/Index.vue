<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/Composables';

const props = defineProps({
    templates: Array,
    templateLimit: Number,
    templateUsage: Number,
});

// Lógica para verificar si se alcanzó el límite
const limitReached = computed(() => {
    if (props.templateLimit === -1) return false;
    return props.templateUsage >= props.templateLimit;
});

const confirm = useConfirm();
const { hasPermission } = usePermissions();

const confirmDelete = (template) => {
    confirm.require({
        message: `¿Estás seguro de que quieres eliminar la plantilla "${template.name}"?`,
        header: 'Confirmar eliminación',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        acceptLabel: 'Sí, eliminar',
        rejectLabel: 'Cancelar',
        accept: () => {
            router.delete(route('print-templates.destroy', template.id), { preserveScroll: true });
        }
    });
};

// Menú desplegable para "Nueva Plantilla" (Reemplaza al SplitButton)
const newTemplateMenu = ref();
const toggleNewTemplateMenu = (event) => {
    newTemplateMenu.value.toggle(event);
};

const newTemplateOptions = computed(() => {
    const options = [
        {
            label: 'Nuevo ticket de venta',
            icon: 'pi pi-receipt',
            command: () => router.get(route('print-templates.create', { type: 'ticket_venta' }))
        },
        {
            label: 'Nueva etiqueta',
            icon: 'pi pi-tags',
            command: () => router.get(route('print-templates.create', { type: 'etiqueta' }))
        }
    ];

    if (hasPermission('quotes.access')) {
        options.push({
            label: 'Nueva cotización (Carta/A4)',
            icon: 'pi pi-file-pdf',
            command: () => router.get(route('print-templates.create', { type: 'cotizacion' }))
        });
    }

    if (hasPermission('services.orders.access')) {
        options.push({
            label: 'Nuevo recibo de servicio (Carta/A4)',
            icon: 'pi pi-wrench',
            command: () => router.get(route('print-templates.create', { type: 'recibo_servicio' }))
        });
    }

    return options;
});

// Menú de acciones por fila
const templateActionMenu = ref();
const selectedTemplate = ref(null);

const toggleTemplateActionMenu = (event, data) => {
    selectedTemplate.value = data;
    templateActionMenu.value.toggle(event);
};

const templateActionItems = computed(() => {
    if (!selectedTemplate.value) return [];
    const t = selectedTemplate.value;
    return [
        { label: 'Editar plantilla', icon: 'pi pi-pencil', command: () => router.get(route('print-templates.edit', t.id)), visible: hasPermission('settings.templates.edit') },
        { separator: true },
        { label: 'Eliminar', icon: 'pi pi-trash', class: 'text-red-500', command: () => confirmDelete(t), visible: hasPermission('settings.templates.delete') }
    ];
});

// Helper para obtener configuración visual según el tipo
const getTypeConfig = (type) => {
    const config = {
        'ticket_venta': { 
            label: 'Ticket Venta', 
            severity: 'info',
            icon: 'pi pi-receipt' 
        },
        'etiqueta': { 
            label: 'Etiqueta', 
            severity: 'warn',
            icon: 'pi pi-tags' 
        },
        'cotizacion': { 
            label: 'Cotización', 
            severity: 'danger',
            icon: 'pi pi-file-pdf' 
        },
        'recibo_servicio': {
            label: 'Recibo Servicio',
            severity: 'success',
            icon: 'pi pi-wrench'
        }
    };

    return config[type] || { 
        label: type?.replace('_', ' ') || 'Desconocido', 
        severity: 'secondary', 
        icon: 'pi pi-file' 
    };
};

const getContextLabel = (type) => {
    const labels = {
        'pos': 'Punto de venta',
        'transaction': 'Historial de ventas',
        'product': 'Productos',
        'service_order': 'Órdenes de servicio',
        'quote': 'Cotizaciones',
        'customer': 'Clientes',
        'cash_register': 'Corte de caja',
        'general': 'General',
    };
    return labels[type] || 'General';
};

// --- Búsqueda y orden local (el listado por suscripción es corto) ---
const searchTerm = ref('');
const sortValue = ref('created_at:desc');

const MOBILE_SORT_OPTIONS = [
    { label: 'Más recientes', value: 'created_at:desc' },
    { label: 'Más antiguas', value: 'created_at:asc' },
    { label: 'Nombre (A-Z)', value: 'name:asc' },
    { label: 'Nombre (Z-A)', value: 'name:desc' },
    { label: 'Tipo de documento', value: 'type:asc' },
    { label: 'Autoselección primero', value: 'is_default:desc' },
];

const filteredTemplates = computed(() => {
    const term = searchTerm.value.trim().toLowerCase();
    const [field, direction] = sortValue.value.split(':');

    const rows = (props.templates ?? []).filter((template) => {
        if (term === '') return true;

        const haystack = [
            template.name,
            getTypeConfig(template.type).label,
            getContextLabel(template.context_type),
            ...(template.branches ?? []).map((branch) => branch.name),
        ];

        return haystack.filter(Boolean).some((value) => String(value).toLowerCase().includes(term));
    });

    return [...rows].sort((first, second) => {
        if (field === 'is_default') {
            const difference = Number(second.is_default) - Number(first.is_default);

            return direction === 'asc' ? -difference : difference;
        }

        if (field === 'created_at') {
            const difference = new Date(second.created_at ?? 0) - new Date(first.created_at ?? 0);

            return direction === 'asc' ? -difference : difference;
        }

        const left = field === 'type' ? getTypeConfig(first.type).label : first.name ?? '';
        const right = field === 'type' ? getTypeConfig(second.type).label : second.name ?? '';
        const difference = String(left).localeCompare(String(right), 'es', { sensitivity: 'base' });

        return direction === 'desc' ? -difference : difference;
    });
});

const defaultCount = computed(() => (props.templates ?? []).filter((template) => template.is_default).length);

// --- TESLA UI PASS-THROUGH (PT) CONFIGURATIONS ---
const menuPt = {
    root: { class: 'dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !rounded-2xl !p-2 !shadow-2xl mt-1' },
    content: { class: 'dark:hover:!bg-[#1a1a1a] !rounded-xl !transition-colors' },
    label: { class: 'text-sm font-medium text-gray-900 dark:!text-gray-200' },
    icon: { class: 'dark:!text-gray-400 !text-sm mr-3' }
};

const dataTablePt = {
    root: { class: 'border border-gray-100 dark:border-[#3a3a3a] rounded-2xl overflow-hidden' },
    headerRow: { class: 'bg-gray-50 dark:bg-[#1a1a1a]' },
    headerCell: { class: 'bg-transparent text-[10px] uppercase tracking-widest text-gray-500 font-bold py-4 px-4 border-b border-gray-100 dark:border-[#3a3a3a]' },
    bodyRow: { class: 'dark:bg-[#232323] hover:bg-gray-50 dark:hover:bg-[#1a1a1a] transition-colors text-sm text-gray-700 dark:text-gray-300 group' },
    bodyCell: { class: 'py-4 px-4 border-b border-gray-50 dark:border-[#2a2a2a]' },
};

const tagPt = {
    root: { class: '!rounded-full !px-3 !py-1 !text-[10px] !uppercase !tracking-widest !font-bold' },
    icon: { class: '!text-[10px] !mr-1.5' }
};

const selectPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] !py-2 !text-sm w-full' }
};

const inputPt = {
    root: { class: '!rounded-xl !bg-white dark:!bg-[#232323] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-2 !text-sm w-full' }
};
</script>
<template>
    <Head title="Plantillas personalizadas" />
    <AppLayout title="Plantillas personalizadas">
        <div class="w-full px-3 sm:px-4 lg:px-6 py-4 md:py-6 space-y-4 md:space-y-6">

            <!-- Aviso de límite del plan -->
            <div v-if="limitReached"
                class="bg-orange-50 dark:bg-orange-900/10 border border-orange-200 dark:border-orange-800 rounded-2xl p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div class="flex items-center gap-3">
                    <i class="pi pi-exclamation-circle text-orange-500 !text-xl"></i>
                    <div>
                        <p class="font-bold text-sm text-orange-800 dark:text-orange-400 m-0">Límite de plantillas alcanzado</p>
                        <p class="text-xs text-orange-700 dark:text-orange-300/80 m-0 mt-0.5">Has alcanzado el límite de plantillas personalizadas de tu plan actual.</p>
                    </div>
                </div>
                <Link :href="route('subscription.manage')" class="w-full sm:w-auto">
                    <Button label="Mejorar plan" size="small" severity="warning"
                        class="w-full sm:w-auto !rounded-xl !uppercase !tracking-widest !text-[10px] !font-bold" />
                </Link>
            </div>

            <div class="md:bg-white md:dark:bg-[#232323] md:p-6 lg:p-8 md:rounded-3xl md:border md:border-gray-100 md:dark:border-[#3a3a3a]">

                <!-- Encabezado -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h1 class="text-2xl md:text-4xl font-light tracking-tight text-gray-900 dark:text-white m-0">Plantillas personalizadas</h1>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-2 flex items-center gap-2">
                            <span class="w-1.5 h-1.5 rounded-full bg-purple-500 shadow-[0_0_8px_rgba(168,85,247,0.8)] animate-pulse shrink-0"></span>
                            {{ templates.length }} plantillas · {{ defaultCount }} con autoselección
                        </p>
                    </div>

                    <div class="w-full sm:w-auto" v-tooltip.bottom="limitReached ? `Límite de ${templateLimit} plantillas alcanzado` : 'Crear nueva plantilla'">
                        <Button v-if="hasPermission('settings.templates.create')" label="Nueva plantilla" icon="pi pi-plus"
                            iconPos="right" severity="warning" :disabled="limitReached" @click="toggleNewTemplateMenu"
                            class="w-full sm:w-auto !rounded-xl !text-xs !uppercase !tracking-wider" />
                        <Menu ref="newTemplateMenu" :model="newTemplateOptions" :popup="true" :pt="menuPt" />
                    </div>
                </div>

                <!-- Búsqueda y orden -->
                <div class="mt-4 md:mt-6 flex flex-col md:flex-row gap-3 items-center justify-between bg-gray-50 dark:bg-[#1a1a1a] p-3 rounded-2xl border border-gray-100 dark:border-[#3a3a3a]">
                    <div class="w-full md:w-1/2 lg:w-1/3">
                        <IconField iconPosition="left" class="w-full">
                            <InputIcon class="pi pi-search !text-sm text-gray-400 dark:text-gray-500"></InputIcon>
                            <InputText v-model="searchTerm" placeholder="Buscar plantilla, tipo o sucursal..." :pt="inputPt" class="!pl-10" />
                        </IconField>
                    </div>
                    <Select v-model="sortValue" :options="MOBILE_SORT_OPTIONS" optionLabel="label" optionValue="value"
                        class="w-full md:hidden" :pt="selectPt" v-tooltip.top="'Ordenar plantillas'" />
                </div>

                <!-- Tarjetas (móvil) -->
                <div class="md:hidden mt-4 space-y-3">
                    <article v-for="item in filteredTemplates" :key="item.id"
                        class="rounded-2xl border border-gray-100 dark:border-[#2a2a2a] bg-white dark:bg-[#1a1a1a] p-4">

                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-full bg-purple-50 dark:bg-purple-900/20 flex items-center justify-center shrink-0 border border-purple-100 dark:border-purple-900/30">
                                    <i :class="getTypeConfig(item.type).icon" class="text-purple-500 !text-xs"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-[10px] uppercase tracking-widest font-bold text-gray-400 m-0 mb-0.5">Plantilla</p>
                                    <p class="text-sm font-medium text-gray-900 dark:text-white m-0 truncate">{{ item.name }}</p>
                                </div>
                            </div>
                            <Tag :value="getTypeConfig(item.type).label" :severity="getTypeConfig(item.type).severity"
                                :icon="getTypeConfig(item.type).icon" :pt="tagPt" />
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <i class="pi pi-box !text-[10px]"></i>{{ getContextLabel(item.context_type) }}
                            </span>
                            <span class="flex items-center gap-1.5"
                                :class="item.is_default ? 'text-green-600 dark:text-green-400' : 'text-gray-400 dark:text-gray-500'">
                                <span class="w-2 h-2 rounded-full"
                                    :class="item.is_default ? 'bg-green-500 animate-pulse' : 'bg-gray-300 dark:bg-gray-600'"></span>
                                <span class="text-[10px] font-bold uppercase tracking-widest">{{ item.is_default ? 'Autoselección' : 'Selección manual' }}</span>
                            </span>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <Tag v-for="branch in item.branches" :key="branch.id" :value="branch.name" severity="secondary" :pt="tagPt" />
                            <span v-if="!item.branches || item.branches.length === 0"
                                class="text-[10px] uppercase tracking-widest font-bold text-gray-400 dark:text-gray-500">Sin sucursales</span>
                        </div>

                        <div class="mt-3 pt-3 border-t border-gray-100 dark:border-[#2a2a2a] flex items-center justify-end gap-1">
                            <Button v-if="hasPermission('settings.templates.edit')" icon="pi pi-pencil" text rounded size="small"
                                class="!w-8 !h-8 !text-gray-400 hover:!text-primary-500"
                                v-tooltip.top="'Editar plantilla'" @click="router.get(route('print-templates.edit', item.id))" />
                            <Button v-if="hasPermission('settings.templates.delete')" icon="pi pi-trash" text rounded size="small"
                                severity="danger" class="!w-8 !h-8"
                                v-tooltip.top="'Eliminar plantilla'" @click="confirmDelete(item)" />
                        </div>
                    </article>

                    <div v-if="filteredTemplates.length === 0"
                        class="rounded-2xl border border-dashed border-gray-200 dark:border-[#2a2a2a] bg-white dark:bg-[#1a1a1a] py-12 text-center">
                        <i class="pi pi-palette !text-2xl text-gray-300 dark:text-gray-600"></i>
                        <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0 mt-3">Sin resultados</p>
                        <p class="text-xs text-gray-400 mt-1 px-6">{{ searchTerm ? 'Ninguna plantilla coincide con la búsqueda.' : 'Aún no has creado plantillas de impresión.' }}</p>
                    </div>
                </div>

                <!-- Tabla (escritorio) -->
                <div class="hidden md:block mt-4 md:mt-6">
                    <DataTable :value="filteredTemplates" rowHover :pt="dataTablePt">
                        <Column field="name" header="Nombre">
                            <template #body="{ data }">
                                <span class="font-medium text-gray-900 dark:text-gray-100">{{ data.name }}</span>
                            </template>
                        </Column>
                        <Column field="type" header="Tipo">
                            <template #body="{ data }">
                                <Tag :value="getTypeConfig(data.type).label" :severity="getTypeConfig(data.type).severity"
                                    :icon="getTypeConfig(data.type).icon" :pt="tagPt" />
                            </template>
                        </Column>
                        <Column header="Contexto (módulo)">
                            <template #body="{ data }">
                                <div class="flex items-center gap-2 text-gray-700 dark:text-gray-300">
                                    <i class="pi pi-box !text-[10px] text-gray-400"></i>
                                    <span class="font-medium">{{ getContextLabel(data.context_type) }}</span>
                                </div>
                            </template>
                        </Column>
                        <Column header="Autoselección" style="text-align: center;">
                            <template #body="{ data }">
                                <i v-if="data.is_default" class="pi pi-check-circle text-green-500 !text-sm"
                                    v-tooltip.top="'Se selecciona automáticamente al imprimir'"></i>
                                <i v-else class="pi pi-minus text-gray-300 dark:text-gray-600 !text-xs"
                                    v-tooltip.top="'No seleccionada por defecto'"></i>
                            </template>
                        </Column>
                        <Column header="Sucursales asignadas">
                            <template #body="{ data }">
                                <div class="flex flex-wrap gap-1.5">
                                    <Tag v-for="branch in data.branches" :key="branch.id" :value="branch.name"
                                        severity="secondary" :pt="tagPt" />
                                    <span v-if="data.branches.length === 0" class="text-gray-500 italic m-0">Ninguna</span>
                                </div>
                            </template>
                        </Column>
                        <Column headerStyle="width: 5rem; text-align: center">
                            <template #body="{ data }">
                                <Button @click.stop="toggleTemplateActionMenu($event, data)" icon="pi pi-ellipsis-v" text rounded
                                    class="!w-8 !h-8 !text-gray-400 hover:!bg-gray-200 dark:hover:!bg-[#2a2a2a] !transition-colors" aria-haspopup="true" />
                            </template>
                        </Column>
                        <template #empty>
                            <div class="flex flex-col items-center justify-center text-center py-10">
                                <i class="pi pi-palette !text-3xl text-gray-400 mb-3"></i>
                                <p class="text-[10px] uppercase tracking-widest font-bold text-gray-500 m-0">Sin resultados</p>
                                <p class="text-xs text-gray-400 mt-1">No hay plantillas que coincidan con la búsqueda.</p>
                            </div>
                        </template>
                    </DataTable>
                </div>

                <!-- Menú contextual de acciones por fila -->
                <Menu ref="templateActionMenu" :model="templateActionItems" :popup="true" :pt="menuPt" />
            </div>
        </div>
    </AppLayout>
</template>