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
    { label: 'Revisar mi negocio', prompt: 'Revisar mi negocio', icon: 'pi pi-search' },
    { label: 'Ventas de hoy', prompt: '¿Cuánto he vendido hoy?', icon: 'pi pi-chart-line' },
    { label: 'Nuevo producto', prompt: 'Crear un nuevo producto', icon: 'pi pi-box' },
];
</script>

<template>
    <section
        class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-primary via-primary to-primarylight shadow-sm dark:to-accent-orange-soft">
        <!-- Halos decorativos: dan profundidad de banner sin ensuciar el contenido -->
        <span aria-hidden="true"
            class="pointer-events-none absolute -right-12 -top-28 h-64 w-64 rounded-full bg-white/25 blur-3xl"></span>
        <span aria-hidden="true"
            class="pointer-events-none absolute -bottom-28 left-1/4 h-56 w-56 rounded-full bg-white/15 blur-3xl"></span>

        <div class="relative flex flex-col gap-5 px-6 py-7 md:px-8 md:py-9">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-4 sm:items-center">
                    <span
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/20 ring-1 ring-white/40 backdrop-blur-sm">
                        <i class="pi pi-sparkles animate-sparkle !text-xl text-white" aria-hidden="true"></i>
                    </span>

                    <div class="min-w-0">
                        <h2 class="m-0 text-xl font-semibold tracking-tight text-white">
                            {{ firstName ? `¿Qué revisamos hoy, ${firstName}?` : '¿Qué revisamos hoy?' }}
                        </h2>
                        <p class="m-0 mt-1.5 max-w-xl text-sm text-white/90">
                            Tu agente de IA conoce tus ventas, tu inventario y tus clientes. Pregúntale lo que necesites.
                        </p>
                    </div>
                </div>

                <Button label="Preguntar a mi agente" icon="pi pi-comments" iconPos="right"
                    class="w-full shrink-0 !rounded-full !px-5 !py-3 !text-sm !font-semibold sm:w-auto"
                    :pt="{ root: { class: '!border-0 !bg-white !text-primary hover:!bg-gray-50' } }"
                    @click="open()" />
            </div>

            <div class="relative flex flex-wrap items-center gap-2">
                <span class="m-0 text-2xs font-bold uppercase tracking-widest text-white/80">
                    Prueba con
                </span>

                <Button v-for="item in quickPrompts" :key="item.label" :label="item.label" :icon="item.icon"
                    severity="secondary" text size="small"
                    class="!rounded-full !border-0 !bg-white/20 !px-3.5 !py-1.5 !text-xs !font-semibold !text-white backdrop-blur-sm hover:!bg-white/30"
                    @click="open(item.prompt)" />

                <span class="ml-auto hidden items-center gap-1.5 text-2xs text-white/80 lg:inline-flex">
                    También puedes abrirlo con
                    <kbd
                        class="rounded-md border border-white/30 bg-white/20 px-1.5 py-0.5 font-sans text-3xs font-semibold text-white">Ctrl</kbd>
                    +
                    <kbd
                        class="rounded-md border border-white/30 bg-white/20 px-1.5 py-0.5 font-sans text-3xs font-semibold text-white">K</kbd>
                </span>
            </div>
        </div>
    </section>
</template>
