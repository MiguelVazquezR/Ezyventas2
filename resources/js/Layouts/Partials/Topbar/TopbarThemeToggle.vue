<script setup>
import { computed } from 'vue';
import { useLayout } from '@/Layouts/composables/layout';

const { toggleDarkMode, isDarkTheme } = useLayout();

const actionLabel = computed(() => (isDarkTheme.value ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'));
const actionIcon = computed(() => (isDarkTheme.value ? 'pi pi-sun' : 'pi pi-moon'));

// 40px circular icon button so it lines up with the rest of the topbar actions.
const buttonPt = computed(() => ({
    root: {
        class: '!w-10 !h-10 !p-0 !rounded-full !border-0 !bg-transparent !shadow-none hover:!bg-gray-100 dark:hover:!bg-[#1a1a1a] !transition-colors',
    },
    icon: {
        class: `!text-xl ${isDarkTheme.value ? '!text-amber-500' : '!text-gray-400'}`,
    },
}));
</script>

<template>
    <Button
        type="button"
        text
        rounded
        :icon="actionIcon"
        :aria-label="actionLabel"
        v-tooltip.bottom="actionLabel"
        :pt="buttonPt"
        @click="toggleDarkMode"
    />
</template>
