import test, { describe } from 'node:test';
import assert from 'node:assert/strict';

import {
  VOICE_ERROR_MESSAGES,
  isFatalVoiceError,
  isSilentVoiceError,
  voiceErrorMessage,
} from '../../../resources/js/Support/voice/voiceSpeechErrors.js';

describe('voice speech errors', () => {
  test('translates every known code to a Spanish sentence', () => {
    for (const code of [
      'not-allowed',
      'service-not-allowed',
      'no-speech',
      'audio-capture',
      'network',
      'language-not-supported',
    ]) {
      const message = voiceErrorMessage(code);

      assert.equal(message, VOICE_ERROR_MESSAGES[code]);
      assert.notEqual(message, '');
    }

    assert.match(voiceErrorMessage('not-allowed'), /micrófono/);
    assert.match(voiceErrorMessage('network'), /conexión/);
  });

  test('closes with a generic sentence when the code is unknown', () => {
    assert.equal(voiceErrorMessage('unknown-code'), 'No se pudo usar el micrófono. Intenta de nuevo.');
    assert.equal(voiceErrorMessage(undefined), 'No se pudo usar el micrófono. Intenta de nuevo.');
  });

  test('treats silence and a manual stop as silent errors', () => {
    assert.equal(isSilentVoiceError('no-speech'), true);
    assert.equal(isSilentVoiceError('aborted'), true);
    assert.equal(isSilentVoiceError('not-allowed'), false);
    assert.equal(isSilentVoiceError('network'), false);
  });

  test('marks the errors that end the dictation session as fatal', () => {
    for (const code of ['not-allowed', 'service-not-allowed', 'audio-capture', 'network']) {
      assert.equal(isFatalVoiceError(code), true);
    }

    // Silence only closes the utterance: the session keeps listening.
    assert.equal(isFatalVoiceError('no-speech'), false);
    assert.equal(isFatalVoiceError('aborted'), false);
    assert.equal(isFatalVoiceError('unknown-code'), false);
  });
});
