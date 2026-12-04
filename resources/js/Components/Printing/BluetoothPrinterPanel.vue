<script setup>
defineProps({
    deviceName: { type: String, default: null },
    // Printer already paired in this browser, named even when it is not connected.
    savedName: { type: String, default: null },
    connected: { type: Boolean, default: false },
    scanning: { type: Boolean, default: false },
    connecting: { type: Boolean, default: false },
    error: { type: String, default: null },
    supported: { type: Boolean, default: true },
    secure: { type: Boolean, default: true },
    // Desktop only: the plugin is the usual way to print there.
    allowPlugin: { type: Boolean, default: false },
});

defineEmits(['scan', 'reconnect', 'disconnect', 'use-plugin']);
</script>

<template>
    <div class="space-y-3">
        <div
            v-if="connected"
            class="flex items-center justify-between gap-2 rounded-2xl border border-emerald-100 bg-emerald-50 px-3 py-2.5 dark:border-emerald-900/50 dark:bg-emerald-950/30"
        >
            <div class="flex min-w-0 items-center gap-2 text-emerald-700 dark:text-emerald-300">
                <i class="pi pi-bluetooth !text-sm" />
                <span class="truncate text-xs font-semibold">{{ deviceName ?? 'Impresora' }}</span>
                <span
                    class="shrink-0 rounded-full bg-emerald-200 px-2 py-0.5 text-3xs font-bold uppercase tracking-wider text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200"
                >
                    Conectada
                </span>
            </div>
            <Button
                icon="pi pi-times"
                severity="danger"
                text
                rounded
                class="!size-7 !p-0"
                v-tooltip.top="'Desconectar'"
                @click="$emit('disconnect')"
            />
        </div>

        <template v-else-if="supported && secure">
            <!-- The paired printer is offered first: no picker dialog needed. -->
            <div
                v-if="savedName"
                class="flex items-center justify-between gap-2 rounded-2xl border border-gray-200 bg-gray-50 px-3 py-2.5 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]"
            >
                <div class="flex min-w-0 items-center gap-2 text-gray-600 dark:text-gray-400">
                    <i class="pi pi-bluetooth !text-sm" />
                    <span class="truncate text-xs font-semibold">{{ savedName }}</span>
                    <span
                        class="shrink-0 rounded-full bg-gray-200 px-2 py-0.5 text-3xs font-bold uppercase tracking-wider text-gray-600 dark:bg-[#2f2f2f] dark:text-gray-400"
                    >
                        Guardada
                    </span>
                </div>
                <Button
                    icon="pi pi-refresh"
                    severity="info"
                    text
                    rounded
                    class="!size-7 !shrink-0 !p-0"
                    :loading="connecting"
                    :disabled="scanning"
                    v-tooltip.top="'Reconectar'"
                    @click="$emit('reconnect')"
                />
            </div>

            <Button
                :label="savedName ? 'Buscar otra impresora' : 'Buscar impresora Bluetooth'"
                icon="pi pi-bluetooth"
                :severity="savedName ? 'secondary' : 'info'"
                :outlined="!savedName"
                :text="!!savedName"
                class="w-full"
                :loading="scanning"
                :disabled="connecting"
                @click="$emit('scan')"
            />
        </template>

        <Message v-else-if="supported && !secure" severity="warn" :closable="false" class="!text-xs">
            <span class="block font-medium">Conexión insegura</span>
            <span class="block text-xs opacity-80">
                Web Bluetooth necesita HTTPS o localhost. Abre el sistema por HTTPS o imprime con el plugin.
            </span>
        </Message>

        <Message v-else severity="info" :closable="false" class="!text-xs">
            <span class="block font-medium">Bluetooth no disponible</span>
            <span class="block text-xs opacity-80">
                Solo funciona en Chrome, Edge, Opera o Samsung Internet. Usa la vista previa del ticket para AirPrint.
            </span>
        </Message>

        <Message v-if="error" severity="error" class="!text-xs">
            {{ error }}
        </Message>

        <p v-if="allowPlugin" class="m-0 text-center text-2xs text-gray-400">
            ¿Tienes el plugin instalado?
            <button
                type="button"
                class="font-semibold text-primary-600 underline dark:text-primary-400"
                @click="$emit('use-plugin')"
            >
                Usar el plugin
            </button>
        </p>
    </div>
</template>
