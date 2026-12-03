<script setup>
import { computed } from 'vue';
import { groupPosShortcuts } from '@/Composables/posShortcuts';

defineProps({
    visible: { type: Boolean, default: false },
});

const emit = defineEmits(['update:visible']);

const closeModal = () => emit('update:visible', false);

const groupTitles = {
    sale: 'Ventas',
    toolbar: 'Barra superior',
    system: 'Navegador',
};

const groupHints = {
    sale: 'Operan en todo el punto de venta',
    toolbar: 'Se activan con Alt + letra',
    system: 'Los controla el navegador',
};

const groups = computed(() =>
    Object.entries(groupPosShortcuts()).map(([id, shortcuts]) => ({
        id,
        title: groupTitles[id] ?? id,
        hint: groupHints[id] ?? '',
        shortcuts,
    }))
);
</script>

<template>
    <Dialog :visible="visible" @update:visible="closeModal" modal
        header="Atajos de teclado" class="w-full max-w-3xl"
        :breakpoints="{ '960px': '75vw', '640px': '95vw' }"
        :pt="{
            root: { class: 'dark:bg-[#232323] border-none shadow-2xl rounded-3xl overflow-hidden' },
            header: { class: 'dark:bg-[#232323] border-b border-gray-100 dark:border-[#3a3a3a] px-8 py-6' },
            title: { class: 'text-xl md:text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0' },
            content: { class: 'dark:bg-[#232323] px-8 py-6' },
            footer: { class: 'dark:bg-[#232323] border-t border-gray-100 dark:border-[#3a3a3a] px-8 py-4' }
        }">

        <div class="space-y-5">
            <div class="bg-gray-50 dark:bg-[#1a1a1a] p-4 rounded-2xl flex gap-3 items-start border border-gray-100 dark:border-[#3a3a3a]">
                <div class="bg-white dark:bg-[#232323] w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm">
                    <i class="pi pi-bolt !text-lg text-primary-500"></i>
                </div>
                <p class="text-sm text-gray-600 dark:text-gray-300 m-0 leading-relaxed">
                    Opera la caja sin soltar el teclado. Los atajos funcionan en todo el punto de venta
                    y se desactivan mientras un modal esté abierto.
                </p>
            </div>

            <div v-for="group in groups" :key="group.id"
                class="bg-gray-50 dark:bg-[#1a1a1a] border border-gray-100 dark:border-[#3a3a3a] rounded-2xl p-5">
                <div class="flex items-baseline justify-between gap-3 mb-4">
                    <h3 class="text-sm font-light tracking-tight text-gray-900 dark:text-white m-0">{{ group.title }}</h3>
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500">{{ group.hint }}</span>
                </div>

                <ul class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-3 m-0 p-0 list-none">
                    <li v-for="shortcut in group.shortcuts" :key="`${shortcut.alt ? 'alt+' : ''}${shortcut.key}`"
                        class="flex items-center justify-between gap-3 border-b border-dashed border-gray-200 dark:border-[#2f2f2f] pb-2 last:border-0">
                        <span class="text-xs text-gray-600 dark:text-gray-400 leading-snug">{{ shortcut.label }}</span>
                        <kbd
                            class="flex-shrink-0 bg-white dark:bg-[#232323] text-xs font-mono font-bold px-2.5 py-1 rounded-lg border border-gray-200 dark:border-[#3a3a3a] text-gray-900 dark:text-gray-100 shadow-sm">
                            {{ shortcut.display }}
                        </kbd>
                    </li>
                </ul>
            </div>
        </div>

        <template #footer>
            <div class="flex justify-end">
                <Button label="Entendido" icon="pi pi-check" @click="closeModal" autofocus
                    class="!rounded-xl !uppercase !tracking-widest !text-xs !font-bold px-8" />
            </div>
        </template>
    </Dialog>
</template>
