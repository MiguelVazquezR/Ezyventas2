<script setup>
import { ref, watch } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';

/**
 * Identity of a print template: how it is called, where it is used and in which
 * branches it prints. The three editors (ticket, label and document) share it,
 * so a merchant finds the same first card in all of them.
 *
 * Only the fields that block saving are visible; the automatic selection —a
 * preference, not a requirement— lives behind a pill, and a label may not have
 * components to print it, so the card can hide it.
 */
const props = defineProps({
    form: { type: Object, required: true },
    branches: { type: Array, default: () => [] },
    contextTypes: { type: Array, default: () => [] },
    /** Labels print in a context; a quote derives it from its own type. */
    showContext: { type: Boolean, default: true },
    /** Whether the template can be preselected when printing. */
    allowAuto: { type: Boolean, default: true },
    namePlaceholder: { type: String, default: 'Ej: Ticket de venta mostrador' },
    description: {
        type: String,
        default: 'Con un nombre y los módulos en los que se usará ya puedes guardarla.',
    },
});

const openPills = ref([]);

// The explanation of the modules lives in a popover: it is a one-time doubt, so
// the card stays as short as the form it belongs to.
const contextHelpPopover = ref(null);

const toggleContextHelp = (event) => contextHelpPopover.value?.toggle(event);

const pills = [{ key: 'auto', label: 'Selección automática' }];

// A validation error must never stay hidden behind a pill.
watch(
    () => props.form.errors,
    () => {
        if (props.form.errors.branch_ids || props.form.errors.is_default) {
            if (!openPills.value.includes('auto')) {
                openPills.value = [...openPills.value, 'auto'];
            }
        }
    },
    { deep: true },
);
</script>

<template>
    <FormSectionCard title="Datos de la plantilla" :description="description">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-1.5">
                <label for="template-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre de la plantilla *
                </label>
                <InputText id="template-name" v-model="form.name" fluid autofocus :placeholder="namePlaceholder" />
                <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                    {{ form.errors.name }}
                </Message>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                <div v-if="showContext" class="flex min-w-0 flex-col gap-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="template-contexts"
                            class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                            módulo de uso *
                        </label>
                        <Button type="button" icon="pi pi-question-circle" text rounded size="small"
                            severity="secondary" aria-label="Cómo funcionan los módulos"
                            v-tooltip.top="'Ver explicación'" class="!h-6 !w-6" @click="toggleContextHelp" />
                    </div>
                    <MultiSelect id="template-contexts" v-model="form.context_types" :options="contextTypes"
                        option-label="label" option-value="value" display="chip" :max-selected-labels="2"
                        placeholder="Selecciona los módulos" fluid />
                    <Message v-if="form.errors.context_types || form.errors.context_type" severity="error"
                        variant="simple" size="small">
                        {{ form.errors.context_types || form.errors.context_type }}
                    </Message>

                    <Popover ref="contextHelpPopover">
                        <div class="flex w-72 flex-col gap-2.5">
                            <p class="text-sm font-medium text-gray-900 dark:text-white m-0">
                                ¿Dónde aparecerá esta plantilla?
                            </p>
                            <p class="text-xs text-gray-600 dark:text-gray-400 m-0">
                                Cada módulo muestra en su botón de imprimir las plantillas que tiene asignadas. Si
                                eliges varios módulos, la misma plantilla aparecerá en todos ellos.
                            </p>
                            <p class="text-xs text-gray-600 dark:text-gray-400 m-0">
                                Ejemplo: un ticket que quieres reimprimir en Historial de ventas puede llevar «Punto de
                                venta» e «Historial de ventas» a la vez.
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                                La opción «General» aparece en punto de venta, historial de ventas, productos y
                                clientes, sin tener que elegirlos uno por uno.
                            </p>
                        </div>
                    </Popover>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="template-branches" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Sucursales *
                    </label>
                    <MultiSelect id="template-branches" v-model="form.branch_ids" :options="branches"
                        option-label="name" option-value="id" :max-selected-labels="1"
                        selected-items-label="{0} sucursales" display="chip"
                        placeholder="Selecciona las sucursales" fluid />
                    <Message v-if="form.errors.branch_ids" severity="error" variant="simple" size="small">
                        {{ form.errors.branch_ids }}
                    </Message>
                </div>
            </div>
        </div>

        <template v-if="allowAuto" #footer>
            <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
                <div v-if="isOpen('auto')"
                    class="mt-4 flex items-start justify-between gap-4 rounded-2xl border border-gray-200 p-3 dark:border-[#3a3a3a]">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 dark:text-white m-0">Selección automática</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                            Se elige sola al imprimir en las sucursales asignadas, sin tener que buscarla en el
                            listado.
                        </p>
                    </div>
                    <ToggleSwitch v-model="form.is_default" class="shrink-0" aria-label="Selección automática" />
                </div>
            </DisclosurePills>
        </template>
    </FormSectionCard>
</template>
