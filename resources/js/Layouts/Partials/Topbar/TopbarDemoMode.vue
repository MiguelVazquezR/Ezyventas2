<script setup>
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';

/**
 * Chip of the trial mode ("modo prueba").
 *
 * New accounts start with sample products, customers and a catalog to try the
 * system; the chip tells the merchant that what they see is not their own data
 * and offers the only exit: an irreversible deactivation that purges the demo
 * records and keeps everything they created.
 */
const page = usePage();

const form = useForm({});

const dialogVisible = ref(false);
const confirmed = ref(false);

const demoMode = computed(() => page.props.auth?.demo_mode ?? null);

// Only the owner can close the trial, and only while it is still running.
const isVisible = computed(() => Boolean(demoMode.value?.enabled) && Boolean(demoMode.value?.can_deactivate));

const startedAtLabel = computed(() => {
    const startedAt = demoMode.value?.started_at;

    if (!startedAt) {
        return null;
    }

    return new Intl.DateTimeFormat('es-MX', { day: 'numeric', month: 'long' }).format(new Date(startedAt));
});

const deletedItems = [
    'Las ventas y los cortes de caja que se hicieron de prueba',
    'Los clientes, productos y servicios de ejemplo',
    'Todo lo que se registró mientras el modo prueba estuvo activo',
];

const keptItems = [
    'Tus plantillas de impresión, ya listas para imprimir',
    'Tu caja registradora y la configuración del negocio',
    'Todo lo que registres a partir de ahora',
];

const dialogPt = {
    root: { class: '!rounded-3xl !border !border-gray-200 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323]' },
    header: { class: '!pb-0' },
    content: { class: '!pt-4' },
    footer: { class: '!pt-0' },
};

function openDialog() {
    confirmed.value = false;
    dialogVisible.value = true;
}

function deactivate() {
    form.delete(route('demo-mode.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            dialogVisible.value = false;
        },
    });
}
</script>

<template>
    <button v-if="isVisible" type="button" data-tour="demo-mode"
        class="flex h-10 shrink-0 items-center gap-2 rounded-full border border-accent-orange-soft bg-accent-orange-soft px-3 text-accent-orange-strong transition-colors hover:border-accent-orange hover:bg-accent-orange hover:text-white"
        v-tooltip.bottom="'Estás trabajando con datos de ejemplo'" aria-label="Modo prueba" @click="openDialog">
        <span class="relative flex h-2 w-2 shrink-0 items-center justify-center">
            <span class="absolute inline-flex h-full w-full animate-pulse rounded-full bg-accent-orange-strong opacity-60"></span>
            <span class="relative inline-flex h-2 w-2 rounded-full bg-accent-orange-strong"></span>
        </span>
        <span class="text-2xs font-bold uppercase tracking-widest whitespace-nowrap">Modo prueba</span>
    </button>

    <Dialog v-model:visible="dialogVisible" modal :draggable="false" :style="{ width: 'min(32rem, 92vw)' }" :pt="dialogPt">
        <template #header>
            <div class="flex items-center gap-3 min-w-0">
                <Avatar icon="pi pi-exclamation-triangle"
                    class="!bg-accent-orange-soft !text-accent-orange-strong !rounded-xl shrink-0" />
                <div class="min-w-0">
                    <h2 class="text-lg font-light tracking-tight text-gray-900 dark:text-white m-0">Desactivar modo prueba</h2>
                    <p class="text-2xs font-bold uppercase tracking-widest text-gray-500 m-0">
                        Esta acción no se puede deshacer
                    </p>
                </div>
            </div>
        </template>

        <div class="flex flex-col gap-4">
            <p class="text-sm text-gray-700 dark:text-gray-400 m-0">
                Eliminaremos los registros de ejemplo que preparamos para que probaras el sistema.
                <template v-if="startedAtLabel">Los datos de prueba están activos desde el {{ startedAtLabel }}.</template>
            </p>

            <div class="rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] p-3.5">
                <p class="text-2xs font-bold uppercase tracking-widest text-gray-500 m-0 mb-2">Se elimina</p>
                <ul class="m-0 flex list-none flex-col gap-1.5 p-0">
                    <li v-for="item in deletedItems" :key="item"
                        class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-400">
                        <i class="pi pi-minus !text-2xs mt-1 shrink-0 text-gray-400"></i>
                        <span>{{ item }}</span>
                    </li>
                </ul>
            </div>

            <div class="rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] p-3.5">
                <p class="text-2xs font-bold uppercase tracking-widest text-gray-500 m-0 mb-2">Se conserva</p>
                <ul class="m-0 flex list-none flex-col gap-1.5 p-0">
                    <li v-for="item in keptItems" :key="item"
                        class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-400">
                        <i class="pi pi-check !text-2xs mt-1 shrink-0 text-accent-green-strong"></i>
                        <span>{{ item }}</span>
                    </li>
                </ul>
            </div>

            <div class="flex items-start gap-2.5 rounded-2xl border border-accent-orange-soft bg-accent-orange-soft p-3">
                <i class="pi pi-info-circle !text-sm mt-0.5 shrink-0 text-accent-orange-strong"></i>
                <p class="text-sm text-gray-700 dark:text-gray-400 m-0">
                    Cuando desactives el modo prueba no podrás volver a activarlo, porque los datos de ejemplo ya no existirán.
                </p>
            </div>

            <div class="flex items-start gap-2.5">
                <Checkbox v-model="confirmed" inputId="demo-mode-confirm" binary />
                <label for="demo-mode-confirm" class="text-sm text-gray-700 dark:text-gray-400 cursor-pointer">
                    Entiendo que se eliminarán los registros de ejemplo.
                </label>
            </div>
        </div>

        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <Button label="Cancelar" severity="secondary" text class="!rounded-full" :disabled="form.processing"
                    @click="dialogVisible = false" />
                <Button label="Desactivar modo prueba" severity="danger" class="!rounded-full" :loading="form.processing"
                    :disabled="!confirmed" @click="deactivate" />
            </div>
        </template>
    </Dialog>
</template>
