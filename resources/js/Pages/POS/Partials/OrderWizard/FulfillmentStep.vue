<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: 'delivery' },
});

const emit = defineEmits(['update:modelValue']);

const options = [
    {
        value: 'delivery',
        icon: 'pi pi-truck',
        title: 'Envío a domicilio',
        description: 'El pedido sale de la tienda con una dirección de entrega y un cargo por envío.',
    },
    {
        value: 'pickup',
        icon: 'pi pi-shop',
        title: 'Recoger en tienda',
        description: 'El cliente pasa por la sucursal en la fecha indicada, sin costo de envío.',
    },
];

const selected = computed(() => props.modelValue);
</script>

<template>
    <div class="flex flex-col gap-4">
        <p class="text-sm text-gray-500 dark:text-gray-400 m-0">
            Elige cómo se entrega el pedido. El inventario se reserva en ambos casos.
        </p>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <button v-for="option in options" :key="option.value" type="button"
                @click="emit('update:modelValue', option.value)"
                class="text-left p-5 rounded-2xl border transition-colors flex flex-col gap-4"
                :class="selected === option.value
                    ? 'border-primary-500 bg-primary-50 dark:bg-primary-500/10'
                    : 'border-gray-100 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] hover:border-gray-300 dark:hover:border-[#4a4a4a]'">
                <div class="flex items-center justify-between">
                    <div class="w-10 h-10 rounded-full flex items-center justify-center border"
                        :class="selected === option.value
                            ? 'bg-primary-500 text-white border-primary-500'
                            : 'bg-white dark:bg-[#232323] text-gray-400 border-gray-200 dark:border-[#3a3a3a]'">
                        <i :class="[option.icon, '!text-base']"></i>
                    </div>
                    <i v-if="selected === option.value" class="pi pi-check-circle text-primary-500 !text-lg"></i>
                </div>

                <div>
                    <p class="text-base font-medium text-gray-900 dark:text-white m-0">{{ option.title }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 m-0 mt-1 leading-relaxed">
                        {{ option.description }}
                    </p>
                </div>
            </button>
        </div>
    </div>
</template>
