/**
 * Thin wrapper around the Web Speech API (`SpeechRecognition`) for the Point of
 * Sale dictation.
 *
 * One dictation is one utterance: the recognizer stops by itself after the
 * cashier goes silent, the final transcript is handed to `onResult` once and the
 * browser-specific details stay here so the voice panel only deals with text.
 * `onEnd` runs after every utterance, with or without text, so the caller can
 * reopen the microphone and chain dictations in a single session.
 *
 * Errors are reported as the machine codes of the API (`not-allowed`,
 * `no-speech`, ...); the caller turns them into Spanish with
 * `voiceErrorMessage`. Silence (`no-speech`) and a manual stop (`aborted`) are
 * silent codes: nothing is reported.
 */
import { onBeforeUnmount, ref } from 'vue';
import { isSilentVoiceError } from '@/Support/voice/voiceSpeechErrors.js';

/** Locale of the dictation: the POS is used in Mexico. */
const LOCALE = 'es-MX';

/**
 * Constructor of the API in this browser, or null when it is not available.
 * Chrome and Edge expose the prefixed version, Safari a partial one.
 */
function findRecognitionConstructor() {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.SpeechRecognition || window.webkitSpeechRecognition || null;
}

export function useSpeechRecognition({ onResult, onError, onEnd } = {}) {
    const Recognition = findRecognitionConstructor();
    const isSupported = Boolean(Recognition);
    const isListening = ref(false);
    const interim = ref('');

    /** Live instance of the current dictation, null when there is none. */
    let recognition = null;

    /** Final fragments accumulated by the current dictation. */
    let finals = [];

    /** Set while the dictation is being thrown away: `onend` must stay quiet. */
    let discarded = false;

    const clearInstance = () => {
        if (recognition) {
            recognition.onstart = null;
            recognition.onresult = null;
            recognition.onerror = null;
            recognition.onend = null;
        }

        recognition = null;
        finals = [];
        interim.value = '';
        isListening.value = false;
    };

    /**
     * Starts one dictation. Returns false when the browser cannot dictate or a
     * dictation is already running.
     */
    const start = () => {
        if (!isSupported || isListening.value || recognition) {
            return false;
        }

        const instance = new Recognition();

        instance.lang = LOCALE;
        instance.continuous = false;
        instance.interimResults = true;
        instance.maxAlternatives = 1;

        instance.onstart = () => {
            isListening.value = true;
        };

        instance.onresult = (event) => {
            let pending = '';

            for (let index = event.resultIndex; index < event.results.length; index += 1) {
                const result = event.results[index];
                const text = String(result[0]?.transcript ?? '').trim();

                if (text === '') {
                    continue;
                }

                if (result.isFinal) {
                    finals.push(text);
                } else {
                    pending = pending === '' ? text : `${pending} ${text}`;
                }
            }

            interim.value = pending;
        };

        instance.onerror = (event) => {
            const code = event?.error ?? 'unknown';

            if (isSilentVoiceError(code)) {
                return;
            }

            onError?.(code);
        };

        instance.onend = () => {
            const text = finals.join(' ').trim();
            const wasDiscarded = discarded;

            clearInstance();
            discarded = false;

            if (wasDiscarded) {
                return;
            }

            if (text !== '') {
                onResult?.(text);
            }

            // Also reported on silence: the caller decides whether another
            // utterance follows in the same session.
            onEnd?.();
        };

        recognition = instance;
        isListening.value = true;

        try {
            instance.start();
        } catch {
            // Calling start() twice in a row throws: the dictation is simply not
            // started and the panel goes back to idle.
            clearInstance();

            return false;
        }

        return true;
    };

    /** Ends the dictation and keeps what was already heard. */
    const stop = () => {
        if (!recognition) {
            return;
        }

        try {
            recognition.stop();
        } catch {
            clearInstance();
        }
    };

    /** Ends the dictation and throws away whatever it heard. */
    const abort = () => {
        if (!recognition) {
            return;
        }

        discarded = true;

        try {
            recognition.abort();
        } catch {
            // The instance is already unusable: drop it without reporting.
        }

        clearInstance();
    };

    onBeforeUnmount(() => {
        abort();
    });

    return { isSupported, isListening, interim, start, stop, abort };
}
