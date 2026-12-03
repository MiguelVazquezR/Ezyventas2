<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({
    visible: Boolean,
    // Movement the dialog opens with. The cashier can still switch it with the
    // toggle inside, so the POS only needs one "Movimiento de caja" button.
    type: {
        type: String,
        default: 'ingreso',
    },
    sessionId: {
        type: Number,
        required: true,
    }
});

const emit = defineEmits(['update:visible', 'submitted']);

/** Both manual movements share one dialog and are chosen with a toggle. */
const movementTypes = [
    { label: 'Ingreso', value: 'ingreso', icon: 'pi pi-arrow-down-left' },
    { label: 'Retiro', value: 'egreso', icon: 'pi pi-arrow-up-right' },
];

const form = useForm({
    amount: null,
    description: '',
    type: props.type,
});

const isIncome = computed(() => form.type === 'ingreso');
const amountLabel = computed(() => isIncome.value ? 'Monto a ingresar' : 'Monto a retirar');
const reasonPlaceholder = computed(() => isIncome.value ? '¿Por qué entra dinero a la caja?' : '¿Por qué sale dinero de la caja?');
const submitLabel = computed(() => isIncome.value ? 'Registrar ingreso' : 'Registrar retiro');

// The dialog always opens with the type the caller asked for and a clean form,
// so a cancelled movement never leaks into the next one.
watch(() => props.visible, (isOpen) => {
    if (isOpen) {
        form.type = props.type;
        form.clearErrors();
        return;
    }

    form.reset();
});

const closeModal = () => {
    emit('update:visible', false);
};

const submit = () => {
    if (props.sessionId) {
        form.post(route('session-cash-movements.store', props.sessionId), {
            preserveScroll: true,
            onSuccess: () => {
                emit('submitted');
                closeModal();
            },
        });
    }
};

// --- Tesla UI pass-through ---
// Only the shape and the micro-copy are forced here; the checked state keeps
// the primary color that PrimeVue applies, which is what makes the selected
// movement readable at a glance.
const typeTogglePt = {
    root: { class: '!w-full' },
    pcToggleButton: {
        root: { class: '!flex-1' },
    },
};
</script>

<template>
    <Dialog :visible="visible" @update:visible="closeModal" modal header="Nuevo movimiento"
        class="w-full max-w-lg"
        :breakpoints="{ '1199px': '75vw', '575px': '95vw' }"
        :pt="{
            root: { class: 'dark:bg-[#232323] border-none shadow-2xl rounded-3xl overflow-hidden' },
            header: { class: 'dark:bg-[#232323] border-b border-gray-100 dark:border-[#3a3a3a] px-8 py-6' },
            title: { class: 'text-xl md:text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0' },
            content: { class: 'dark:bg-[#232323] px-8 py-6' }
        }">
        
        <form @submit.prevent="submit" class="space-y-6">

            <!-- Tipo de movimiento: el mismo modal registra la entrada o la salida de efectivo -->
            <div>
                <span class="block text-2xs uppercase tracking-widest font-bold text-gray-400 dark:text-gray-500 mb-2">
                    Tipo de movimiento *
                </span>
                <SelectButton v-model="form.type" :options="movementTypes" optionLabel="label" optionValue="value"
                    :allow-empty="false" class="w-full" :pt="typeTogglePt">
                    <template #option="slotProps">
                        <span class="flex items-center justify-center gap-2 text-2xs font-bold uppercase">
                            <i :class="slotProps.option.icon + ' !text-xs'"></i>
                            {{ slotProps.option.label }}
                        </span>
                    </template>
                </SelectButton>
            </div>
            
            <!-- Campo: Monto -->
            <div>
                <label for="movement-amount" class="block text-2xs uppercase tracking-widest font-bold text-gray-400 dark:text-gray-500 mb-2">
                    {{ amountLabel }} *
                </label>
                <InputNumber id="movement-amount" v-model="form.amount" mode="currency" currency="MXN" locale="es-MX" 
                    class="w-full" 
                    :autofocus="true"
                    :pt="{ 
                        root: { class: 'w-full' },
                        input: { root: { class: 'w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-100 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors !py-3 !text-3xl !font-light !text-gray-900 dark:!text-white' } } 
                    }" />
                
                <Message v-if="form.errors.amount" severity="error" variant="simple" size="small" class="mt-1">
                    {{ form.errors.amount }}
                </Message>
            </div>

            <!-- Campo: Motivo -->
             <div>
                <label for="movement-description" class="block text-2xs uppercase tracking-widest font-bold text-gray-400 dark:text-gray-500 mb-2">
                    Motivo *
                </label>
                <Textarea id="movement-description" v-model="form.description" rows="3" 
                    class="w-full !rounded-2xl !bg-gray-50 dark:!bg-[#1a1a1a] !border-gray-200 dark:!border-[#3a3a3a] focus:dark:!border-primary-500 transition-colors resize-none !text-sm !py-3" 
                    :placeholder="reasonPlaceholder" />
                
                <Message v-if="form.errors.description" severity="error" variant="simple" size="small" class="mt-1">
                    {{ form.errors.description }}
                </Message>
            </div>

            <!-- Acciones -->
            <div class="flex items-center justify-end gap-3 pt-6 mt-6 border-t border-gray-100 dark:border-[#3a3a3a]">
                <Button type="button" label="Cancelar" severity="secondary" @click="closeModal" text 
                    class="!rounded-xl !uppercase !tracking-widest !text-xs !font-bold" />
                
                <Button type="submit" :label="submitLabel" :icon="isIncome ? 'pi pi-arrow-down-left' : 'pi pi-arrow-up-right'"
                    :loading="form.processing" 
                    class="!rounded-xl !uppercase !tracking-widest !text-xs !font-bold px-8 !py-3 shadow-[0_4px_10px_rgba(246,140,15,0.3)]" />
            </div>
        </form>
    </Dialog>
</template>