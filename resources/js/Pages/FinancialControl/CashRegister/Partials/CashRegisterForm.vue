<script setup>
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

/**
 * Shared body for the cash register create and edit forms: a cash register only
 * needs a name and whether it is available to open sessions.
 */
defineProps({
    form: { type: Object, required: true },
});
</script>

<template>
    <FormSectionCard title="Datos de la caja" description="Nombra la caja tal como la llama tu equipo.">
        <div class="flex flex-col gap-4">
            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="cash-register-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre de la caja *
                </label>
                <InputText id="cash-register-name" v-model="form.name" fluid autofocus
                    placeholder="Ej: Caja 1, Mostrador" />
                <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                    {{ form.errors.name }}
                </Message>
            </div>

            <div class="flex items-start gap-3 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] p-3">
                <ToggleSwitch v-model="form.is_active" inputId="cash-register-is-active" />
                <div class="min-w-0">
                    <label for="cash-register-is-active"
                        class="text-sm font-semibold text-gray-900 dark:text-white cursor-pointer select-none m-0">
                        Caja activa
                    </label>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-0.5">
                        Una caja inactiva no se puede abrir en el punto de venta.
                    </p>
                </div>
            </div>

            <Message v-if="form.errors.is_active" severity="error" variant="simple" size="small">
                {{ form.errors.is_active }}
            </Message>
        </div>
    </FormSectionCard>
</template>
