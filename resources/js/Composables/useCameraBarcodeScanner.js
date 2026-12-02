import { onUnmounted, ref } from 'vue';
import { BarcodeReader } from '@/Composables/smartCheckout/inference/barcode.js';
import {
    describeCameraError,
    isCameraSupported,
    isSecureContextForCamera,
} from '@/Composables/smartCheckout/inference/cameraSource.js';

/**
 * Camera barcode/QR scanning for terminals that have no hardware scanner
 * (phones and tablets).
 *
 * It reuses the backends already shipped with the smart checkout module:
 *  1. `BarcodeReader` — native `BarcodeDetector` first, `zxing-wasm` on demand.
 *  2. `describeCameraError` / `isSecureContextForCamera` — the same cashier
 *     friendly messages the recognition engine shows.
 *
 * The composable owns the stream, the preview element and the decode loop; the
 * component only renders them.
 */

/** Delay between two decoding passes: fast enough to feel instant, gentle on battery. */
const SCAN_INTERVAL_MS = 250;

/** Largest frame handed to the decoder: more pixels do not help and cost frames. */
const MAX_FRAME_WIDTH = 1280;

/**
 * @param {{ onDetected?: (value: string, format: string) => void }} [options]
 */
export function useCameraBarcodeScanner({ onDetected } = {}) {
    const isStarting = ref(false);
    const isScanning = ref(false);
    const error = ref(null);
    const lastCode = ref(null);

    let stream = null;
    let videoElement = null;
    let reader = null;
    let timer = null;
    let canvas = null;
    let context = null;

    /**
     * Camera session token. `stop()` bumps it so a `start()` still waiting for the
     * permission prompt releases the stream the moment it is granted, instead of
     * leaving the camera on with the dialog already closed.
     */
    let session = 0;

    const stop = () => {
        session += 1;
        isScanning.value = false;
        isStarting.value = false;

        if (timer) {
            clearTimeout(timer);
            timer = null;
        }

        if (stream) {
            stream.getTracks().forEach((track) => track.stop());
            stream = null;
        }

        if (videoElement) {
            videoElement.pause?.();
            videoElement.srcObject = null;
        }

        videoElement = null;
    };

    /** Picks a backend once per session: the WASM build is heavy to download. */
    const ensureReader = async () => {
        if (!reader) {
            const instance = new BarcodeReader();
            await instance.init();
            reader = instance;
        }

        return reader;
    };

    /**
     * Copies the current video frame into an `ImageData`, the input both backends
     * accept. The frame is downscaled because decoding does not need 1080p.
     *
     * @returns {ImageData|null}
     */
    const grabFrame = () => {
        const element = videoElement;

        if (!element || element.readyState < 2 || !element.videoWidth) return null;

        const scale = Math.min(1, MAX_FRAME_WIDTH / element.videoWidth);
        const width = Math.round(element.videoWidth * scale);
        const height = Math.round(element.videoHeight * scale);

        if (!canvas) {
            canvas = document.createElement('canvas');
            context = canvas.getContext('2d', { willReadFrequently: true });
        }

        if (!context) return null;

        if (canvas.width !== width) canvas.width = width;
        if (canvas.height !== height) canvas.height = height;

        context.drawImage(element, 0, 0, width, height);

        try {
            return context.getImageData(0, 0, width, height);
        } catch {
            // A frame read can fail while the phone renegotiates the stream.
            return null;
        }
    };

    const scanNextFrame = async () => {
        if (!isScanning.value || !reader) return;

        const frame = grabFrame();

        if (frame) {
            const results = await reader.detect(frame);
            const match = results.find((result) => result?.value);

            if (match) {
                lastCode.value = match.value;
                stop();
                navigator.vibrate?.(60);
                onDetected?.(match.value, match.format || '');
                return;
            }
        }

        if (isScanning.value) timer = setTimeout(scanNextFrame, SCAN_INTERVAL_MS);
    };

    /**
     * Opens the rear camera and starts decoding into the given `<video>`.
     *
     * @param {HTMLVideoElement|null} element Preview element owned by the view.
     * @returns {Promise<boolean>} `true` when the preview is live.
     */
    const start = async (element) => {
        stop();

        const activeSession = ++session;
        const isSessionActive = () => activeSession === session;

        lastCode.value = null;
        error.value = null;

        if (!element) {
            error.value = 'No se encontró el área de la cámara.';
            return false;
        }

        if (!isCameraSupported()) {
            error.value = 'Este navegador no permite usar la cámara. Usa Chrome o Safari actualizado.';
            return false;
        }

        if (!isSecureContextForCamera()) {
            error.value = 'La cámara requiere una conexión segura (HTTPS) o abrir el sistema en localhost.';
            return false;
        }

        isStarting.value = true;

        try {
            // The decoder downloads on demand, so it loads while the permission
            // dialog is on screen instead of after it.
            const readerPromise = ensureReader();

            const grantedStream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                },
            });

            if (!isSessionActive()) {
                grantedStream.getTracks().forEach((track) => track.stop());
                return false;
            }

            stream = grantedStream;
            videoElement = element;
            videoElement.srcObject = stream;

            try {
                await videoElement.play?.();
            } catch {
                // Some browsers block autoplay until the user taps: the preview
                // still shows the first frame once the stream renders.
            }

            reader = await readerPromise;

            if (!isSessionActive()) return false;

            if (reader.backend === 'unavailable') {
                error.value = 'Este navegador no puede leer códigos de barras.';
                stop();
                return false;
            }

            isScanning.value = true;
            void scanNextFrame();

            return true;
        } catch (cause) {
            if (!isSessionActive()) return false;

            error.value = describeCameraError(cause).message;
            stop();
            return false;
        } finally {
            if (isSessionActive()) isStarting.value = false;
        }
    };

    onUnmounted(stop);

    return {
        isStarting,
        isScanning,
        error,
        lastCode,
        start,
        stop,
    };
}
