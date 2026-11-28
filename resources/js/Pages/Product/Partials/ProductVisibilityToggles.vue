<script setup>
defineProps({
    product: { type: Object, required: true },
    hasOnlineStore: { type: Boolean, default: false },
});

defineEmits(['toggle-pos', 'toggle-online', 'toggle-featured']);

const baseClass = 'flex items-center gap-1 px-2 py-1 rounded-full text-[10px] font-semibold uppercase tracking-wider cursor-pointer transition-all border';
const activeClass = {
    pos: 'bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-400 border-blue-200 dark:border-blue-800/50 hover:bg-blue-100 dark:hover:bg-blue-900/40',
    online: 'bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 border-green-200 dark:border-green-800/50 hover:bg-green-100 dark:hover:bg-green-900/40',
    featured: 'bg-yellow-50 dark:bg-yellow-900/20 text-yellow-700 dark:text-yellow-400 border-yellow-200 dark:border-yellow-800/50 hover:bg-yellow-100 dark:hover:bg-yellow-900/40',
};
const inactiveClass = 'bg-gray-50 dark:bg-[#1a1a1a] text-gray-400 dark:text-gray-500 border-gray-200 dark:border-[#3a3a3a] hover:bg-gray-100 dark:hover:bg-[#2a2a2a]';
</script>

<template>
    <div class="flex flex-wrap items-center gap-1.5" @click.stop>
        <button @click="$emit('toggle-pos')" :class="[baseClass, product.show_in_pos ? activeClass.pos : inactiveClass]"
            v-tooltip.top="product.show_in_pos ? 'Visible en Punto de Venta — clic para ocultar' : 'Oculto en Punto de Venta — clic para mostrar'">
            <i :class="product.show_in_pos ? 'pi pi-shop !text-[10px]' : 'pi pi-eye-slash !text-[10px]'" />
        </button>

        <button v-if="hasOnlineStore" @click="$emit('toggle-online')" :class="[baseClass, product.show_online ? activeClass.online : inactiveClass]"
            v-tooltip.top="product.show_online ? 'Visible en tienda en línea — clic para ocultar' : 'Oculto en tienda — clic para mostrar'">
            <span class="w-1.5 h-1.5 rounded-full" :class="product.show_online ? 'bg-green-500' : 'bg-gray-400'" />
            <i class="pi pi-globe !text-[10px]" />
        </button>

        <button v-if="hasOnlineStore" @click="$emit('toggle-featured')" :class="[baseClass, product.is_featured ? activeClass.featured : inactiveClass]"
            v-tooltip.top="product.is_featured ? 'Destacado en tienda — clic para quitar' : 'No destacado — clic para destacar'">
            <i :class="product.is_featured ? 'pi pi-star-fill !text-[10px]' : 'pi pi-star !text-[10px]'" />
        </button>
    </div>
</template>
