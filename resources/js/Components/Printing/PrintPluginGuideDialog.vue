<script setup>
defineProps({
    visible: { type: Boolean, default: false },
    downloadUrl: { type: String, default: '/downloads/ezy_plugin_v1.1.0.exe' },
});

const emit = defineEmits(['update:visible']);

// Instructions shown when the printing plugin is not running on the device.
const steps = [
    'Descarga el instalador y haz doble clic en el archivo descargado.',
    'Espera unos segundos: el plugin se abre en segundo plano, sin mostrar ninguna ventana.',
    'Revisa la barra de tareas de Windows (parte inferior de la pantalla) y confirma que aparece el ícono del plugin, como en la imagen.',
    'Si el ícono ya está visible, cierra este aviso y pulsa "Recargar lista" para detectar tus impresoras.',
];

function close() {
    emit('update:visible', false);
}
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        header="Activa el plugin de impresión"
        :style="{ width: '34rem' }"
        :breakpoints="{ '640px': '95vw' }"
        :pt="{
            root: { class: '!rounded-3xl !border !border-gray-100 dark:!border-[#3a3a3a]' },
            header: { class: '!pt-5 !px-5 !pb-2' },
            content: { class: '!px-5 !pt-2 !pb-4' },
            footer: { class: '!px-5 !pb-5 !pt-0' },
        }"
        @update:visible="close"
    >
        <div class="space-y-4">
            <p class="text-sm text-gray-700 dark:text-gray-300 m-0">
                Cada vez que necesites imprimir un ticket, asegúrate de que el plugin esté activo.
            </p>

            <p class="text-sm text-gray-500 dark:text-gray-400 m-0">
                El plugin se abre en segundo plano: no muestra ninguna ventana ni aviso en pantalla.
            </p>

            <ol class="space-y-3 list-none m-0 p-0">
                <li v-for="(step, index) in steps" :key="step" class="flex items-start gap-3">
                    <span
                        class="size-6 rounded-full bg-primary-500/15 text-primary-600 dark:text-primary-400 text-xs font-bold flex items-center justify-center shrink-0 mt-0.5"
                    >
                        {{ index + 1 }}
                    </span>
                    <p class="text-sm m-0 text-gray-700 dark:text-gray-300">{{ step }}</p>
                </li>
            </ol>

            <figure
                class="m-0 rounded-2xl border border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] p-3"
            >
                <img
                    src="/images/tutorials/plugin_info.png"
                    alt="Ícono del plugin de impresión en la barra de tareas de Windows"
                    class="w-full h-auto rounded-xl"
                />
                <figcaption class="text-[11px] text-gray-500 mt-2 leading-snug">
                    El ícono aparece en la bandeja del sistema, junto al reloj de Windows.
                </figcaption>
            </figure>

            <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                Si el ícono no aparece o no puedes descargar el archivo, escríbenos por whatsapp al
                +52 33 2170 5650 o a notificaciones@ezyventas.com y te lo compartimos.
            </p>
        </div>

        <template #footer>
            <Button label="Cerrar" text severity="secondary" @click="close" />
            <Button
                as="a"
                :href="downloadUrl"
                download
                label="Descargar plugin"
                icon="pi pi-download"
                class="!rounded-full"
            />
        </template>
    </Dialog>
</template>