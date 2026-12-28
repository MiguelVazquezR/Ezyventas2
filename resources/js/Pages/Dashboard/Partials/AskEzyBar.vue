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
    {
        label: 'Qué debo surtir',
        prompt: '¿Qué productos debo surtir? Dime qué está por agotarse o ya se agotó, cuánto vendería si lo repongo y en qué orden conviene comprar.',
        icon: 'pi pi-shopping-cart',
    },
    {
        label: 'Qué me hace perder dinero',
        prompt: '¿Qué me está haciendo perder dinero? Analiza mis ventas, los productos caros con baja rotación que tengo detenidos en inventario, la deuda de mis clientes y mis gastos, y dime las 3 acciones más urgentes.',
        icon: 'pi pi-money-bill',
    },
    { label: 'Nuevo producto', prompt: 'Crear un nuevo producto', icon: 'pi pi-box' },
];

/**
 * Acciones blancas sobre el naranja del banner: el texto queda oscuro y el
 * ícono conserva el acento de la marca. Devuelve un objeto nuevo por render
 * para no compartir la misma referencia entre botones.
 */
const whiteButtonPt = () => ({
    root: { class: '!border-0 !bg-white hover:!bg-white/90' },
    label: { class: '!text-gray-900' },
    icon: { class: '!text-accent-orange' },
});
</script>

<template>
    <section
        class="relative isolate overflow-hidden rounded-3xl bg-[linear-gradient(105deg,#FE6A12_0%,#FF7118_34%,#FF9B45_64%,#FFD5A0_100%)] shadow-[0_22px_45px_-32px_rgba(180,70,10,0.85)]">
        <!-- Formas suaves: dan la profundidad de banner ilustrado sin competir con el texto -->
        <span aria-hidden="true"
            class="pointer-events-none absolute -right-24 -top-28 h-[180%] w-[58%] rotate-[-10deg] rounded-[50%] bg-[radial-gradient(circle_at_38%_36%,rgba(255,238,210,0.9),rgba(255,216,166,0.12)_68%)] blur-xl"></span>
        <span aria-hidden="true"
            class="pointer-events-none absolute -bottom-24 -left-20 h-56 w-56 rounded-full bg-white/25 blur-3xl"></span>

        <div
            class="relative z-10 flex flex-col gap-6 px-5 pt-6 pb-40 sm:px-7 sm:pt-7 sm:pb-48 md:px-9 md:pt-9 lg:gap-8 lg:pb-10 lg:pl-10 lg:pr-[19rem] xl:pr-[24rem]">
            <div class="flex items-start gap-4 md:gap-5">
                <span
                    class="relative flex h-14 w-14 shrink-0 items-center justify-center rounded-[1.25rem] bg-white/25 shadow-[inset_0_1px_0_rgba(255,255,255,0.6)] ring-1 ring-white/50 backdrop-blur-sm md:h-[4.5rem] md:w-[4.5rem] md:rounded-[1.75rem]">
                    <i class="pi pi-sparkles animate-sparkle !text-2xl text-white md:!text-4xl" aria-hidden="true"></i>
                    <i class="pi pi-sparkles absolute -right-3 -top-3.5 !text-2xs text-white/70" aria-hidden="true"></i>
                    <i class="pi pi-sparkles absolute -right-4 top-3 !text-3xs text-white/50" aria-hidden="true"></i>
                </span>

                <div class="min-w-0">
                    <h2 class="m-0 text-xl font-bold leading-tight tracking-tight text-white sm:text-2xl lg:text-3xl">
                        {{ firstName ? `¿Qué revisamos hoy, ${firstName}?` : '¿Qué revisamos hoy?' }}
                    </h2>
                    <p class="m-0 mt-2 max-w-lg text-sm leading-snug text-white/90 md:text-base">
                        Tu agente de IA conoce tus ventas, tu inventario y tus clientes. Pregúntale lo que necesites.
                    </p>
                </div>
            </div>

            <div class="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center">
                <span class="hidden text-2xs font-bold uppercase tracking-widest text-white/85 sm:inline">
                    Prueba con
                </span>

                <Button v-for="item in quickPrompts" :key="item.label" :label="item.label" :icon="item.icon"
                    class="w-full !rounded-full !px-5 !py-2.5 !text-sm !font-semibold shadow-[0_14px_26px_-18px_rgba(120,45,0,0.7)] sm:w-auto lg:!py-3"
                    :pt="whiteButtonPt()" @click="open(item.prompt)" />
            </div>
        </div>

        <!-- Robot ilustrativo: centrado abajo en móvil, anclado a la derecha en escritorio -->
        <img src="/images/Friendly_Robot.png" alt="" aria-hidden="true" draggable="false"
            class="pointer-events-none absolute bottom-0 left-1/2 h-36 w-auto max-w-none -translate-x-1/2 select-none sm:h-40 lg:left-auto lg:right-6 lg:h-[58%] lg:translate-x-0 xl:right-10" />
    </section>
</template>
