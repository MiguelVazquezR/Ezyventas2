<script setup>
import { computed, ref } from 'vue';
import { useForm, router, usePage } from '@inertiajs/vue3';
import CloseSessionAuditTable from './CashRegister/CloseSessionAuditTable.vue';

const props = defineProps({
    visible: Boolean,
    session: Object,
});

const emit = defineEmits(['update:visible']);
const page = usePage();

// --- STATE MANAGEMENT ---
const view = ref('initial'); // 'initial', 'confirmClose', 'finalClose'

// --- COMPUTED PROPERTIES ---
const isLastUser = computed(() => props.session?.users?.length <= 1);

const currentUser = computed(() => page.props.auth.user);

const otherUsers = computed(() => {
    if (!props.session?.users) return [];
    return props.session.users.filter(user => user.id !== currentUser.value.id);
});

/**
 * Every cashier connected to the shift, with the one running the register
 * flagged: the warning screen has to name who is about to be disconnected.
 */
const sessionUsers = computed(() => (props.session?.users ?? []).map(user => ({
    id: user.id,
    name: user.name,
    isCurrent: user.id === currentUser.value.id,
})));

/** Shift header of the closing screen: terminal, session and opening time. */
const shiftOpenedAt = computed(() => {
    if (!props.session?.opened_at) return null;

    return new Date(props.session.opened_at).toLocaleString('es-MX', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
});

// --- FORM for Final Close ---
const form = useForm({
    closing_cash_balance: null,
    notes: '',
});

// --- ACTIONS ---
const closeModal = () => {
    emit('update:visible', false);
    // Se espera a que la transición del modal termine antes de resetear, para evitar parpadeos.
    setTimeout(() => {
        form.reset();
        form.clearErrors();
        view.value = 'initial';
    }, 300);
};

const leaveSession = () => {
    router.post(route('cash-register-sessions.leave', props.session.id), {}, {
        onSuccess: () => closeModal(),
        preserveScroll: true,
    });
};

const submitFinalClose = () => {
    form.put(route('cash-register-sessions.update', props.session.id), {
        onSuccess: () => closeModal(),
        preserveScroll: true,
    });
};
</script>

<template>
    <Dialog :visible="visible" @update:visible="closeModal" modal header="Cierre de caja"
        class="w-full max-w-3xl"
        :breakpoints="{ '1199px': '80vw', '575px': '95vw' }"
        :pt="{
            root: { class: 'overflow-hidden' },
            header: { class: 'px-6 md:px-8 py-5 md:py-6' },
            title: { class: 'text-xl md:text-2xl font-light tracking-tight m-0' },
            content: { class: 'px-6 md:px-8 py-6 max-h-[72vh] overflow-y-auto overscroll-contain' },
            footer: { class: 'px-6 md:px-8 py-4 md:py-5' }
        }">
        <div v-if="session">

            <!-- VISTA 1: Elección para Múltiples Usuarios -->
            <div v-if="!isLastUser && view === 'initial'" class="flex flex-col items-center">
                <div class="w-16 h-16 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-500 flex items-center justify-center mb-6 border border-blue-100 dark:border-blue-900/50 shadow-sm">
                    <i class="pi pi-users !text-2xl"></i>
                </div>
                <h3 class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0 mb-3">Conexiones múltiples activas</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400 mb-8 max-w-md text-center leading-relaxed m-0">
                    Además de ti, <strong>{{ otherUsers.map(u => u.name).join(', ') }}</strong> está(n) conectado(s) a esta sesión. Elige una acción:
                </p>

                <div class="w-full space-y-4 max-w-lg">
                     <button @click="view = 'confirmClose'"
                        class="w-full text-left p-5 rounded-3xl border-2 border-red-500 bg-red-50 dark:bg-red-900/10 hover:bg-red-100 dark:hover:bg-red-900/20 transition-all duration-300 flex items-start gap-5 group">
                        <div class="w-10 h-10 rounded-full bg-red-500 text-white flex items-center justify-center flex-shrink-0 group-hover:scale-110 transition-transform">
                            <i class="pi pi-power-off !text-sm"></i>
                        </div>
                        <div>
                            <span class="block text-lg font-bold text-red-700 dark:text-red-400 mb-1">Corte total de caja</span>
                            <span class="block text-xs text-red-600 dark:text-red-300/80 font-medium leading-relaxed">Requiere conteo físico. Desconectará automáticamente a todos los usuarios.</span>
                        </div>
                    </button>

                    <button @click="leaveSession"
                        class="w-full text-left p-5 rounded-3xl border-2 border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#1a1a1a] hover:border-blue-500 hover:bg-blue-50 dark:hover:bg-blue-900/10 transition-all duration-300 flex items-start gap-5 group">
                         <div class="w-10 h-10 rounded-full bg-gray-100 dark:bg-[#2a2a2a] text-gray-500 group-hover:bg-blue-500 group-hover:text-white flex items-center justify-center flex-shrink-0 transition-colors">
                            <i class="pi pi-sign-out !text-sm"></i>
                        </div>
                        <div>
                            <span class="block text-lg font-bold text-gray-900 dark:text-white mb-1 group-hover:text-blue-600 dark:group-hover:text-blue-400 transition-colors">Desconexión personal</span>
                            <span class="block text-xs text-gray-500 dark:text-gray-400 leading-relaxed">La caja seguirá operando. Podrás iniciar sesión en otro equipo si lo deseas.</span>
                        </div>
                    </button>
                </div>
            </div>

            <!-- VISTA 2: Confirmación antes del corte final -->
             <div v-if="!isLastUser && view === 'confirmClose'" class="flex flex-col items-center py-4">
                 <div class="w-16 h-16 rounded-full bg-red-50 dark:bg-red-900/30 text-red-500 flex items-center justify-center mb-6 border border-red-100 dark:border-red-900/50 shadow-sm animate-pulse">
                     <i class="pi pi-exclamation-triangle !text-2xl"></i>
                 </div>
                 <h3 class="text-2xl font-light tracking-tight text-gray-900 dark:text-white m-0 mb-3 text-center">Advertencia de sistema</h3>
                 <p class="text-sm text-gray-600 dark:text-gray-400 mb-6 max-w-md text-center leading-relaxed m-0">
                    Estás a punto de iniciar el cierre definitivo. Esta acción cerrará los cobros y <strong>expulsará de la sesión</strong> a los siguientes usuarios:
                 </p>

                 <!-- Cajeros conectados que perderán la sesión al confirmar el corte -->
                 <div class="w-full max-w-sm rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-white dark:bg-[#1a1a1a] p-3 mb-8">
                     <span class="block text-2xs uppercase tracking-widest font-bold text-gray-500 m-0 mb-2 px-1">
                         Conectados ahora ({{ sessionUsers.length }})
                     </span>
                     <ul class="m-0 p-0 list-none space-y-1">
                         <li v-for="user in sessionUsers" :key="user.id"
                             class="flex items-center gap-3 px-1 py-1.5">
                             <div class="w-8 h-8 rounded-full flex items-center justify-center shrink-0"
                                 :class="user.isCurrent ? 'bg-red-50 text-red-500 dark:bg-red-900/25 dark:text-red-400' : 'bg-gray-100 text-gray-500 dark:bg-[#2a2a2a] dark:text-gray-400'">
                                 <i class="pi pi-user !text-2xs"></i>
                             </div>
                             <span class="flex-grow min-w-0 truncate text-sm text-gray-900 dark:text-white">{{ user.name }}</span>
                             <span v-if="user.isCurrent"
                                 class="shrink-0 rounded-full bg-red-50 px-2 py-0.5 text-2xs font-bold uppercase tracking-widest text-red-600 dark:bg-red-900/25 dark:text-red-400">
                                 Tú
                             </span>
                         </li>
                     </ul>
                 </div>

                 <div class="flex w-full max-w-sm gap-3">
                     <Button label="Atrás" icon="pi pi-arrow-left" @click="view = 'initial'" severity="secondary" text class="flex-1 !uppercase !tracking-widest !text-xs !font-bold" />
                     <Button label="Proceder al corte" @click="view = 'finalClose'" severity="danger" class="flex-1 !uppercase !tracking-widest !text-xs !font-bold" />
                 </div>
             </div>


            <!-- VISTA 3: El corte de caja final -->
            <div v-if="isLastUser || view === 'finalClose'" class="space-y-5">

                <!-- Encabezado del turno -->
                <div class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-2xl border border-gray-200 dark:border-[#3a3a3a] bg-gray-50 dark:bg-[#1a1a1a] px-4 py-3">
                    <div class="flex items-center gap-2">
                        <i class="pi pi-desktop !text-xs text-gray-400"></i>
                        <span class="text-sm font-medium text-gray-900 dark:text-white m-0">
                            {{ session.cash_register?.name || 'Caja' }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Turno</span>
                        <span class="text-sm text-gray-900 dark:text-white m-0">#{{ session.id }}</span>
                    </div>
                    <div v-if="shiftOpenedAt" class="flex items-center gap-2">
                        <span class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">Apertura</span>
                        <span class="text-sm text-gray-900 dark:text-white m-0">{{ shiftOpenedAt }}</span>
                    </div>
                </div>

                <!-- Arqueo: sólo el efectivo se cuenta -->
                <CloseSessionAuditTable v-model="form.closing_cash_balance" :session="session"
                    :disabled="form.processing" />

                <Message v-if="form.errors.closing_cash_balance" severity="error" variant="simple" size="small">
                    {{ form.errors.closing_cash_balance }}
                </Message>

                <div>
                    <label for="closing-notes"
                        class="block text-2xs uppercase tracking-widest font-bold text-gray-500 mb-2">
                        Comentarios (opcional)
                    </label>
                    <Textarea id="closing-notes" v-model="form.notes" rows="2"
                        class="w-full transition-colors resize-none !py-3"
                        placeholder="Registra comentarios de este corte" />
                </div>
            </div>
        </div>

        <template #footer v-if="view !== 'confirmClose'">
            <div v-if="!isLastUser && view === 'initial'" class="flex justify-end w-full">
                <Button label="Cancelar" text severity="secondary" @click="closeModal"
                    class="!uppercase !tracking-widest !text-xs !font-bold" />
            </div>

            <div v-else class="flex items-center justify-between gap-3 w-full">
                <Button v-if="!isLastUser" label="Regresar" severity="secondary" outlined
                    :disabled="form.processing" @click="view = 'confirmClose'" class="!rounded-full" />
                <Button v-else label="Cancelar" text severity="secondary"
                    :disabled="form.processing" @click="closeModal"
                    class="!uppercase !tracking-widest !text-xs !font-bold" />

                <Button label="Cerrar turno" icon="pi pi-lock" :loading="form.processing"
                    @click="submitFinalClose" class="!rounded-full px-8 !py-3" />
            </div>
        </template>
    </Dialog>
</template>

