<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    templates: { type: Array, default: () => [] },
    jobs: { type: Array, default: () => [] },
    canEditFavorites: { type: Boolean, default: false },
});

const emit = defineEmits(['add', 'remove', 'update-copies', 'toggle-default']);

const popover = ref(null);

const addedIds = computed(() => new Set(props.jobs.map((job) => job.template.id)));
const copiesTotal = computed(() => props.jobs.reduce((total, job) => total + Number(job.copies || 0), 0));

const toggle = (event) => popover.value?.toggle(event);

const typeLabel = (type) => {
    if (type === 'etiqueta') return 'Etiqueta';
    if (type === 'ticket_venta') return 'Ticket';

    return type;
};

const typeSeverity = (type) => {
    if (type === 'etiqueta') return 'warn';
    if (type === 'ticket_venta') return 'info';

    return 'secondary';
};
</script>

<template>
    <div>
        <!-- The trigger lives outside the popover so the print deck can paint it
             as part of the machine; the default one keeps every other caller
             working without extra markup. -->
        <slot name="trigger" :toggle="toggle" :jobs="jobs" :copies="copiesTotal">
            <Button
                severity="secondary"
                text
                class="w-full"
                :pt="{
                    root: { class: '!w-full !justify-between !px-3 !py-2' },
                    label: { class: '!w-full' },
                }"
                @click="toggle"
            >
                <span class="flex w-full items-center gap-2">
                    <i class="pi pi-file-edit !text-xs opacity-60" />
                    <span class="flex min-w-0 flex-col items-start">
                        <span class="text-xs font-semibold">
                            {{ jobs.length === 0 ? 'Elegir plantilla' : `${jobs.length} plantilla${jobs.length === 1 ? '' : 's'}` }}
                        </span>
                        <span class="truncate text-2xs font-normal text-gray-500">
                            {{ copiesTotal }} copia{{ copiesTotal === 1 ? '' : 's' }} · {{ jobs.map((job) => job.template.name).join(', ') || 'Sin plantillas' }}
                        </span>
                    </span>
                    <i class="pi pi-chevron-down ml-auto !text-2xs opacity-50" />
                </span>
            </Button>
        </slot>

        <Popover
            ref="popover"
            :pt="{
                content: { class: '!p-3' },
            }"
        >
            <div class="w-[22rem] space-y-3">
                <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                    Plantillas disponibles
                </p>

                <p v-if="templates.length === 0" class="m-0 text-xs text-gray-500">
                    No hay plantillas disponibles para este documento.
                </p>

                <ul v-else class="m-0 max-h-52 list-none space-y-1 overflow-y-auto p-0">
                    <li v-for="template in templates" :key="template.id">
                        <div
                            class="flex items-center gap-2 rounded-xl px-2 py-1.5 transition-colors"
                            :class="addedIds.has(template.id)
                                ? 'bg-gray-100 dark:bg-[#1a1a1a]'
                                : 'hover:bg-gray-50 dark:hover:bg-[#1a1a1a]'"
                        >
                            <button
                                type="button"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left disabled:cursor-not-allowed"
                                :disabled="addedIds.has(template.id)"
                                @click="emit('add', template)"
                            >
                                <i
                                    class="!text-sm"
                                    :class="addedIds.has(template.id)
                                        ? 'pi pi-check-circle text-emerald-500'
                                        : 'pi pi-plus-circle text-primary-500'"
                                />
                                <span class="truncate text-xs text-gray-700 dark:text-gray-200">{{ template.name }}</span>
                            </button>

                            <Tag
                                :value="typeLabel(template.type)"
                                :severity="typeSeverity(template.type)"
                                class="!text-3xs"
                            />

                            <Button
                                v-if="canEditFavorites"
                                :icon="template.is_default ? 'pi pi-star-fill' : 'pi pi-star'"
                                text
                                rounded
                                class="!size-7 !p-0"
                                v-tooltip.top="template.is_default
                                    ? 'Quitar selección automática'
                                    : 'Marcar para auto-selección'"
                                @click.stop="emit('toggle-default', template)"
                            />
                        </div>
                    </li>
                </ul>

                <div v-if="jobs.length" class="space-y-2 border-t border-gray-100 pt-2 dark:border-[#3a3a3a]">
                    <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                        Copias por plantilla
                    </p>
                    <div v-for="(job, index) in jobs" :key="job.id" class="flex items-center gap-2">
                        <span class="min-w-0 flex-1 truncate text-xs text-gray-600 dark:text-gray-300">
                            {{ job.template.name }}
                        </span>
                        <!-- Horizontal stepper: the count stays readable with two digits -->
                        <InputNumber
                            :model-value="job.copies"
                            :min="1"
                            :max="10"
                            show-buttons
                            button-layout="horizontal"
                            size="small"
                            :pt="{
                                root: { class: '!shrink-0' },
                                pcInputText: {
                                    root: {
                                        class: '!w-9 !px-1 !text-center !text-xs !font-semibold !text-gray-900 dark:!text-white',
                                    },
                                },
                                incrementButton: { class: '!w-6 !px-0' },
                                decrementButton: { class: '!w-6 !px-0' },
                                incrementIcon: { class: '!text-3xs' },
                                decrementIcon: { class: '!text-3xs' },
                            }"
                            @update:model-value="emit('update-copies', { index, value: $event })"
                        />
                        <Button
                            icon="pi pi-trash"
                            severity="danger"
                            text
                            rounded
                            size="small"
                            class="!size-7 !p-0"
                            v-tooltip.top="'Quitar plantilla'"
                            @click="emit('remove', index)"
                        />
                    </div>
                </div>
            </div>
        </Popover>
    </div>
</template>
