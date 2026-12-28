/**
 * Spanish messages for the errors of the Web Speech API (`SpeechRecognition`).
 *
 * The browser reports machine codes ("not-allowed", "no-speech"); the POS shows
 * these sentences instead, in sentence case, so the cashier knows what to do.
 */
export const VOICE_ERROR_MESSAGES = {
  'not-allowed': 'No se permite usar el micrófono. Revisa los permisos del navegador.',
  'service-not-allowed': 'El navegador bloqueó el servicio de dictado.',
  'no-speech': 'No se escuchó ningún producto. Intenta de nuevo.',
  'audio-capture': 'No se encontró un micrófono disponible.',
  network: 'El dictado necesita conexión a internet. Revisa tu red.',
  'language-not-supported': 'El idioma español de México no está disponible en este navegador.',
  'phrases-not-supported': 'Este navegador no admite frases de vocabulario.',
  aborted: 'Se canceló el dictado.',
};

/** Codes that only mean the cashier stayed silent: nothing to report. */
const SILENT_CODES = new Set(['no-speech', 'aborted']);

/**
 * Codes that break the dictation for good: the microphone cannot reopen until
 * the cashier fixes the cause (permission, device, connection), so the session
 * must stop instead of retrying in a loop.
 */
const FATAL_CODES = new Set([
  'not-allowed',
  'service-not-allowed',
  'audio-capture',
  'network',
  'language-not-supported',
  'phrases-not-supported',
]);

const FALLBACK_MESSAGE = 'No se pudo usar el micrófono. Intenta de nuevo.';

/**
 * Message to show for a recognizer error code.
 */
export function voiceErrorMessage(code) {
  return VOICE_ERROR_MESSAGES[code] ?? FALLBACK_MESSAGE;
}

/**
 * Whether the error only reflects silence or a manual stop.
 */
export function isSilentVoiceError(code) {
  return SILENT_CODES.has(code);
}

/**
 * Whether the error means the microphone is unusable, so a dictation session
 * cannot keep listening after it.
 */
export function isFatalVoiceError(code) {
  return FATAL_CODES.has(code);
}
