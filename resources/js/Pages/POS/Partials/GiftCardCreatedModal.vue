<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useToast } from 'primevue/usetoast';
import { useConfetti } from '@/Composables/useConfetti';

const props = defineProps({
    visible: { type: Boolean, default: false },
    // Card flashed by the controller after the sale: code, amounts and links.
    giftCard: { type: Object, default: null },
});

const emit = defineEmits(['update:visible']);

const toast = useToast();
const isCopied = ref(false);

const confetti = useConfetti();

// The dialog needs a couple of frames to land, so the confetti waits for it.
let celebrateTimer = null;

watch(() => props.visible, (isVisible) => {
    clearTimeout(celebrateTimer);

    if (!isVisible) {
        confetti.stop();
        return;
    }

    celebrateTimer = setTimeout(confetti.celebrate, 200);
});

onBeforeUnmount(() => {
    clearTimeout(celebrateTimer);
    confetti.stop();
});

const code = computed(() => props.giftCard?.code ?? '');
const publicUrl = computed(() => props.giftCard?.public_url ?? '');
const whatsappUrl = computed(() => props.giftCard?.whatsapp_url ?? null);
const amount = computed(() => Number(props.giftCard?.initial_amount) || 0);
const recipientName = computed(() => props.giftCard?.recipient_name ?? '');

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(value || 0);

const close = () => emit('update:visible', false);

/** Opens WhatsApp in a new tab: the cashier sends the card from the phone of the business. */
const sendByWhatsApp = () => {
    if (!whatsappUrl.value) return;

    window.open(whatsappUrl.value, '_blank', 'noopener');
};

const copyLink = async () => {
    if (!publicUrl.value) return;

    try {
        await navigator.clipboard.writeText(publicUrl.value);
        isCopied.value = true;
        toast.add({ severity: 'success', summary: 'Enlace copiado', detail: 'Pégalo en el chat de quien recibe la tarjeta.', life: 2500 });
        setTimeout(() => { isCopied.value = false; }, 2000);
    } catch (error) {
        toast.add({ severity: 'error', summary: 'No se pudo copiar', detail: 'Copia el enlace desde el navegador.', life: 3000 });
    }
};
</script>

<template>
    <Dialog :visible="visible" modal :draggable="false" :dismissableMask="true" class="w-full max-w-md"
        :breakpoints="{ '575px': '92vw' }" @update:visible="(value) => emit('update:visible', value)" :pt="{
            root: { class: 'overflow-hidden' },
            header: { class: 'px-6 pt-5 pb-0' },
            title: { class: 'text-base font-medium tracking-tight m-0' },
            content: { class: 'px-6 pb-6 pt-1' },
        }">

        <template #header>
            <h2 class="text-base font-medium tracking-tight text-gray-900 dark:text-white m-0">Tarjeta de regalo vendida</h2>
        </template>

        <div class="flex flex-col items-center text-center">
            <div class="relative flex items-center justify-center w-24 h-24 mt-2 mb-3">
                <div
                    class="relative flex items-center justify-center w-16 h-16 rounded-full bg-primary-500 text-white shadow-[0_16px_40px_-12px_rgba(249,115,22,0.85)]">
                    <i class="pi pi-gift !text-2xl"></i>
                </div>
            </div>

            <h3 class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0">¡Tarjeta lista!</h3>

            <p class="text-xs text-gray-500 dark:text-gray-400 mt-2 mb-5 m-0">
                Folio
                <span class="font-semibold tabular-nums text-gray-900 dark:text-white">#{{ giftCard?.folio }}</span>
                <template v-if="recipientName"> · para {{ recipientName }}</template>
            </p>

            <!-- Code the customer shows or types at the register -->
            <div
                class="w-full rounded-2xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] px-5 py-4">
                <p class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Código de la tarjeta</p>
                <p class="mt-1 mb-0 font-mono text-xl font-semibold tracking-wider text-gray-900 dark:text-white break-all">
                    {{ code }}
                </p>
                <div class="mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a] flex items-end justify-between">
                    <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Saldo</span>
                    <span class="text-2xl font-light tracking-tight tabular-nums text-gray-900 dark:text-white leading-none">
                        {{ formatCurrency(amount) }}
                    </span>
                </div>
            </div>

            <Button v-if="whatsappUrl" label="Enviar por WhatsApp" icon="pi pi-whatsapp" class="w-full !mt-4 !rounded-full"
                @click="sendByWhatsApp" />

            <Button label="Copiar enlace" :icon="isCopied ? 'pi pi-check' : 'pi pi-link'" severity="secondary" outlined
                class="w-full !mt-2 !rounded-full" @click="copyLink" />

            <p v-if="!whatsappUrl" class="text-3xs uppercase tracking-widest font-bold text-gray-500 dark:text-gray-400 mt-3 mb-0">
                Sin teléfono del destinatario: comparte el enlace por tu cuenta.
            </p>

            <Button label="Nueva venta" icon="pi pi-plus" severity="secondary" text class="w-full !mt-2" @click="close" />
        </div>
    </Dialog>
</template>
