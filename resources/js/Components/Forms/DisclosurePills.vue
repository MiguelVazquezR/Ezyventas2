<script setup>
/**
 * Progressive disclosure footer: optional fields stay hidden behind labelled
 * pills, so the happy path of the form keeps only the fields a merchant needs
 * to get the job done. Each pill expands its own block; the chevron expands
 * them all.
 */
const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    pills: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const isOpen = (key) => props.modelValue.includes(key);

const allOpen = () => props.pills.length > 0 && props.pills.every((pill) => isOpen(pill.key));

const toggle = (key) => {
    const next = [...props.modelValue];

    if (next.includes(key)) {
        next.splice(next.indexOf(key), 1);
    } else {
        next.push(key);
    }

    emit('update:modelValue', next);
};

const toggleAll = () => emit('update:modelValue', allOpen() ? [] : props.pills.map((pill) => pill.key));
</script>

<template>
    <div class="mt-5 pt-4 border-t border-gray-200 dark:border-[#3a3a3a]">
        <div class="flex items-center gap-1">
            <div class="flex flex-wrap items-center gap-2 flex-1 min-w-0">
                <Tag v-for="pill in pills" :key="pill.key" :value="pill.label"
                    :severity="isOpen(pill.key) ? 'info' : 'secondary'" class="cursor-pointer select-none"
                    @click="toggle(pill.key)" />
            </div>

            <Button type="button" text rounded size="small" severity="secondary"
                :icon="allOpen() ? 'pi pi-angle-up' : 'pi pi-angle-down'"
                aria-label="Mostrar u ocultar los campos avanzados" @click="toggleAll" />
        </div>

        <slot :isOpen="isOpen" />
    </div>
</template>
