<script setup>
import BluetoothPrinterPanel from './BluetoothPrinterPanel.vue';
import PluginPrinterPanel from './PluginPrinterPanel.vue';

defineProps({
    visible: { type: Boolean, default: false },
    mode: { type: String, default: 'plugin' },
    isMobile: { type: Boolean, default: false },
    // Grouped state of both ways of printing, so the dialog keeps a small API.
    bluetooth: { type: Object, required: true },
    plugin: { type: Object, required: true },
    hasTicketJobs: { type: Boolean, default: false },
    hasLabelJobs: { type: Boolean, default: false },
    labelOffsetX: { type: Number, default: 0 },
    labelOffsetY: { type: Number, default: 0 },
    openDrawer: { type: Boolean, default: false },
    downloadUrl: { type: String, default: '/downloads/ezy_plugin_v1.1.0.exe' },
});

defineEmits([
    'update:visible',
    'update:mode',
    'update:labelOffsetX',
    'update:labelOffsetY',
    'update:openDrawer',
    'scan',
    'disconnect',
    'refresh',
    'show-guide',
    'update:ticketPrinter',
    'update:labelPrinter',
]);
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        header="Configurar impresión"
        :style="{ width: '26rem' }"
        :breakpoints="{ '640px': '95vw' }"
        :pt="{
            root: { class: '!rounded-3xl !border !border-gray-100 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323]' },
            header: { class: '!px-5 !pb-2 !pt-5' },
            content: { class: '!px-5 !pb-4 !pt-2' },
            footer: { class: '!px-5 !pb-5 !pt-0' },
        }"
        @update:visible="$emit('update:visible', $event)"
    >
        <div class="space-y-4">
            <div v-if="!isMobile" class="flex rounded-full bg-gray-100 p-1 dark:bg-[#1a1a1a]">
                <button
                    type="button"
                    class="flex-1 rounded-full px-3 py-1.5 text-xs font-semibold transition-colors"
                    :class="mode === 'plugin'
                        ? 'bg-white text-gray-900 shadow-sm dark:bg-[#3a3a3a] dark:text-white'
                        : 'text-gray-500 hover:text-gray-700 dark:hover:text-gray-300'"
                    @click="$emit('update:mode', 'plugin')"
                >
                    <i class="pi pi-desktop mr-1 !text-2xs" /> Plugin
                </button>
                <button
                    type="button"
                    class="flex-1 rounded-full px-3 py-1.5 text-xs font-semibold transition-colors"
                    :class="mode === 'bluetooth'
                        ? 'bg-white text-gray-900 shadow-sm dark:bg-[#3a3a3a] dark:text-white'
                        : 'text-gray-500 hover:text-gray-700 dark:hover:text-gray-300'"
                    @click="$emit('update:mode', 'bluetooth')"
                >
                    <i class="pi pi-bluetooth mr-1 !text-2xs" /> Bluetooth
                </button>
            </div>

            <PluginPrinterPanel
                v-if="!isMobile && mode === 'plugin'"
                :printers="plugin.printers"
                :ticket-printer="plugin.ticketPrinter"
                :label-printer="plugin.labelPrinter"
                :loading="plugin.loading"
                :error="plugin.error"
                :has-ticket-jobs="hasTicketJobs"
                :has-label-jobs="hasLabelJobs"
                :allow-bluetooth="true"
                :download-url="downloadUrl"
                @update:ticket-printer="$emit('update:ticketPrinter', $event)"
                @update:label-printer="$emit('update:labelPrinter', $event)"
                @refresh="$emit('refresh')"
                @show-guide="$emit('show-guide')"
                @use-bluetooth="$emit('update:mode', 'bluetooth')"
            />

            <BluetoothPrinterPanel
                v-else
                :device-name="bluetooth.deviceName"
                :connected="bluetooth.connected"
                :scanning="bluetooth.scanning"
                :connecting="bluetooth.connecting"
                :error="bluetooth.error"
                :supported="bluetooth.supported"
                :secure="bluetooth.secure"
                :allow-plugin="!isMobile"
                @scan="$emit('scan')"
                @disconnect="$emit('disconnect')"
                @use-plugin="$emit('update:mode', 'plugin')"
            />

            <div
                v-if="!isMobile && mode === 'plugin' && hasTicketJobs"
                class="flex items-center justify-between gap-3 rounded-2xl bg-gray-50 px-3 py-2 dark:bg-[#1a1a1a]"
            >
                <div class="flex min-w-0 flex-col">
                    <span class="text-xs font-semibold text-gray-700 dark:text-gray-200">Abrir cajón de dinero</span>
                    <span class="text-2xs text-gray-400">Se envía junto con el ticket.</span>
                </div>
                <ToggleSwitch
                    :model-value="openDrawer"
                    @update:model-value="$emit('update:openDrawer', $event)"
                />
            </div>

            <div
                v-if="!isMobile && mode === 'plugin' && hasLabelJobs"
                class="space-y-2 rounded-2xl bg-gray-50 p-3 dark:bg-[#1a1a1a]"
            >
                <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                    Ajuste de la etiqueta
                </p>
                <div class="grid grid-cols-2 gap-2">
                    <div class="flex flex-col gap-1">
                        <label class="m-0 text-2xs uppercase tracking-widest text-gray-400">Horizontal</label>
                        <InputNumber
                            :model-value="labelOffsetX"
                            :min="-10"
                            :max="10"
                            :step="0.1"
                            :min-fraction-digits="1"
                            :max-fraction-digits="1"
                            show-buttons
                            size="small"
                            :pt="{ root: { class: '!rounded-xl' } }"
                            @update:model-value="$emit('update:labelOffsetX', Number($event ?? 0))"
                        />
                    </div>
                    <div class="flex flex-col gap-1">
                        <label class="m-0 text-2xs uppercase tracking-widest text-gray-400">Vertical</label>
                        <InputNumber
                            :model-value="labelOffsetY"
                            :min="-10"
                            :max="10"
                            :step="0.1"
                            :min-fraction-digits="1"
                            :max-fraction-digits="1"
                            show-buttons
                            size="small"
                            :pt="{ root: { class: '!rounded-xl' } }"
                            @update:model-value="$emit('update:labelOffsetY', Number($event ?? 0))"
                        />
                    </div>
                </div>
                <p class="m-0 text-2xs text-gray-400">
                    Ajusta en milímetros si la etiqueta sale corrida.
                </p>
            </div>
        </div>

        <template #footer>
            <Button
                label="Listo"
                class="!rounded-full"
                :pt="{ root: { class: '!rounded-full' } }"
                @click="$emit('update:visible', false)"
            />
        </template>
    </Dialog>
</template>
