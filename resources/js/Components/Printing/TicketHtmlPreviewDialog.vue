<script setup>
defineProps({
    visible: { type: Boolean, default: false },
    html: { type: String, default: '' },
    loading: { type: Boolean, default: false },
});

defineEmits(['update:visible', 'print', 'download']);
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        header="Vista previa del ticket"
        :style="{ width: '32rem' }"
        :breakpoints="{ '640px': '95vw' }"
        :pt="{
            root: { class: '!rounded-3xl !border !border-gray-100 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323]' },
            header: { class: '!px-5 !pb-2 !pt-5' },
            content: { class: '!px-5 !pb-4 !pt-2' },
            footer: { class: '!px-5 !pb-5 !pt-0' },
        }"
        @update:visible="$emit('update:visible', $event)"
    >
        <div class="rounded-2xl border border-gray-100 bg-white p-3 dark:border-[#3a3a3a]">
            <div
                v-if="loading"
                class="flex items-center justify-center gap-2 py-16 text-xs text-gray-500"
            >
                <i class="pi pi-spin pi-spinner !text-sm" />
                Generando vista previa…
            </div>
            <iframe
                v-else-if="html"
                :srcdoc="html"
                title="Vista previa del ticket"
                class="w-full border-0"
                style="min-height: 24rem;"
                sandbox="allow-same-origin"
            />
            <p v-else class="m-0 py-16 text-center text-xs text-gray-500">
                Elige una plantilla para ver el ticket completo.
            </p>
        </div>

        <template #footer>
            <Button
                label="Descargar"
                icon="pi pi-download"
                severity="help"
                outlined
                :disabled="!html"
                :pt="{ root: { class: '!rounded-full' } }"
                @click="$emit('download')"
            />
            <Button
                label="AirPrint"
                icon="pi pi-print"
                :disabled="!html"
                :pt="{ root: { class: '!rounded-full' } }"
                @click="$emit('print')"
            />
        </template>
    </Dialog>
</template>
