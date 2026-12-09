<script setup>
import { computed, ref } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

/**
 * Ordered list of the blocks of a template. The order of this list is the order
 * the paper follows, so moving a row up or down moves the block on paper.
 *
 * The card is the same for tickets, labels and documents: each editor injects
 * its own catalog (`types`) and the way a block is described (`describe`), so
 * the list never offers a type the printer cannot print.
 */
const props = defineProps({
    types: { type: Array, required: true },
    elements: { type: Array, default: () => [] },
    selectedId: { type: String, default: null },
    title: { type: String, required: true },
    description: { type: String, default: '' },
    emptyText: { type: String, required: true },
    /** Whether the order of the list changes the paper. A label is placed by x/y. */
    reorderable: { type: Boolean, default: true },
    /** `(element) => ({ title, summary })` of the row. */
    describe: { type: Function, required: true },
});

const emit = defineEmits(['add', 'select', 'remove', 'move', 'insert']);

const addMenu = ref(null);
const rowMenu = ref(null);

/** Row that the contextual menu is acting on. */
const rowMenuTarget = ref(null);

/**
 * Where the next block lands. The row menu asks for a type the same way the
 * "Agregar" button does, so both use one menu: the only difference is the
 * position it was requested from.
 */
const pendingInsertion = ref(null);

const pickType = (type) => {
    if (pendingInsertion.value) {
        emit('insert', pendingInsertion.value.targetId, pendingInsertion.value.position, type);
        pendingInsertion.value = null;

        return;
    }

    emit('add', type);
};

const addMenuItems = computed(() =>
    props.types.map((type) => ({
        label: type.label,
        icon: type.icon,
        command: () => pickType(type.id),
    })),
);

const rowMenuItems = computed(() => {
    const target = rowMenuTarget.value;

    if (!target) {
        return [];
    }

    return [
        { label: 'Editar', icon: 'pi pi-pencil', command: () => emit('select', target.id) },
        {
            label: 'Insertar arriba',
            icon: 'pi pi-angle-up',
            command: () => {
                pendingInsertion.value = { targetId: target.id, position: 'before' };
            },
        },
        {
            label: 'Insertar abajo',
            icon: 'pi pi-angle-down',
            command: () => {
                pendingInsertion.value = { targetId: target.id, position: 'after' };
            },
        },
        { separator: true },
        { label: 'Eliminar', icon: 'pi pi-trash', command: () => emit('remove', target.id) },
    ];
});

const toggleAddMenu = (event) => {
    pendingInsertion.value = null;
    addMenu.value?.toggle(event);
};

const toggleRowMenu = (event, element) => {
    rowMenuTarget.value = element;
    rowMenu.value?.toggle(event);
};

/** Name of the row the pending block will be placed next to. */
const insertionReference = computed(() => {
    const target = props.elements.find((element) => element.id === pendingInsertion.value?.targetId);

    return target ? props.describe(target).title : '';
});

const meta = (element) => props.types.find((type) => type.id === element?.type) ?? props.types[0];

const isFirst = (index) => index === 0;

const isLast = (index) => index === props.elements.length - 1;
</script>

<template>
    <FormSectionCard :title="title" :description="description">
        <template #action>
            <Button type="button" label="Agregar" icon="pi pi-plus" size="small" severity="secondary" outlined
                @click="toggleAddMenu" />
        </template>

        <Menu ref="addMenu" :model="addMenuItems" popup />
        <Menu ref="rowMenu" :model="rowMenuItems" popup />

        <!-- The new block is picked here instead of in a second floating menu,
             so the choice stays next to the row that will receive it. -->
        <div v-if="pendingInsertion"
            class="mb-3 rounded-2xl border border-accent-orange bg-accent-orange-soft/40 p-3 dark:bg-accent-orange-soft/10">
            <p class="m-0 mb-2 text-2xs uppercase tracking-widest font-bold text-gray-600 dark:text-gray-400">
                {{ pendingInsertion.position === 'before' ? 'Insertar arriba de' : 'Insertar abajo de' }}
                {{ insertionReference }}
            </p>
            <div class="flex flex-wrap gap-1.5">
                <Button v-for="type in types" :key="type.id" :label="type.label" :icon="type.icon" size="small"
                    severity="secondary" outlined @click="pickType(type.id)" />
                <Button label="Cancelar" size="small" text severity="secondary" @click="pendingInsertion = null" />
            </div>
        </div>

        <p v-if="elements.length === 0"
            class="m-0 rounded-2xl border border-dashed border-gray-200 p-6 text-center text-sm text-gray-500 dark:border-[#3a3a3a] dark:text-gray-400">
            {{ emptyText }}
        </p>

        <div v-else class="flex flex-col gap-2">
            <div v-for="(element, index) in elements" :key="element.id"
                class="flex items-center gap-2 rounded-2xl border px-2.5 py-2 transition-colors"
                :class="selectedId === element.id
                    ? 'border-accent-orange bg-accent-orange-soft/40 dark:bg-accent-orange-soft/10'
                    : 'border-gray-200 hover:border-gray-300 dark:border-[#3a3a3a] dark:hover:border-[#4a4a4a]'">
                <span class="w-5 shrink-0 text-center text-2xs font-bold tabular-nums text-gray-400">
                    {{ index + 1 }}
                </span>

                <button type="button" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-xl text-left"
                    @click="emit('select', element.id)">
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-gray-100 dark:bg-[#1a1a1a]">
                        <i :class="[meta(element).icon, '!text-xs text-gray-500 dark:text-gray-400']"
                            aria-hidden="true"></i>
                    </span>

                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-white">
                            {{ describe(element).title }}
                        </span>
                        <span class="block truncate text-xs text-gray-500 dark:text-gray-400">
                            {{ describe(element).summary }}
                        </span>
                    </span>
                </button>

                <div class="flex shrink-0 items-center">
                    <Button type="button" icon="pi pi-arrow-up" text rounded size="small" severity="secondary"
                        v-if="reorderable" :disabled="isFirst(index)" aria-label="Mover arriba"
                        v-tooltip.top="'Mover arriba'" @click="emit('move', element.id, -1)" />
                    <Button type="button" icon="pi pi-arrow-down" text rounded size="small" severity="secondary"
                        v-if="reorderable" :disabled="isLast(index)" aria-label="Mover abajo"
                        v-tooltip.top="'Mover abajo'" @click="emit('move', element.id, 1)" />
                    <Button type="button" icon="pi pi-ellipsis-v" text rounded size="small" severity="secondary"
                        aria-label="Más acciones" @click="toggleRowMenu($event, element)" />
                </div>
            </div>
        </div>
    </FormSectionCard>
</template>

