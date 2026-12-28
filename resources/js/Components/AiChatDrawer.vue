<script setup>
import { computed, ref, nextTick, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import { useAiChat } from '@/composables/useAiChat';
import { useAiAssistant } from '@/Composables/useAiAssistant';
import { useSupportWhatsApp } from '@/Composables';

const props = defineProps({
    /** Control the drawer visibility from parent. */
    visible: Boolean,
});

const emit = defineEmits(['update:visible']);

const {
    messages,
    conversations: history,
    isThinking,
    writeMode: isWriteMode,
    sendMessage,
    fetchConversations,
    loadConversation,
    startNewChat: createNewChat,
    deleteConversation,
    deleteAllConversations,
} = useAiChat();

const confirm = useConfirm();
const page = usePage();
const { supportWhatsAppUrl } = useSupportWhatsApp();

const promptText = ref('');
const messagesContainer = ref(null);
const usagePopover = ref(null);
const optionsMenu = ref(null);
const usagePercent = ref(0);
const historySearch = ref('');
const showHistoryView = ref(false);
const showClearConfirm = ref(false);

const userName = computed(() => page.props.auth?.user?.name ?? '');

const filteredHistory = computed(() => {
    const term = historySearch.value.trim().toLowerCase();

    if (!term) return history.value;

    return history.value.filter((chat) => (chat.title || '').toLowerCase().includes(term));
});

/** Drawer pass-through so the panel keeps the Tesla look in both themes. */
const drawerPt = computed(() => ({
    mask: { class: '!bg-black/50' },
    root: {
        class: [
            '!bg-white dark:!bg-[#232323]',
            isWriteMode.value ? '!border-t-[3px] !border-t-amber-500' : '',
        ].join(' '),
    },
    header: { class: '!px-3 !py-3 !border-b !border-gray-200 dark:!border-[#3a3a3a]' },
    content: { class: '!p-0 !flex !flex-col !flex-1 !min-h-0 !overflow-hidden' },
    footer: { class: '!px-3 !pt-2.5 !pb-3 !border-t !border-gray-200 dark:!border-[#3a3a3a]' },
}));

async function refreshUsage() {
    try {
        const { data } = await window.axios.get('/ai-agent/usage');
        usagePercent.value = data.percentage;
    } catch {
        // Usage is decorative — a failed request must never break the chat.
    }
}

function toggleUsagePopover(event) {
    usagePopover.value?.toggle(event);
    refreshUsage();
}

function toggleOptionsMenu(event) {
    optionsMenu.value?.toggle(event);
}

/** Fetch usage as soon as the drawer opens so the popover is already filled. */
watch(
    () => props.visible,
    (isVisible) => {
        if (isVisible) refreshUsage();
    }
);

/** Keep the conversation pinned to the newest message. */
watch(
    () => messages.value.length,
    async () => {
        await nextTick();
        if (messagesContainer.value) {
            messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
        }
    }
);

async function handleSend() {
    const text = promptText.value.trim();
    if (!text || isThinking.value) return;

    promptText.value = '';

    await sendMessage(text);
}

async function sendQuickPrompt(text) {
    if (isThinking.value) return;

    await sendMessage(text);
}

function startNewChat() {
    showHistoryView.value = false;
    showClearConfirm.value = false;
    createNewChat();
}

// Accesos directos (por ejemplo la barra de Inicio) abren el drawer con un
// prompt listo para enviarse: se consume una sola vez al abrir.
const { pendingPrompt, consumePrompt } = useAiAssistant();

watch(
    () => [props.visible, pendingPrompt.value],
    async ([isVisible, prompt]) => {
        if (!isVisible || !prompt) return;

        const text = consumePrompt();
        if (!text) return;

        showHistoryView.value = false;
        showClearConfirm.value = false;

        if (isThinking.value) return;

        await sendMessage(text);
    }
);

async function openHistoryView() {
    showClearConfirm.value = false;
    await fetchConversations();
    showHistoryView.value = true;
}

function closeHistoryView() {
    showClearConfirm.value = false;
    showHistoryView.value = false;
}

async function openConversation(chat) {
    try {
        await loadConversation(chat.id);
        showHistoryView.value = false;
    } catch {
        // loadConversation already surfaces a toast.
    }
}

async function clearAllHistory() {
    await deleteAllConversations();
    showClearConfirm.value = false;
}

function deleteChat(id) {
    confirm.require({
        message: '¿Eliminar esta conversación? Esta acción no se puede deshacer.',
        header: 'Eliminar conversación',
        icon: 'pi pi-exclamation-triangle',
        rejectLabel: 'Cancelar',
        acceptLabel: 'Eliminar',
        acceptClass: 'p-button-danger',
        accept: async () => {
            await deleteConversation(id);
        },
    });
}

function goToManageSubscription() {
    router.visit(route('subscription.show'));
}

function toggleWriteMode() {
    if (!isWriteMode.value) {
        confirm.require({
            message:
                'El asistente podrá crear, editar y eliminar registros reales en tu sistema. ¿Deseas activar el modo escritura?',
            header: 'Activar modo escritura',
            icon: 'pi pi-exclamation-triangle',
            rejectLabel: 'Cancelar',
            acceptLabel: 'Activar',
            acceptClass: 'p-button-warning',
            accept: () => {
                isWriteMode.value = true;
            },
        });

        return;
    }

    isWriteMode.value = false;
}

/** Regex to match [CONFIRM:action:entity_description] markers. */
const CONFIRM_REGEX = /\[CONFIRM:([a-z_]+):([^\]]+)\]/gi;

/**
 * Handle inline confirmation — sends the confirmation text as a user message
 * so the AI continues the conversation naturally.
 */
async function handleConfirm(msg, confirmed) {
    msg.confirmResolved = true;

    const response = confirmed
        ? `Sí, confirmo la eliminación de ${msg.confirmEntity}.`
        : `No, cancelar la eliminación de ${msg.confirmEntity}.`;

    await sendMessage(response);
}

/** Simple markdown-to-html for links in tool results. */
function renderContent(text) {
    if (!text) return '';

    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(CONFIRM_REGEX, '')
        .replace(/\[([^\]]+)\]\((https?:\/\/[^\)\s]+)\)/g, '<a href="$2" data-chat-link="1">$1</a>')
        .replace(/\n/g, '<br>')
        .replace(
            /(?<!["'=])(https?:\/\/[^\s<>"']+)/g,
            '<a href="$1" target="_blank" class="text-primary-500 underline">$1</a>'
        );
}

/** Handle clicks on chat message links — route same-origin page links through Inertia SPA. */
function onMessagesClick(e) {
    const link = e.target.closest('[data-chat-link]');
    if (!link) return;

    const url = new URL(link.href);
    const isDownload = url.pathname.startsWith('/ai-agent/download');

    if (url.origin === window.location.origin && !isDownload) {
        e.preventDefault();
        router.visit(url.pathname + url.search + url.hash, {
            // Guide links end with #guide-{id}. When the target page is already
            // mounted (same module), the page's onMounted hook does not run again.
            onSuccess: () => {
                if (!url.hash) return;

                window.setTimeout(() => {
                    document
                        .getElementById(url.hash.slice(1))
                        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 200);
            },
        });
    }
    // else: same-origin download or external link — let the browser handle it normally
}

const menuItems = [
    { label: 'Nuevo chat', icon: 'pi pi-plus', command: () => startNewChat() },
    { label: 'Historial', icon: 'pi pi-history', command: () => openHistoryView() },
];

function formatRelativeDate(dateStr) {
    if (!dateStr) return '';

    const date = new Date(dateStr);
    const diffMs = Date.now() - date.getTime();
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);

    if (diffMins < 1) return 'Ahora';
    if (diffMins < 60) return `Hace ${diffMins} min`;
    if (diffHours < 24) return `Hace ${diffHours}h`;
    if (diffDays === 1) return 'Ayer';
    if (diffDays < 7) return `Hace ${diffDays} días`;

    return date.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });
}
</script>

<template>
    <Drawer
        :visible="visible"
        position="right"
        class="!w-full sm:!w-[520px] lg:!w-[600px] xl:!w-[680px]"
        :pt="drawerPt"
        @update:visible="emit('update:visible', $event)"
    >
        <!-- Persistent header: identity, usage, write mode and options -->
        <template #header>
            <div class="flex items-center justify-between w-full gap-2 pr-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <Avatar
                        icon="pi pi-sparkles"
                        size="large"
                        class="!bg-amber-500 !text-white !rounded-xl shrink-0"
                    />
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <h3 class="m-0 text-base font-bold text-gray-900 dark:text-white truncate">
                                Asistente IA
                            </h3>
                            <Tag value="Beta" severity="warn" class="!text-3xs !py-0.5 !px-1.5" />
                        </div>
                        <p class="m-0 text-2xs font-semibold text-gray-500 uppercase tracking-wider">
                            EZYVENTAS AI
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-0.5 shrink-0">
                    <Button
                        icon="pi pi-chart-bar"
                        severity="secondary"
                        text
                        rounded
                        aria-label="Uso este mes"
                        @click="toggleUsagePopover"
                    />

                    <Button
                        :icon="isWriteMode ? 'pi pi-lock-open' : 'pi pi-lock'"
                        :label="isWriteMode ? 'Escritura' : 'Solo lectura'"
                        :severity="isWriteMode ? 'warn' : 'secondary'"
                        :outlined="!isWriteMode"
                        size="small"
                        class="!rounded-full !text-2xs"
                        @click="toggleWriteMode"
                    />

                    <Button
                        icon="pi pi-ellipsis-v"
                        severity="secondary"
                        text
                        rounded
                        aria-label="Más opciones"
                        @click="toggleOptionsMenu"
                    />

                    <Menu ref="optionsMenu" :model="menuItems" :popup="true" />
                </div>
            </div>
        </template>

        <!-- Monthly usage popover -->
        <Popover ref="usagePopover">
            <div class="w-52">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-2xs font-bold uppercase tracking-wider text-gray-500">
                        Uso este mes
                    </span>
                    <Tag :value="`${usagePercent}%`" severity="warn" />
                </div>
                <ProgressBar :value="usagePercent" :showValue="false" style="height: 8px" />
                <p class="m-0 mt-2 text-2xs text-gray-400">
                    Tu capacidad mensual se renueva automáticamente cada mes.
                </p>
            </div>
        </Popover>

        <!-- View A: active conversation -->
        <div v-if="!showHistoryView" class="flex flex-col flex-1 min-h-0">
            <div
                ref="messagesContainer"
                class="flex flex-col flex-1 min-h-0 overflow-y-auto px-4 py-4"
                @click="onMessagesClick"
            >
                <!-- Welcome / empty state -->
                <div
                    v-if="messages.length === 0 && !isThinking"
                    class="my-auto flex flex-col items-center text-center max-w-sm mx-auto w-full"
                >
                    <Avatar
                        icon="pi pi-sparkles"
                        size="xlarge"
                        class="!bg-amber-50 !text-amber-500 !rounded-2xl mb-4"
                    />
                    <h4 class="m-0 text-xl font-bold text-gray-900 dark:text-white">
                        ¡Hola, {{ userName }}!
                    </h4>
                    <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                        ¿En qué puedo ayudarte hoy en tu negocio?
                    </p>

                    <div class="w-full mt-6 space-y-2.5 text-left">
                        <p class="m-0 text-2xs font-bold uppercase tracking-wider text-gray-400">
                            Capacidades del asistente
                        </p>

                        <div
                            class="p-3 rounded-xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-start gap-3"
                        >
                            <Avatar
                                icon="pi pi-search"
                                class="!bg-blue-50 !text-blue-600 !rounded-lg shrink-0"
                            />
                            <div class="min-w-0">
                                <p class="m-0 text-sm font-semibold text-gray-900 dark:text-white">
                                    Consultar información de tu negocio
                                </p>
                                <p class="m-0 text-2xs text-gray-500 dark:text-gray-400">
                                    Ventas del día, inventario, cortes y métricas clave.
                                </p>
                            </div>
                        </div>

                        <div
                            class="p-3 rounded-xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-start gap-3"
                        >
                            <Avatar
                                icon="pi pi-pen-to-square"
                                class="!bg-amber-50 !text-amber-600 !rounded-lg shrink-0"
                            />
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <p class="m-0 text-sm font-semibold text-gray-900 dark:text-white">
                                        Crear y modificar clientes o productos
                                    </p>
                                    <Tag
                                        :value="isWriteMode ? 'Modo escritura' : 'Desactivado'"
                                        :severity="isWriteMode ? 'warn' : 'secondary'"
                                        class="!text-3xs"
                                    />
                                </div>
                                <p class="m-0 text-2xs text-gray-500 dark:text-gray-400">
                                    Registra artículos, actualiza precios y gestiona clientes.
                                </p>
                            </div>
                        </div>

                        <div
                            class="p-3 rounded-xl bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-start gap-3"
                        >
                            <Avatar
                                icon="pi pi-question-circle"
                                class="!bg-emerald-50 !text-emerald-600 !rounded-lg shrink-0"
                            />
                            <div class="min-w-0">
                                <p class="m-0 text-sm font-semibold text-gray-900 dark:text-white">
                                    Enviar sugerencias y reportar problemas
                                </p>
                                <p class="m-0 text-2xs text-gray-500 dark:text-gray-400">
                                    Comunícate directo con soporte técnico desde el chat.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>


                <!-- Conversation -->
                <div v-else class="space-y-4 pb-2">
                    <template v-for="(msg, i) in messages" :key="i">
                        <!-- User message -->
                        <div v-if="msg.role === 'user'" class="flex justify-end">
                            <div
                                class="max-w-[82%] rounded-2xl rounded-br-sm bg-gray-900 dark:bg-[#2a2a2a] text-white px-4 py-2.5 text-sm"
                            >
                                {{ msg.content }}
                            </div>
                        </div>

                        <!-- Module inactive notice -->
                        <div
                            v-if="msg.role === 'assistant' && msg.moduleInactive && msg.visible"
                            class="flex items-start gap-2.5"
                        >
                            <Avatar
                                icon="pi pi-sparkles"
                                class="!bg-amber-500 !text-white !rounded-lg shrink-0"
                            />
                            <div
                                class="max-w-[85%] rounded-2xl rounded-bl-sm bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 px-4 py-3"
                            >
                                <p class="m-0 mb-1 text-sm font-semibold text-amber-800 dark:text-amber-300">
                                    Módulo no disponible
                                </p>
                                <p class="m-0 mb-3 text-sm text-amber-700 dark:text-amber-400">
                                    El módulo de Asistente IA no está activo en tu plan actual. Actívalo desde tu
                                    suscripción.
                                </p>
                                <Button
                                    label="Gestionar suscripción"
                                    size="small"
                                    class="!rounded-full !text-2xs !font-bold"
                                    @click="goToManageSubscription"
                                />
                            </div>
                        </div>

                        <!-- Monthly limit notice -->
                        <div
                            v-if="msg.role === 'assistant' && msg.limitExceeded && msg.visible"
                            class="flex items-start gap-2.5"
                        >
                            <Avatar
                                icon="pi pi-sparkles"
                                class="!bg-amber-500 !text-white !rounded-lg shrink-0"
                            />
                            <div
                                class="max-w-[85%] rounded-2xl rounded-bl-sm bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 px-4 py-3"
                            >
                                <p class="m-0 mb-1 text-sm font-semibold text-amber-800 dark:text-amber-300">
                                    Límite mensual alcanzado
                                </p>
                                <p class="m-0 text-sm text-amber-700 dark:text-amber-400">
                                    Tu suscripción alcanzó el límite de uso mensual del asistente. Si necesitas
                                    aumentar el límite, contacta a soporte.
                                </p>
                                <a
                                    v-if="supportWhatsAppUrl"
                                    :href="supportWhatsAppUrl"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-1.5 mt-3 text-xs font-bold text-green-600 dark:text-green-400 hover:underline"
                                >
                                    <i class="pi pi-whatsapp !text-sm"></i>
                                    Contactar por WhatsApp
                                </a>
                            </div>
                        </div>


                        <!-- Assistant message -->
                        <Transition name="fade-in">
                            <div
                                v-if="msg.role === 'assistant' && msg.visible"
                                class="flex items-start gap-2.5"
                            >
                                <Avatar
                                    icon="pi pi-sparkles"
                                    class="!bg-amber-500 !text-white !rounded-lg shrink-0"
                                />
                                <div
                                    class="max-w-[85%] rounded-2xl rounded-bl-sm bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] text-gray-700 dark:text-gray-300 px-4 py-3 text-sm"
                                >
                                    <!-- eslint-disable-next-line vue/no-v-html -->
                                    <div class="chat-content prose prose-sm max-w-none" v-html="renderContent(msg.content)" />

                                    <!-- Inline confirmation -->
                                    <div
                                        v-if="msg.confirmAction && !msg.confirmResolved && !isThinking"
                                        class="flex items-center gap-2 flex-wrap mt-3 pt-3 border-t border-gray-200 dark:border-[#3a3a3a]"
                                    >
                                        <span class="text-2xs text-gray-500 dark:text-gray-400">
                                            ¿Confirmas la acción?
                                        </span>
                                        <Button
                                            label="Sí, confirmar"
                                            size="small"
                                            severity="danger"
                                            class="!rounded-full !text-2xs !font-bold"
                                            :disabled="isThinking"
                                            @click="handleConfirm(msg, true)"
                                        />
                                        <Button
                                            label="No, cancelar"
                                            size="small"
                                            severity="secondary"
                                            text
                                            class="!rounded-full !text-2xs !font-bold"
                                            :disabled="isThinking"
                                            @click="handleConfirm(msg, false)"
                                        />
                                    </div>
                                </div>
                            </div>
                        </Transition>
                    </template>

                    <!-- Thinking indicator -->
                    <div v-if="isThinking" class="flex items-start gap-2.5">
                        <Avatar
                            icon="pi pi-sparkles"
                            class="!bg-amber-500 !text-white !rounded-lg shrink-0"
                        />
                        <div
                            class="rounded-2xl rounded-bl-sm bg-gray-50 dark:bg-[#1a1a1a] border border-gray-200 dark:border-[#3a3a3a] flex items-center gap-2 px-4 py-3"
                        >
                            <ProgressSpinner
                                style="width: 16px; height: 16px"
                                strokeWidth="6"
                                animationDuration="0.8s"
                            />
                            <span class="text-xs text-gray-500 dark:text-gray-400">Pensando...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- View B: conversation history -->
        <div v-else class="flex flex-col flex-1 min-h-0 px-4 py-3">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-gray-200 dark:border-[#3a3a3a]">
                <div class="flex items-center gap-2 min-w-0">
                    <Button
                        icon="pi pi-arrow-left"
                        severity="secondary"
                        text
                        rounded
                        aria-label="Volver al chat"
                        @click="closeHistoryView"
                    />
                    <div class="min-w-0">
                        <p class="m-0 text-sm font-bold text-gray-900 dark:text-white">
                            Historial de chats
                        </p>
                        <p class="m-0 text-2xs text-gray-400">
                            {{ history.length }}
                            {{ history.length === 1 ? 'conversación guardada' : 'conversaciones guardadas' }}
                        </p>
                    </div>
                </div>

                <Button
                    v-if="history.length > 0"
                    label="Vaciar"
                    icon="pi pi-trash"
                    severity="danger"
                    text
                    size="small"
                    class="!rounded-full !text-2xs"
                    @click="showClearConfirm = true"
                />
            </div>

            <Message v-if="showClearConfirm" severity="error" :closable="false" class="my-2">
                <div class="flex flex-col gap-2">
                    <span class="text-sm">¿Eliminar todas las conversaciones?</span>
                    <div class="flex items-center gap-2">
                        <Button
                            label="Cancelar"
                            severity="secondary"
                            text
                            size="small"
                            class="!rounded-full !text-2xs"
                            @click="showClearConfirm = false"
                        />
                        <Button
                            label="Sí, borrar"
                            severity="danger"
                            size="small"
                            class="!rounded-full !text-2xs"
                            @click="clearAllHistory"
                        />
                    </div>
                </div>
            </Message>

            <IconField class="my-3">
                <InputIcon class="pi pi-search" />
                <InputText
                    v-model="historySearch"
                    placeholder="Buscar en conversaciones anteriores..."
                    size="small"
                    class="w-full"
                />
            </IconField>

            <div class="flex-1 overflow-y-auto space-y-2">
                <div
                    v-if="filteredHistory.length === 0"
                    class="flex flex-col items-center justify-center h-full text-center py-8"
                >
                    <i class="pi pi-inbox !text-3xl !text-gray-400" />
                    <p class="m-0 mt-2 text-sm text-gray-500 dark:text-gray-400">
                        {{ history.length === 0 ? 'Aún no tienes conversaciones guardadas.' : 'Sin resultados para tu búsqueda.' }}
                    </p>
                </div>

                <div
                    v-for="chat in filteredHistory"
                    :key="chat.id"
                    class="p-3 rounded-xl bg-white dark:bg-[#1a1a1a] hover:bg-amber-50/40 dark:hover:bg-[#232323] border border-gray-200 dark:border-[#3a3a3a] flex items-center justify-between gap-3 cursor-pointer transition-colors"
                    @click="openConversation(chat)"
                >
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <Avatar
                            icon="pi pi-comments"
                            class="!bg-gray-100 !text-gray-600 !rounded-xl shrink-0"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="m-0 text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">
                                {{ chat.title || 'Sin título' }}
                            </p>
                            <p class="m-0 mt-0.5 flex items-center gap-1 text-2xs text-gray-400">
                                <i class="pi pi-calendar !text-3xs"></i>
                                {{ formatRelativeDate(chat.created_at) }}
                            </p>
                        </div>
                    </div>

                    <Button
                        icon="pi pi-trash"
                        severity="danger"
                        text
                        rounded
                        size="small"
                        aria-label="Eliminar chat"
                        @click.stop="deleteChat(chat.id)"
                    />
                </div>
            </div>

            <Button
                label="Iniciar nueva conversación"
                icon="pi pi-plus"
                severity="warn"
                class="w-full mt-3 !rounded-full"
                @click="startNewChat"
            />
        </div>


        <!-- Footer only exists in the chat view (no input while browsing history) -->
        <template v-if="!showHistoryView" #footer>
            <div class="flex items-center gap-2 overflow-x-auto pb-2.5">
                <Chip
                    label="Revisar mi negocio"
                    icon="pi pi-search"
                    class="cursor-pointer shrink-0 !text-xs"
                    @click="sendQuickPrompt('Revisar mi negocio')"
                />
                <Chip
                    label="Ventas de hoy"
                    icon="pi pi-chart-line"
                    class="cursor-pointer shrink-0 !text-xs"
                    @click="sendQuickPrompt('¿Cuánto he vendido hoy?')"
                />
                <Chip
                    label="Qué debo surtir"
                    icon="pi pi-shopping-cart"
                    class="cursor-pointer shrink-0 !text-xs"
                    @click="sendQuickPrompt('¿Qué productos debo surtir? Dime qué está por agotarse o ya se agotó, cuánto vendería si lo repongo y en qué orden conviene comprar.')"
                />
                <Chip
                    label="Qué me hace perder dinero"
                    icon="pi pi-money-bill"
                    class="cursor-pointer shrink-0 !text-xs"
                    @click="sendQuickPrompt('¿Qué me está haciendo perder dinero? Analiza mis ventas, los productos caros con baja rotación que tengo detenidos en inventario, la deuda de mis clientes y mis gastos, y dime las 3 acciones más urgentes.')"
                />
                <Chip
                    label="Nuevo producto"
                    icon="pi pi-plus-circle"
                    class="cursor-pointer shrink-0 !text-xs"
                    @click="sendQuickPrompt('Crear un nuevo producto')"
                />
            </div>

            <div class="flex items-end gap-2">
                <Textarea
                    v-model="promptText"
                    placeholder="Escribe tu mensaje..."
                    rows="1"
                    autoResize
                    class="w-full min-w-0 !text-sm !max-h-28"
                    :disabled="isThinking"
                    :pt="{ root: { style: 'resize: none;' } }"
                    @keydown.enter.exact.prevent="handleSend"
                />
                <Button
                    icon="pi pi-send"
                    severity="warn"
                    :disabled="!promptText.trim() || isThinking"
                    :loading="isThinking"
                    aria-label="Enviar mensaje"
                    class="shrink-0 !rounded-full"
                    @click="handleSend"
                />
            </div>

            <p class="m-0 mt-2 text-2xs text-gray-400 text-center">
                El asistente puede cometer errores. Verifica la información importante.
            </p>
        </template>
    </Drawer>
</template>

<style scoped>
.fade-in-enter-active {
    transition: opacity 0.35s ease, transform 0.35s ease;
}
.fade-in-enter-from {
    opacity: 0;
    transform: translateY(8px);
}

.chat-content :deep(a) {
    text-decoration: underline;
}
.chat-content :deep(strong) {
    font-weight: 600;
}
</style>

