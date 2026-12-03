<script setup>
import { computed } from 'vue';

const props = defineProps({
    printers: { type: Array, default: () => [] },
    ticketPrinter: { type: String, default: null },
    labelPrinter: { type: String, default: null },
    loading: { type: Boolean, default: false },
    error: { type: String, default: null },
    hasTicketJobs: { type: Boolean, default: false },
    hasLabelJobs: { type: Boolean, default: false },
    allowBluetooth: { type: Boolean, default: false },
    downloadUrl: { type: String, default: '/downloads/ezy_plugin_v1.1.0.exe' },
});

defineEmits(['update:ticketPrinter', 'update:labelPrinter', 'refresh', 'show-guide', 'use-bluetooth']);

const placeholder = computed(() => {
    if (props.loading) return 'Buscando impresoras…';
    if (props.printers.length === 0) return 'No hay impresoras detectadas';

    return 'Selecciona una impresora';
});

const selectPt = {
    root: { class: '!rounded-2xl !border-gray-100 dark:!border-[#3a3a3a] !bg-gray-50 dark:!bg-[#1a1a1a]' },
};
</script>

<template>
    <div class="space-y-3">
        <div class="flex items-center justify-between">
            <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                Impresoras del plugin
            </p>
            <Button
                icon="pi pi-refresh"
                text
                rounded
                severity="secondary"
                class="!size-7 !p-0"
                :loading="loading"
                v-tooltip.top="'Recargar lista'"
                @click="$emit('refresh')"
            />
        </div>

        <p
            v-if="!hasTicketJobs && !hasLabelJobs"
            class="m-0 rounded-2xl bg-gray-50 px-3 py-2 text-xs text-gray-500 dark:bg-[#1a1a1a]"
        >
            Estas plantillas no requieren una impresora específica.
        </p>

        <template v-else>
            <div v-if="hasTicketJobs" class="flex flex-col gap-1.5">
                <label class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                    Impresora de tickets
                </label>
                <Select
                    :model-value="ticketPrinter"
                    :options="printers"
                    :placeholder="placeholder"
                    :loading="loading"
                    :disabled="printers.length === 0 || loading"
                    class="w-full"
                    :pt="selectPt"
                    @update:model-value="$emit('update:ticketPrinter', $event)"
                />
            </div>

            <div v-if="hasLabelJobs" class="flex flex-col gap-1.5">
                <label class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                    Impresora de etiquetas
                </label>
                <Select
                    :model-value="labelPrinter"
                    :options="printers"
                    :placeholder="placeholder"
                    :loading="loading"
                    :disabled="printers.length === 0 || loading"
                    class="w-full"
                    :pt="selectPt"
                    @update:model-value="$emit('update:labelPrinter', $event)"
                />
            </div>

            <p v-if="hasTicketJobs" class="m-0 text-2xs leading-relaxed text-gray-400">
                Se enviará la instrucción para abrir el cajón de dinero. Si tu equipo no tiene uno automático,
                el ticket se imprime igual.
            </p>
        </template>

        <InlineMessage v-if="error" severity="error" class="!text-xs">
            <div class="space-y-1">
                <p class="m-0">{{ error }}</p>
                <p class="m-0">
                    <a :href="downloadUrl" download class="font-semibold underline" @click="$emit('show-guide')">
                        Descargar el plugin
                    </a>
                    o revisa cómo activarlo.
                </p>
            </div>
        </InlineMessage>

        <InlineMessage
            v-else-if="!loading && printers.length === 0"
            severity="info"
            class="!text-xs"
        >
            <div class="space-y-1">
                <p class="m-0">No se detectaron impresoras. Verifica que el plugin esté activo.</p>
                <p class="m-0">
                    <button type="button" class="font-semibold underline" @click="$emit('show-guide')">
                        Ver cómo activar el plugin
                    </button>
                    <template v-if="allowBluetooth">
                        · <button type="button" class="font-semibold underline" @click="$emit('use-bluetooth')">
                            Imprimir por Bluetooth
                        </button>
                    </template>
                </p>
            </div>
        </InlineMessage>
    </div>
</template>
