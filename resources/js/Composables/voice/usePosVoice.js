/**
 * Voice product entry of the Point of Sale.
 *
 * Owns the whole flow of one dictation, from the microphone to the cart:
 *
 *   mic → speech (es-MX) → parser → `POST /pos/voice/resolve` → review panel
 *       → `onAdd` (the same cart add the product cards use)
 *
 * The parser splits the dictation into lines and the server decides which
 * product each line means; the panel then asks the cashier to confirm the
 * automatic lines and to pick between the options of an ambiguous one. Nothing
 * is added to the cart until the cashier confirms.
 */
import { computed, ref } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import { parseVoiceCommandList } from '@/Support/voice/parseVoiceCommand.js';
import { voiceErrorMessage } from '@/Support/voice/voiceSpeechErrors.js';
import {
    buildVoiceReviewRows,
    confirmVoiceRows,
    dismissVoiceRow,
    isVoiceReviewComplete,
    reopenVoiceRow,
    resolveVoiceRow,
} from '@/Support/voice/voiceReview.js';
import { useSpeechRecognition } from './useSpeechRecognition.js';

/** Spanish sentences the panel shows when the dictation produces nothing. */
const NO_LINES_MESSAGE = 'No se entendió ningún producto. Intenta de nuevo con el nombre y la cantidad.';
const UNSUPPORTED_MESSAGE = 'Este navegador no permite dictar por voz. Usa Chrome o Edge en una computadora o en Android.';
const REQUEST_FAILED_MESSAGE = 'No se pudo interpretar el dictado. Revisa tu conexión e intenta de nuevo.';

export function usePosVoice({ enabled, onAdd, onVariant } = {}) {
    const toast = useToast();

    const isPanelVisible = ref(false);
    const transcript = ref('');
    const rows = ref([]);
    const isResolving = ref(false);
    const errorMessage = ref('');
    const isSavingPreference = ref(false);

    const isEnabled = computed(() => Boolean(enabled?.()));

    const {
        isSupported,
        isListening,
        interim,
        start: startRecognition,
        stop: stopRecognition,
        abort: abortRecognition,
    } = useSpeechRecognition({
        onResult: (text) => {
            transcript.value = text;
            void resolve(text);
        },
        onError: (code) => {
            errorMessage.value = voiceErrorMessage(code);
        },
    });

    /** State the microphone button of the search bar renders. */
    const buttonState = computed(() => {
        if (!isEnabled.value) {
            return 'off';
        }

        if (isListening.value) {
            return 'listening';
        }

        return isResolving.value ? 'resolving' : 'idle';
    });

    /**
     * Sends the parsed lines to the deterministic matcher. The answer carries
     * the POS payload of every candidate, so confirming needs no second request.
     */
    const resolve = async (text) => {
        const lines = parseVoiceCommandList(text);

        if (lines.length === 0) {
            errorMessage.value = NO_LINES_MESSAGE;

            return;
        }

        errorMessage.value = '';
        isResolving.value = true;

        try {
            const { data } = await axios.post(route('pos.voice.resolve'), { lines });
            rows.value = buildVoiceReviewRows(data?.results);
        } catch (error) {
            // A disabled business keeps the terminal honest: the flag the page
            // loaded with may already be stale.
            if (error?.response?.status === 403) {
                errorMessage.value = error.response.data?.message || REQUEST_FAILED_MESSAGE;
                router.reload({ only: ['voice'] });

                return;
            }

            errorMessage.value = error?.response?.data?.message || REQUEST_FAILED_MESSAGE;
        } finally {
            isResolving.value = false;
        }
    };

    /** Opens the panel and starts listening. Also used by the shortcut. */
    const start = () => {
        isPanelVisible.value = true;
        transcript.value = '';
        rows.value = [];
        errorMessage.value = '';

        if (!isEnabled.value) {
            return;
        }

        if (!isSupported) {
            errorMessage.value = UNSUPPORTED_MESSAGE;

            return;
        }

        startRecognition();
    };

    /** Microphone button and shortcut: dictate, or stop the running dictation. */
    const toggle = () => {
        if (isListening.value) {
            stopRecognition();

            return;
        }

        // While the review panel is open the microphone stays off: the cashier
        // decides there (confirm, pick an option or dictate again), so a second
        // press never throws away a review that is already on screen.
        if (isPanelVisible.value && rows.value.length > 0) {
            return;
        }

        start();
    };

    /** Ends the dictation keeping what was heard: the recognizer resolves it. */
    const stop = () => {
        stopRecognition();
    };

    /** Throws the whole dictation away and closes the panel. */
    const close = () => {
        abortRecognition();
        isPanelVisible.value = false;
        transcript.value = '';
        rows.value = [];
        errorMessage.value = '';
    };

    /** The review is done when every row is either added or discarded. */
    const closeIfComplete = () => {
        if (isVoiceReviewComplete(rows.value)) {
            isPanelVisible.value = false;
        }
    };

    /** Picks one of the offered options for an ambiguous line. */
    const choose = (row, product) => {
        rows.value = resolveVoiceRow(rows.value, row.key, product);
    };

    /** Sends a picked line back to the options, to choose a different product. */
    const reopen = (row) => {
        rows.value = reopenVoiceRow(rows.value, row.key);
    };

    /** Discards a line the cashier does not want to add. */
    const dismiss = (row) => {
        rows.value = dismissVoiceRow(rows.value, row.key);
        closeIfComplete();
    };

    /**
     * Products sold by variants cannot be added as they are: the POS opens the
     * product sheet (the same modal the catalog uses) and the row leaves the
     * panel, since the cashier completes it there.
     */
    const chooseVariant = (row) => {
        if (!row?.product) {
            return;
        }

        onVariant?.({ product: row.product, quantity: row.cantidad });
        rows.value = dismissVoiceRow(rows.value, row.key);
        closeIfComplete();
    };

    /** Adds every ready line to the cart, through the POS cart add. */
    const confirm = () => {
        const { rows: nextRows, payloads } = confirmVoiceRows(rows.value);

        rows.value = nextRows;
        payloads.forEach((payload) => onAdd?.(payload));
        closeIfComplete();
    };

    /** Goes back to the microphone from the review panel. */
    const retry = () => {
        start();
    };

    /**
     * Turns the dictation on/off for the business. The page reloads the single
     * `voice` prop so the terminal always works with the flag the server holds.
     */
    const setEnabled = async (value) => {
        if (isSavingPreference.value) {
            return;
        }

        isSavingPreference.value = true;

        try {
            await axios.put(route('pos.voice.preferences.update'), { voice_enabled: Boolean(value) });

            toast.add({
                severity: 'success',
                summary: value ? 'Dictado por voz activado' : 'Dictado por voz desactivado',
                detail: value
                    ? 'Toca el micrófono de la búsqueda y dicta los productos.'
                    : 'El micrófono ya no dictará productos.',
                life: 3000,
            });

            if (value) {
                isPanelVisible.value = false;
            }

            router.reload({ only: ['voice'] });
        } catch (error) {
            toast.add({
                severity: 'error',
                summary: 'No se pudo guardar la preferencia',
                detail: error?.response?.data?.message || 'Intenta de nuevo en unos segundos.',
                life: 4000,
            });
        } finally {
            isSavingPreference.value = false;
        }
    };

    return {
        // State
        isPanelVisible,
        isSupported,
        isListening,
        isResolving,
        isSavingPreference,
        interim,
        transcript,
        rows,
        errorMessage,
        buttonState,
        // Actions
        start,
        toggle,
        stop,
        retry,
        close,
        choose,
        reopen,
        chooseVariant,
        dismiss,
        confirm,
        setEnabled,
    };
}
