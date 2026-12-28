<script setup>
import { computed } from 'vue';
import BluetoothIcon from '@/Components/Icons/BluetoothIcon.vue';
import CableIcon from '@/Components/Icons/CableIcon.vue';
import TemplatePickerPopover from '@/Components/Printing/TemplatePickerPopover.vue';

const props = defineProps({
    // Printer that will receive the job: name, connection and status light.
    printer: { type: Object, required: true },
    paperWidth: { type: String, default: '80mm' },
    templates: { type: Array, default: () => [] },
    jobs: { type: Array, default: () => [] },
    canEditFavorites: { type: Boolean, default: false },
});

const emit = defineEmits(['select-printer', 'add', 'remove', 'update-copies', 'toggle-default']);

const CONNECTION_LABELS = {
    bluetooth: 'Bluetooth',
    cable: 'Por cable',
    browser: 'Vista previa',
};

const STATE_LIGHTS = {
    ready: 'bg-emerald-400',
    warning: 'bg-amber-400',
    idle: 'bg-gray-400 animate-pulse',
};

const STATE_CHIPS = {
    ready: 'bg-emerald-400/15 text-emerald-300',
    warning: 'bg-amber-400/15 text-amber-300',
    idle: 'bg-white/10 text-white/50',
};

const connectionLabel = computed(() => CONNECTION_LABELS[props.printer.connection] ?? 'Por cable');
const stateLight = computed(() => STATE_LIGHTS[props.printer.state] ?? STATE_LIGHTS.warning);
const stateChip = computed(() => STATE_CHIPS[props.printer.state] ?? STATE_CHIPS.warning);
const paperLabel = computed(() => (props.paperWidth === '58mm' ? '58 mm' : '80 mm'));

// The template drawn on the sheet: its name is the label of the picker and its
// copies the figure the stepper moves.
const illustratedJob = computed(
    () => props.jobs.find((job) => job.template.type === 'ticket_venta') ?? props.jobs[0] ?? null,
);

const illustratedIndex = computed(() => props.jobs.indexOf(illustratedJob.value));

const templateLabel = computed(() => illustratedJob.value?.template.name ?? 'Elegir plantilla');

const extraTemplates = computed(() => Math.max(0, props.jobs.length - 1));

const templateHint = computed(() =>
    props.jobs.length === 0
        ? 'No hay plantillas asignadas a este ticket'
        : props.jobs.map((job) => `${job.template.name} (${job.copies})`).join(' · '),
);

const copies = computed(() => illustratedJob.value?.copies ?? 1);

function changeCopies(delta) {
    const next = Math.min(10, Math.max(1, copies.value + delta));

    if (next === copies.value) return;

    emit('update-copies', { index: illustratedIndex.value, value: next });
}

const printerButtonPt = {
    root: {
        class: '!w-full !rounded-2xl !border !border-white/10 !bg-white/[0.06] !px-2.5 !py-2 !text-left hover:!bg-white/[0.12] focus-visible:!outline-none',
    },
};

const pickerButtonPt = {
    root: {
        class: '!w-full !rounded-2xl !border !border-white/10 !bg-white/[0.06] !px-2.5 !py-2 hover:!bg-white/[0.12] focus-visible:!outline-none',
    },
};

const stepperButtonPt = {
    root: {
        class: '!size-7 !p-0 !text-white/70 hover:!bg-white/10 hover:!text-white disabled:!bg-transparent disabled:!text-white/25',
    },
    icon: { class: '!text-3xs' },
};
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <!-- The machine: one tap opens the setup dialog to change or connect it -->
        <Button
            severity="secondary"
            text
            v-tooltip.top="'Cambiar o conectar impresora'"
            :pt="printerButtonPt"
            @click="emit('select-printer')"
        >
            <span class="flex w-full items-center gap-2.5">
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white"
                    aria-hidden="true"
                >
                    <BluetoothIcon v-if="printer.connection === 'bluetooth'" />
                    <CableIcon v-else-if="printer.connection === 'cable'" />
                    <i v-else class="pi pi-window-maximize !text-sm" />
                </span>

                <span class="flex min-w-0 flex-1 flex-col items-start">
                    <span
                        class="flex items-center gap-1.5 text-3xs font-bold uppercase tracking-widest text-white/45"
                    >
                        {{ connectionLabel }}
                        <span class="size-1.5 rounded-full" :class="stateLight" aria-hidden="true" />
                    </span>
                    <span class="w-full truncate text-xs font-semibold text-white">
                        {{ printer.name }}
                    </span>
                </span>

                <span
                    class="shrink-0 rounded-full px-2 py-0.5 text-3xs font-bold uppercase tracking-widest"
                    :class="stateChip"
                >
                    {{ printer.stateLabel }}
                </span>
                <i class="pi pi-cog !text-xs text-white/40" aria-hidden="true" />
            </span>
        </Button>

        <!-- Template of the sheet and copies of the ticket -->
        <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-1.5">
            <TemplatePickerPopover
                :templates="templates"
                :jobs="jobs"
                :can-edit-favorites="canEditFavorites"
                @add="emit('add', $event)"
                @remove="emit('remove', $event)"
                @update-copies="emit('update-copies', $event)"
                @toggle-default="emit('toggle-default', $event)"
            >
                <template #trigger="{ toggle }">
                    <Button
                        severity="secondary"
                        text
                        v-tooltip.top="templateHint"
                        :pt="pickerButtonPt"
                        @click="toggle"
                    >
                        <span class="flex w-full items-center gap-2">
                            <i class="pi pi-file-edit !text-xs text-white/70" aria-hidden="true" />
                            <span class="min-w-0 flex-1 truncate text-left text-xs font-semibold text-white">
                                {{ templateLabel }}
                            </span>
                            <span
                                v-if="extraTemplates > 0"
                                class="shrink-0 rounded-full bg-white/10 px-1.5 py-0.5 text-3xs font-bold uppercase tracking-widest text-white/60"
                            >
                                +{{ extraTemplates }}
                            </span>
                            <span
                                class="shrink-0 rounded-md border border-white/15 px-1.5 py-0.5 text-3xs font-bold uppercase tracking-widest text-white/50"
                            >
                                {{ paperLabel }}
                            </span>
                            <i class="pi pi-chevron-down !text-3xs text-white/40" aria-hidden="true" />
                        </span>
                    </Button>
                </template>
            </TemplatePickerPopover>

            <div class="flex items-center gap-0.5 rounded-2xl border border-white/10 bg-white/[0.06] px-1">
                <Button
                    icon="pi pi-minus"
                    text
                    rounded
                    severity="secondary"
                    :disabled="!illustratedJob || copies <= 1"
                    v-tooltip.top="'Una copia menos'"
                    :pt="stepperButtonPt"
                    @click="changeCopies(-1)"
                />
                <span
                    class="min-w-16 text-center text-3xs font-bold uppercase tracking-widest text-white/70 tabular-nums"
                >
                    {{ copies }} {{ copies === 1 ? 'copia' : 'copias' }}
                </span>
                <Button
                    icon="pi pi-plus"
                    text
                    rounded
                    severity="secondary"
                    :disabled="!illustratedJob || copies >= 10"
                    v-tooltip.top="'Una copia más'"
                    :pt="stepperButtonPt"
                    @click="changeCopies(1)"
                />
            </div>
        </div>
    </div>
</template>
