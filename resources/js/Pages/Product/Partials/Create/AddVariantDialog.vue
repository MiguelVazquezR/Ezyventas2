<script setup>
/**
 * Minimal variant builder: the merchant picks what differs (Talla, Color, ...)
 * and types the values. Combinations are generated when the group is saved.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { valuesWithEmptyTail } from './variantMatrix';

const props = defineProps({
    visible: { type: Boolean, default: false },
    group: { type: Object, default: null },
});

const emit = defineEmits(['update:visible', 'save']);

const SUGGESTED_ATTRIBUTES = ['Talla', 'Color', 'Tamaño', 'Material', 'Marca', 'Capacidad', 'Potencia'];

const selectedAttribute = ref(null);
const customAttributeName = ref('');
const customAttributeInput = ref(null);
const values = ref(['']);

// El selector tiene dos modos: la lista de sugerencias o un nombre propio que
// el comerciante escribe cuando su catálogo no encaja en ninguna.
const isCustomAttribute = ref(false);

const isEditing = computed(() => Boolean(props.group));

const attributeName = computed(() => (
    isCustomAttribute.value
        ? String(customAttributeName.value ?? '').trim()
        : String(selectedAttribute.value ?? '').trim()
));

const filledValues = computed(() => values.value.map((value) => value.trim()).filter(Boolean));

const canSave = computed(() => attributeName.value.length > 0 && filledValues.value.length > 0);

const dialogVisible = computed({
    get: () => props.visible,
    set: (value) => emit('update:visible', value),
});

const clearForm = () => {
    isCustomAttribute.value = false;
    customAttributeName.value = '';
    selectedAttribute.value = null;
    values.value = [''];
};

const reset = () => {
    const name = String(props.group?.name ?? '');
    const isSuggested = SUGGESTED_ATTRIBUTES.includes(name);

    isCustomAttribute.value = name !== '' && !isSuggested;
    customAttributeName.value = isCustomAttribute.value ? name : '';
    selectedAttribute.value = isSuggested ? name : null;
    values.value = props.group?.values?.length ? [...props.group.values] : [''];
};

watch(() => props.visible, (visible) => {
    if (visible) {
        reset();
    }
});

// «Otra variante» vive dentro del menú: al pulsarlo el selector se convierte en
// un campo de texto y el foco se va ahí, sin pasos intermedios.
const startCustomAttribute = () => {
    isCustomAttribute.value = true;
    selectedAttribute.value = null;

    nextTick(() => {
        const input = customAttributeInput.value?.$el ?? customAttributeInput.value;

        input?.focus?.();
    });
};

const backToSuggestedList = () => {
    isCustomAttribute.value = false;
    customAttributeName.value = '';
};

const addValue = () => values.value.push('');

// El renglón vacío del final se crea en cuanto escribes: así se capturan varios
// valores seguidos sin tocar «Agregar valor», que sigue disponible.
const onValueInput = (index, typed) => {
    values.value = valuesWithEmptyTail(values.value, index, typed);
};

const removeValue = (index) => {
    values.value.splice(index, 1);

    if (values.value.length === 0) {
        values.value.push('');
    }
};

// addAnother avisa al padre que el diálogo sigue abierto para un atributo nuevo.
const submit = (addAnother = false) => {
    if (!canSave.value) {
        return;
    }

    emit('save', { name: attributeName.value, values: [...filledValues.value], addAnother });

    if (addAnother) {
        clearForm();

        return;
    }

    dialogVisible.value = false;
};
</script>

<template>
    <Dialog v-model:visible="dialogVisible" modal :draggable="false" class="w-full max-w-lg"
        :pt="{
            root: { class: '!rounded-3xl !bg-white dark:!bg-[#232323] !border !border-gray-200 dark:!border-[#3a3a3a]' },
            header: { class: '!bg-transparent !border-0 !pb-0' },
            content: { class: '!bg-transparent !pt-3' },
            footer: { class: '!bg-transparent !border-0' },
        }">
        <template #header>
            <div class="min-w-0">
                <h2 class="m-0 text-lg font-semibold text-gray-900 dark:text-white">
                    {{ isEditing ? 'Editar variante' : 'Agregar variante' }}
                </h2>
                <p class="m-0 mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                    Elige en qué se diferencian y escribe cada valor.
                </p>
            </div>
        </template>

        <div class="flex flex-col gap-4">
            <div class="flex gap-3 rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] p-3">
                <i class="pi pi-info-circle !text-sm mt-0.5 text-gray-500 dark:text-gray-400" aria-hidden="true"></i>
                <div class="min-w-0">
                    <p class="m-0 text-sm font-medium text-gray-900 dark:text-white">Cada variante tiene sus propios datos</p>
                    <p class="m-0 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        El stock, el código SKU y la foto no se copian del producto.
                        Puedes llenarlos desde «Más datos», en cada variante.
                    </p>
                </div>
            </div>

            <div class="flex flex-col gap-1.5">
                <label :for="isCustomAttribute ? 'variant-custom-attribute' : 'variant-attribute'"
                    class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">
                    {{ isCustomAttribute ? '¿Cómo se llama?' : '¿En qué se diferencian? *' }}
                </label>

                <template v-if="isCustomAttribute">
                    <InputText id="variant-custom-attribute" ref="customAttributeInput" v-model="customAttributeName"
                        fluid placeholder="Escribe el nombre" maxlength="40" />

                    <Button type="button" label="Elegir de la lista" icon="pi pi-list" text size="small"
                        severity="secondary" class="self-start" @click="backToSuggestedList" />
                </template>

                <Select v-else id="variant-attribute" v-model="selectedAttribute" :options="SUGGESTED_ATTRIBUTES" fluid
                    placeholder="Elige una opción">
                    <template #footer>
                        <div class="mt-1 border-t border-gray-200 pt-1 dark:border-[#3a3a3a]">
                            <Button type="button" label="Otra variante" icon="pi pi-plus" text size="small"
                                severity="secondary" fluid class="!justify-start"
                                @click="startCustomAttribute" />
                        </div>
                    </template>
                </Select>
            </div>

            <div class="flex flex-col gap-1.5">
                <label class="m-0 text-2xs uppercase tracking-widest font-bold text-gray-500">Valores *</label>

                <div v-for="(value, index) in values" :key="index" class="flex items-center gap-2">
                    <InputText :model-value="value" fluid :placeholder="`Valor ${index + 1}`" maxlength="60"
                        @update:model-value="(typed) => onValueInput(index, typed)" />
                    <Button v-if="values.length > 1" type="button" icon="pi pi-trash" text rounded severity="danger"
                        aria-label="Quitar valor" @click="removeValue(index)" />
                </div>

                <Button type="button" label="Agregar valor" icon="pi pi-plus" text size="small" severity="secondary"
                    class="self-start" @click="addValue" />
            </div>
        </div>

        <template #footer>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <Button type="button" label="Cancelar" severity="secondary" text @click="dialogVisible = false" />
                <Button type="button" label="Guardar y agregar otra" icon="pi pi-plus" severity="secondary" outlined
                    :disabled="!canSave" @click="submit(true)" />
                <Button type="button" :label="isEditing ? 'Guardar' : 'Agregar'" icon="pi pi-check"
                    :disabled="!canSave" @click="submit()" />
            </div>
        </template>
    </Dialog>
</template>
