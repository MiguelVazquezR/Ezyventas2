<script setup>
/**
 * Public shell of the gift card page: it opens without a session, so it carries
 * its own brand header and has no sidebar, topbar nor toasts from the panel.
 */
defineProps({
    businessName: { type: String, default: null },
    businessLogoUrl: { type: String, default: null },
});
</script>

<template>
    <div class="min-h-screen bg-gray-50 text-gray-900 antialiased flex flex-col">
        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex w-full max-w-3xl items-center gap-3 px-5 py-4">
                <img v-if="businessLogoUrl" :src="businessLogoUrl" :alt="businessName || 'Logotipo'"
                    class="h-9 max-w-[120px] object-contain object-left" />
                <div v-else
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-900 text-xs font-bold text-white">
                    {{ (businessName || 'E').charAt(0).toUpperCase() }}
                </div>

                <span class="truncate text-sm font-medium text-gray-900 m-0">{{ businessName || 'Tarjeta de regalo' }}</span>

                <span class="ml-auto shrink-0 text-2xs font-bold uppercase tracking-widest text-gray-500 m-0">
                    Tarjeta de regalo
                </span>
            </div>
        </header>

        <main class="mx-auto w-full max-w-3xl flex-1 px-5 py-8 md:py-12">
            <slot />
        </main>

        <footer class="mx-auto w-full max-w-3xl px-5 pb-10 text-center">
            <p class="m-0 text-3xs font-bold uppercase tracking-widest text-gray-500">
                Preséntala en caja para usarla en cualquiera de nuestras sucursales
            </p>
        </footer>
    </div>
</template>
