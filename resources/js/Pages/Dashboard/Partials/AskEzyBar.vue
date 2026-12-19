<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useAiAssistant } from '@/Composables/useAiAssistant';

const page = usePage();
const { open } = useAiAssistant();

const firstName = computed(() => (page.props.auth?.user?.name || '').split(' ')[0]);

// Mismos prompts que ya conoce el drawer: abren el asistente con el mensaje
// listo para enviarse.
const quickPrompts = [
    {
        label: 'Revisar mi negocio',
        prompt: 'Revisar mi negocio',
        icon: 'pi pi-search',
        tone: '!bg-accent-blue-soft !text-accent-blue-strong',
    },
    {
        label: 'Ventas de hoy',
        prompt: '¿Cuánto he vendido hoy?',
        icon: 'pi pi-chart-line',
        tone: '!bg-accent-green-soft !text-accent-green-strong',
    },
    {
        label: 'Nuevo producto',
        prompt: 'Crear un nuevo producto',
        icon: 'pi pi-box',
        tone: '!bg-accent-purple-soft !text-accent-purple-strong',
    },
];
</script>

<template>
    <section
        class="relative rounded-3xl bg-gradient-to-r from-accent-orange/70 via-accent-purple/60 to-accent-blue/70 p-[1.5px] shadow-sm">
        <div
            class="relative flex flex-col gap-4 overflow-hidden rounded-[calc(1.5rem-1.5px)] bg-white px-5 py-5 dark:bg-[#232323] md:px-6 md:py-6">

            <!-- Halos decorativos: dan color sin ensuciar el contenido -->
            <span aria-hidden="true"
                class="pointer-events-none absolute -right-16 -top-24 h-52 w-52 rounded-full bg-accent-orange/25 blur-3xl">
            </span>
            <span aria-hidden="true"
                class="pointer-events-none absolute -bottom-24 left-1/3 h-44 w-44 rounded-full bg-accent-purple/20 blur-3xl">
            </span>

            <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3.5 sm:items-center">
                    <span
                        class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-accent-orange to-accent-purple text-white shadow-sm">
                        <i class="pi pi-sparkles animate-sparkle !text-base" aria-hidden="true"></i>
                    </span>

                    <div class="min-w-0">
                        <h2 class="m-0 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">
                            {{ firstName ? `¿Qué revisamos hoy, ${firstName}?` : '¿Qué revisamos hoy?' }}
                        </h2>
                        <p class="m-0 mt-1 text-sm text-gray-600 dark:text-gray-400">
                            Tu agente de IA conoce tus ventas, tu inventario y tus clientes. Pregúntale lo que necesites.
                        </p>
                    </div>
                </div>

                <Button label="Preguntar a mi agente" icon="pi pi-comments" iconPos="right"
                    class="w-full shrink-0 !rounded-full !px-5 !py-2.5 !text-sm !font-semibold hover:!opacity-95 sm:w-auto"
                    :pt="{ root: { class: '!border-0 !bg-gradient-to-r !from-accent-orange !to-accent-purple !text-white' } }"
                    @click="open()" />
            </div>

            <div class="relative flex flex-wrap items-center gap-2">
                <span class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                    Prueba con
                </span>

                <Button v-for="item in quickPrompts" :key="item.label" :label="item.label" :icon="item.icon"
                    severity="secondary" text size="small" :class="item.tone"
                    class="!rounded-full !border-0 !px-3.5 !py-1.5 !text-xs !font-semibold hover:!opacity-80"
                    @click="open(item.prompt)" />

                <span
                    class="ml-auto hidden items-center gap-1.5 text-2xs text-gray-500 dark:text-gray-400 lg:inline-flex">
                    También puedes abrirlo con
                    <kbd
                        class="rounded-md border border-gray-200 bg-gray-50 px-1.5 py-0.5 font-sans text-3xs font-semibold text-gray-600 dark:border-[#3a3a3a] dark:bg-[#1a1a1a] dark:text-gray-300">Ctrl</kbd>
                    +
                    <kbd
                        class="rounded-md border border-gray-200 bg-gray-50 px-1.5 py-0.5 font-sans text-3xs font-semibold text-gray-600 dark:border-[#3a3a3a] dark:bg-[#1a1a1a] dark:text-gray-300">K</kbd>
                </span>
            </div>
        </div>
    </section>
</template>
