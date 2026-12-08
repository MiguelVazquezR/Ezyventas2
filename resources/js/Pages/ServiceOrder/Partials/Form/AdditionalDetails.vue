<script setup>
import { ref, watch } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import PatternLock from '@/Components/PatternLock.vue';
import ManageCustomFields from '@/Components/ManageCustomFields.vue';
import { usePermissions } from '@/Composables';

/**
 * Optional blocks of the service order form: technician assignment plus the
 * merchant defined custom fields.
 */
const props = defineProps({
    form: { type: Object, required: true },
    customFieldDefinitions: { type: Array, default: () => [] },
});

const { hasPermission } = usePermissions();

const commissionOptions = [
    { label: 'Porcentaje (%)', value: 'percentage' },
    { label: 'Monto fijo ($)', value: 'fixed' },
];

watch(() => props.form.assign_technician, (newValue) => {
    if (newValue) return;

    props.form.technician_name = '';
    props.form.technician_commission_type = 'percentage';
    props.form.technician_commission_value = null;
});

const initializeCustomFields = (definitions) => {
    const newCustomFields = {};

    definitions.forEach(field => {
        if (props.form.custom_fields && Object.prototype.hasOwnProperty.call(props.form.custom_fields, field.key)) {
            newCustomFields[field.key] = props.form.custom_fields[field.key];
            return;
        }

        if (field.type === 'checkbox' || field.type === 'pattern') {
            newCustomFields[field.key] = [];
        } else if (field.type === 'boolean') {
            newCustomFields[field.key] = false;
        } else {
            newCustomFields[field.key] = null;
        }
    });

    props.form.custom_fields = newCustomFields;
};

initializeCustomFields(props.customFieldDefinitions);

watch(() => props.customFieldDefinitions, (definitions) => {
    initializeCustomFields(definitions);
}, { deep: true });

const manageFieldsComponent = ref(null);

const openCustomFieldManager = () => {
    manageFieldsComponent.value?.open();
};
</script>

<template>
    <div class="flex flex-col gap-4">
        <FormSectionCard title="Asignación de técnico"
            description="Registra quién repara el equipo y su comisión.">
            <template #action>
                <ToggleSwitch v-model="form.assign_technician" inputId="assign_technician" />
            </template>

            <div v-if="form.assign_technician" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="technician_name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Nombre del técnico *
                    </label>
                    <InputText id="technician_name" v-model="form.technician_name" fluid placeholder="Ej: Luis Ramírez" />
                    <Message v-if="form.errors.technician_name" severity="error" variant="simple" size="small">
                        {{ form.errors.technician_name }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="technician_commission_type"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Tipo de comisión *
                    </label>
                    <SelectButton v-model="form.technician_commission_type" :options="commissionOptions"
                        optionLabel="label" optionValue="value" :allowEmpty="false" />
                    <Message v-if="form.errors.technician_commission_type" severity="error" variant="simple"
                        size="small">
                        {{ form.errors.technician_commission_type }}
                    </Message>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2 sm:max-w-xs">
                    <label for="technician_commission_value"
                        class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        Valor de la comisión *
                    </label>
                    <InputNumber id="technician_commission_value" v-model="form.technician_commission_value" fluid
                        :prefix="form.technician_commission_type === 'fixed' ? '$' : null"
                        :suffix="form.technician_commission_type === 'percentage' ? '%' : null" />
                    <Message v-if="form.errors.technician_commission_value" severity="error" variant="simple"
                        size="small">
                        {{ form.errors.technician_commission_value }}
                    </Message>
                </div>
            </div>

            <p v-else class="m-0 text-sm text-gray-500 dark:text-gray-400">
                Activa el interruptor para asignar un técnico y registrar su comisión.
            </p>
        </FormSectionCard>
        <FormSectionCard title="Detalles adicionales"
            description="Campos que definiste para tus órdenes de servicio.">
            <template #action>
                <Button v-if="hasPermission('services.orders.manage_custom_fields')" icon="pi pi-cog" text
                    label="Gestionar" size="small" class="!rounded-full" @click="openCustomFieldManager"
                    v-tooltip.left="'Gestionar campos personalizados'" />
            </template>

            <div v-if="customFieldDefinitions.length" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div v-for="field in customFieldDefinitions" :key="field.id" class="flex min-w-0 flex-col gap-1.5">
                    <label :for="field.key" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                        {{ field.name }}
                    </label>

                    <InputText v-if="field.type === 'text'" :id="field.key" v-model="form.custom_fields[field.key]"
                        fluid />
                    <InputNumber v-else-if="field.type === 'number'" :id="field.key"
                        v-model="form.custom_fields[field.key]" fluid />
                    <Textarea v-else-if="field.type === 'textarea'" :id="field.key"
                        v-model="form.custom_fields[field.key]" rows="2" autoResize fluid />
                    <ToggleSwitch v-else-if="field.type === 'boolean'" :id="field.key"
                        v-model="form.custom_fields[field.key]" />
                    <PatternLock v-else-if="field.type === 'pattern'" :id="field.key"
                        v-model="form.custom_fields[field.key]" />
                    <Select v-else-if="field.type === 'select'" :id="field.key"
                        v-model="form.custom_fields[field.key]" :options="field.options" fluid
                        placeholder="Selecciona una opción" />
                    <div v-else-if="field.type === 'checkbox'" class="flex flex-col gap-2">
                        <div v-for="option in field.options" :key="option" class="flex items-center gap-2">
                            <Checkbox :inputId="`${field.key}-${option}`" v-model="form.custom_fields[field.key]"
                                :value="option" />
                            <label :for="`${field.key}-${option}`" class="text-sm text-gray-700 dark:text-gray-400">
                                {{ option }}
                            </label>
                        </div>
                    </div>

                    <Message v-if="form.errors[`custom_fields.${field.key}`]" severity="error" variant="simple"
                        size="small">
                        {{ form.errors[`custom_fields.${field.key}`] }}
                    </Message>
                </div>
            </div>

            <p v-else class="m-0 text-sm text-gray-500 dark:text-gray-400">
                <template v-if="hasPermission('services.orders.manage_custom_fields')">
                    Todavía no tienes campos adicionales. Usa "Gestionar" para crear los que necesites.
                </template>
                <template v-else>
                    Todavía no hay campos adicionales. Un administrador puede agregarlos cuando se requiera.
                </template>
            </p>
        </FormSectionCard>

        <ManageCustomFields ref="manageFieldsComponent" module="service_orders"
            :definitions="customFieldDefinitions" />
    </div>
</template>
