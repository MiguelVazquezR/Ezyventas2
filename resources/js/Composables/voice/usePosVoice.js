/**
 * Voice product entry of the Point of Sale.
 *
 * Owns a whole dictation session, from the microphone to the cart:
 *
 *   mic → speech (es-MX) → parser → `POST /pos/voice/resolve` → list
 *       → `onAdd` (the same cart add the product cards use)
 *
 * The session listens in a loop: every time the cashier goes silent the
 * recognizer resolves what it heard, prepends the lines to the list and opens
 * the microphone again, so a whole sale can be dicted without touching the
 * screen. A line the matcher is sure about lands in the list ready to add; an
 * ambiguous one, or a product sold in combinations, waits for the cashier to
 * pick an option or a variant in the row itself. The dictation names the product
 * only: every row is born with a quantity of one and `setQuantity` is the way
 * the cashier changes it. Nothing reaches the cart until the single `confirm`,
 * which sends every ready line in one pass.
 *
 * The dictation is always available: it has no business preference and no
 * switch, it is one more tool of the terminal.
 */
import { computed, onBeforeUnmount, ref } from 'vue';
import axios from 'axios';
import { parseVoiceCommandList } from '@/Support/voice/parseVoiceCommand.js';
import { isFatalVoiceError, voiceErrorMessage } from '@/Support/voice/voiceSpeechErrors.js';
import {
    appendVoiceRows,
    buildVoiceReviewRows,
    confirmVoiceRows,
    dismissVoiceRow,
    openVoiceRows,
    reopenVoiceRow,
    resolveVoiceRow,
    setVoiceRowQuantity,
} from '@/Support/voice/voiceReview.js';
import { useSpeechRecognition } from './useSpeechRecognition.js';

/** Spanish sentences the panel shows when the dictation produces nothing. */
const NO_LINES_MESSAGE = 'No se entendió ningún producto. Intenta de nuevo diciendo solo el nombre.';
const UNSUPPORTED_MESSAGE = 'Este navegador no permite dictar por voz. Usa Chrome o Edge en una computadora o en Android.';
const REQUEST_FAILED_MESSAGE = 'No se pudo interpretar el dictado. Revisa tu conexión e intenta de nuevo.';

/**
 * Pause before reopening the microphone. The browser needs the previous
 * recognition to be fully closed and the gap keeps the cashier from losing the
 * first word of the next dictation.
 */
const RESTART_DELAY = 250;

export function usePosVoice({ onAdd } = {}) {
    const isPanelVisible = ref(false);
    /** Whether the cashier wants the microphone open (the session intent). */
    const isSessionActive = ref(false);
    const transcript = ref('');
    const rows = ref([]);
    const errorMessage = ref('');

    /** Requests of the matcher still on the air (a dictation may overlap another). */
    const resolvingCount = ref(0);
    const isResolving = computed(() => resolvingCount.value > 0);

    /** Timer of the reopen of the microphone between two utterances. */
    let restartTimer = null;

    /**
     * Identifies the session on screen. A response of a session that was already
     * closed is dropped instead of resurrecting rows nobody asked for.
     */
    let sessionSequence = 0;

    const clearRestart = () => {
        if (restartTimer !== null) {
            clearTimeout(restartTimer);
            restartTimer = null;
        }
    };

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

            // A microphone that cannot open will not open on the next attempt
            // either: the session stops instead of retrying in a loop.
            if (isFatalVoiceError(code)) {
                isSessionActive.value = false;
            }
        },
        onEnd: () => {
            // Silence closes the utterance of the browser, not the session: the
            // microphone reopens so the cashier keeps dictating.
            if (isSessionActive.value) {
                scheduleRestart();
            }
        },
    });

    /** State the microphone button of the search bar renders. */
    const buttonState = computed(() => {
        if (isListening.value) {
            return 'listening';
        }

        return isResolving.value ? 'resolving' : 'idle';
    });

    /**
     * Reopens the microphone of the session after the browser closed it. Every
     * guard is checked again when the timer fires, so a session paused meanwhile
     * is never resurrected.
     */
    const scheduleRestart = () => {
        clearRestart();

        restartTimer = setTimeout(() => {
            restartTimer = null;

            if (!isSessionActive.value || isListening.value) {
                return;
            }

            startRecognition();
        }, RESTART_DELAY);
    };

    /**
     * Sends the parsed lines to the deterministic matcher and appends the answer
     * to the list of the session. The answer carries the POS payload of every
     * candidate, so confirming needs no second request.
     */
    const resolve = async (text) => {
        const lines = parseVoiceCommandList(text);

        if (lines.length === 0) {
            errorMessage.value = NO_LINES_MESSAGE;

            return;
        }

        const session = sessionSequence;

        errorMessage.value = '';
        resolvingCount.value += 1;

        try {
            const { data } = await axios.post(route('pos.voice.resolve'), { lines });

            if (session === sessionSequence) {
                rows.value = appendVoiceRows(rows.value, buildVoiceReviewRows(data?.results));
            }
        } catch (error) {
            if (session === sessionSequence) {
                errorMessage.value = error?.response?.data?.message || REQUEST_FAILED_MESSAGE;
            }
        } finally {
            if (session === sessionSequence) {
                resolvingCount.value = Math.max(0, resolvingCount.value - 1);
            }
        }
    };

    /** Empties the list and the messages of the previous session. */
    const resetDictation = () => {
        sessionSequence += 1;
        resolvingCount.value = 0;
        transcript.value = '';
        rows.value = [];
        errorMessage.value = '';
    };

    /** Opens the microphone and keeps it open: the intent of the session. */
    const resume = () => {
        isPanelVisible.value = true;

        if (!isSupported) {
            isSessionActive.value = false;
            errorMessage.value = UNSUPPORTED_MESSAGE;

            return;
        }

        isSessionActive.value = true;

        if (!isListening.value) {
            startRecognition();
        }
    };

    /** Starts a dictation from scratch (microphone button or shortcut). */
    const open = () => {
        clearRestart();
        abortRecognition();
        resetDictation();
        resume();
    };

    /** Closes the microphone keeping the list, so the session can go on later. */
    const pause = () => {
        isSessionActive.value = false;
        clearRestart();
        stopRecognition();
    };

    /** Ends the session: nothing is left on the microphone or on the screen. */
    const close = () => {
        isSessionActive.value = false;
        clearRestart();
        abortRecognition();
        isPanelVisible.value = false;
        resetDictation();
    };

    /**
     * Microphone button and shortcut: start dictating, pause the microphone, or
     * resume it without losing the list that is already on screen.
     */
    const toggle = () => {
        if (!isPanelVisible.value) {
            open();

            return;
        }

        if (isSessionActive.value) {
            pause();

            return;
        }

        resume();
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
    };

    /**
     * Sets how much of the row is sold. The dictation never brings an amount, so
     * this is the only place the quantity comes from: the row itself.
     */
    const setQuantity = (row, quantity) => {
        rows.value = setVoiceRowQuantity(rows.value, row.key, quantity);
    };

    /**
     * Picks the variant of a product sold in combinations. The row stays in the
     * list carrying the combination, exactly like a picked option, so the single
     * confirm sends it to the cart: the panel never jumps to another modal.
     */
    const chooseVariant = (row, variant) => {
        if (!row?.product) {
            return;
        }

        rows.value = resolveVoiceRow(rows.value, row.key, row.product, variant ?? null);
    };

    /**
     * Sends every ready line (automatic matches and picked options) to the cart
     * in one pass. A line still waiting for a decision keeps the session open,
     * so the cashier can fix it or dictate it again; with nothing left to decide
     * the whole list is in the cart and the session ends.
     */
    const confirm = () => {
        const { rows: nextRows, payloads } = confirmVoiceRows(rows.value);

        rows.value = nextRows;
        payloads.forEach((payload) => onAdd?.(payload));

        if (openVoiceRows(nextRows).length === 0) {
            close();
        }
    };

    onBeforeUnmount(() => {
        clearRestart();
    });

    return {
        // State
        isPanelVisible,
        isSupported,
        isListening,
        isResolving,
        interim,
        transcript,
        rows,
        errorMessage,
        buttonState,
        // Actions
        toggle,
        stop: pause,
        resume,
        close,
        choose,
        reopen,
        chooseVariant,
        setQuantity,
        dismiss,
        confirm,
    };
}
