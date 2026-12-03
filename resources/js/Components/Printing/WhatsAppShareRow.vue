<script setup>
defineProps({
    phone: { type: String, default: '' },
    hint: { type: String, default: '' },
    error: { type: String, default: null },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});

defineEmits(['update:phone', 'send']);
</script>

<template>
    <div class="rounded-2xl border border-gray-200 bg-white dark:border-[#3a3a3a] dark:bg-[#232323]">
        <div class="flex items-center gap-2 px-3 py-2">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-2xl bg-emerald-500 text-white">
                <i class="pi pi-whatsapp !text-sm" />
            </span>

            <!-- Borderless field: the row itself is the input shell -->
            <div
                class="flex min-w-0 flex-1 items-center gap-1 border-b border-dashed border-gray-200 py-1 transition-colors focus-within:border-emerald-500 dark:border-[#3a3a3a]"
            >
                <span class="shrink-0 text-xs font-semibold text-gray-500">+52</span>
                <InputText
                    :model-value="phone"
                    type="tel"
                    inputmode="tel"
                    placeholder="WhatsApp del cliente"
                    class="w-full"
                    :pt="{
                        root: {
                            class: '!w-full !border-0 !bg-transparent !px-0 !py-0 !text-sm !text-gray-900 !shadow-none focus:!ring-0 dark:!text-white',
                        },
                    }"
                    @update:model-value="$emit('update:phone', $event)"
                    @keydown.enter.stop
                />
            </div>

            <Button
                label="Enviar"
                severity="success"
                size="small"
                :loading="loading"
                :disabled="disabled || loading"
                :pt="{
                    root: { class: '!shrink-0 !rounded-full !px-3' },
                    label: { class: '!text-2xs' },
                    loadingIcon: { class: '!text-2xs' },
                }"
                @click="$emit('send')"
            />
        </div>

        <p v-if="hint && !error" class="m-0 px-3 pb-2 text-2xs text-gray-500">
            {{ hint }}
        </p>

        <Message v-if="error" severity="error" variant="simple" size="small" class="!mx-3 !mb-2">
            {{ error }}
        </Message>
    </div>
</template>
