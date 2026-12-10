import { computed, ref, onMounted, onUnmounted } from 'vue';
import { useToast } from 'primevue/usetoast';

import { base64ToBytes, writeInBlocks } from '@/Support/printing/bluetoothTransfer';

/**
 * Composable para impresión térmica vía Web Bluetooth API.
 *
 * Flujo:
 * 1. scanAndConnect() — escanea dispositivos BT y conecta al GATT server
 * 2. trySilentReconnect() — reconecta a la impresora ya emparejada, sin selector
 * 3. sendRawCommands(base64Data) — decodifica Base64 y envía bytes chunk por chunk
 * 4. disconnect() — cierra conexión
 *
 * Compatibilidad:
 * - Chrome / Edge / Opera / Samsung Internet (Chromium): ✅ Web Bluetooth
 * - Safari / iOS / iPadOS: ❌ No soporta Web Bluetooth → usar fallback HTML/PDF
 */

// UUIDs de servicio comunes en impresoras térmicas
const SERIAL_PORT_UUID = '00001101-0000-1000-8000-00805f9b34fb';
const PHOMEMO_IMG_UUID = '0000af30-0000-1000-8000-00805f9b34fb';
const PHOMEMO_OLD_UUID = '49535343-fe7d-4ae5-8fa9-9fafd205e455';

const logger = {
    info: (...args) => console.log('[BluetoothPrinter]', ...args),
    warn: (...args) => console.warn('[BluetoothPrinter]', ...args),
    error: (...args) => console.error('[BluetoothPrinter]', ...args),
};

// The merchant pairs the printer once and the browser keeps that permission, so
// the device is remembered to reconnect later without the picker dialog.
const SAVED_DEVICE_KEY = 'ezyBluetoothPrinter';

function readSavedDevice() {
    try {
        const saved = JSON.parse(localStorage.getItem(SAVED_DEVICE_KEY));

        return saved && (saved.id || saved.name) ? saved : null;
    } catch (e) {
        return null;
    }
}

function writeSavedDevice(deviceInfo) {
    try {
        localStorage.setItem(SAVED_DEVICE_KEY, JSON.stringify(deviceInfo));
    } catch (e) {
        logger.warn('No se pudo guardar la impresora Bluetooth:', e);
    }
}

export function useBluetoothPrinter() {
    const toast = useToast();

    // Estado reactivo
    const device = ref(null);
    const writableChar = ref(null);
    const isScanning = ref(false);
    const isConnecting = ref(false);
    const error = ref(null);
    const isSupported = ref(false);
    const isSecure = ref(false);
    // Printer that was already paired in this browser (null when there is none).
    const savedDevice = ref(readSavedDevice());
    const hasSavedPrinter = computed(() => !!savedDevice.value);

    onMounted(() => {
        isSecure.value = window.isSecureContext ?? false;
        isSupported.value = typeof navigator !== 'undefined' && !!navigator.bluetooth;
        hydrateSavedDevice();
    });

    /**
     * Recovers the printer this browser already has permission for.
     *
     * A merchant that paired the printer in an earlier version has no entry in
     * localStorage yet, so the silent lookup fills it and the dialog opens with
     * the printer ready instead of falling back to the desktop plugin.
     */
    async function hydrateSavedDevice() {
        if (savedDevice.value) return;
        if (typeof navigator?.bluetooth?.getDevices !== 'function') return;

        try {
            const [firstDevice] = await navigator.bluetooth.getDevices();

            if (!firstDevice) return;

            const deviceInfo = { id: firstDevice.id ?? null, name: firstDevice.name ?? null };
            writeSavedDevice(deviceInfo);
            savedDevice.value = deviceInfo;
        } catch (e) {
            logger.warn('No se pudo recuperar la impresora Bluetooth guardada:', e);
        }
    }

    // --- Búsqueda de característica escribible en el GATT server ---
    async function findWritableCharacteristic(server) {
        const services = await server.getPrimaryServices();
        logger.info(`Servicios GATT encontrados: ${services.length}`);

        let writeChar = null;
        let writeNoRespChar = null;

        for (const service of services) {
            let characteristics;
            try {
                characteristics = await service.getCharacteristics();
            } catch (e) {
                logger.warn(`No se pudieron leer características de ${service.uuid}`);
                continue;
            }

            for (const char of characteristics) {
                if (char.properties.writeWithoutResponse) {
                    logger.info(`Característica writeWithoutResponse: ${char.uuid}`);
                    writeNoRespChar = char;
                    break;
                }
                if (char.properties.write && !writeChar) {
                    logger.info(`Característica write: ${char.uuid}`);
                    writeChar = char;
                }
            }

            if (writeNoRespChar) break;
        }

        const found = writeNoRespChar || writeChar;
        if (!found) {
            throw new Error('No se encontró característica escribible en el dispositivo.');
        }

        logger.info(`Usando característica: ${found.uuid}`);
        return found;
    }

    // --- Conexión al dispositivo elegido ---
    async function connectToDevice(btDevice) {
        device.value = btDevice;
        btDevice.addEventListener('gattserverdisconnected', onDisconnected);

        logger.info('Conectando al servidor GATT...');
        const server = await btDevice.gatt.connect();
        logger.info('Servidor GATT conectado.');

        writableChar.value = await findWritableCharacteristic(server);
        // Paired once, remembered for the next sale.
        writeSavedDevice({ id: btDevice.id ?? null, name: btDevice.name ?? null });
        savedDevice.value = { id: btDevice.id ?? null, name: btDevice.name ?? null };
    }

    // --- Escanear y conectar ---
    async function scanAndConnect() {
        error.value = null;

        if (!isSupported.value) {
            const msg = 'Web Bluetooth no es soportado en este navegador. Use Chrome, Edge, Opera o Samsung Internet.';
            error.value = msg;
            toast.add({ severity: 'error', summary: 'Bluetooth no soportado', detail: msg, life: 6000 });
            return;
        }

        if (!isSecure.value) {
            const msg = 'Web Bluetooth requiere HTTPS o localhost.';
            error.value = msg;
            toast.add({ severity: 'error', summary: 'Contexto inseguro', detail: msg, life: 6000 });
            return;
        }

        isScanning.value = true;

        // Si ya hay un dispositivo conectado, desconectar antes
        if (device.value?.gatt?.connected) {
            disconnect();
        }

        try {
            logger.info('Solicitando dispositivo Bluetooth...');
            const btDevice = await navigator.bluetooth.requestDevice({
                acceptAllDevices: true,
                optionalServices: [SERIAL_PORT_UUID, PHOMEMO_IMG_UUID, PHOMEMO_OLD_UUID],
            });

            logger.info(`Dispositivo seleccionado: ${btDevice.name ?? 'Sin nombre'}`);
            isConnecting.value = true;

            await connectToDevice(btDevice);

            toast.add({
                severity: 'success',
                summary: 'Impresora conectada',
                detail: `${btDevice.name ?? 'Impresora'} lista para imprimir.`,
                life: 3000,
            });
        } catch (e) {
            logger.error('Error en conexión Bluetooth:', e);
            let userMsg = e.message;
            if (e.name === 'NotFoundError') userMsg = 'Búsqueda cancelada por el usuario.';
            if (e.name === 'NotAllowedError') userMsg = 'Permiso de Bluetooth denegado.';
            error.value = userMsg;
            toast.add({ severity: 'error', summary: 'Error Bluetooth', detail: userMsg, life: 6000 });
            disconnect();
        } finally {
            isScanning.value = false;
            isConnecting.value = false;
        }
    }

    // The GATT link can stay up without a writable characteristic (and the other
    // way around), so the printer counts as ready only when both exist.
    function isConnected() {
        return !!device.value && !!writableChar.value;
    }

    const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    // Chrome tends to refuse the first GATT connect right after the previous
    // link dropped, so one short retry saves the merchant from scanning again.
    const RECONNECT_ATTEMPTS = 2;
    const RECONNECT_RETRY_MS = 400;

    /**
     * Connects to the saved printer using the permission the browser kept.
     *
     * Returns the outcome instead of throwing so both callers can react: the
     * silent one stays quiet, the manual one falls back to the device picker.
     */
    async function connectSavedDevice(saved) {
        const devices = await navigator.bluetooth.getDevices();
        const match = devices.find((item) => saved.id && item.id === saved.id)
            ?? devices.find((item) => saved.name && item.name === saved.name);

        if (!match) {
            logger.info('La impresora guardada no está disponible en este navegador.');

            return { ok: false, reason: 'missing' };
        }

        for (let attempt = 1; attempt <= RECONNECT_ATTEMPTS; attempt++) {
            try {
                await connectToDevice(match);

                return { ok: true };
            } catch (e) {
                logger.warn(`Intento ${attempt} de reconexión fallido:`, e);

                if (attempt === RECONNECT_ATTEMPTS) {
                    return { ok: false, reason: 'gatt', error: e };
                }

                await delay(RECONNECT_RETRY_MS);
            }
        }

        return { ok: false, reason: 'gatt' };
    }

    /**
     * Reconnects to the printer that was already paired in this browser.
     *
     * The permission granted in requestDevice() survives reloads, so
     * getDevices() returns the device and the dialog opens ready to print
     * instead of asking the merchant to pair it again. It never shows dialogs:
     * failures are silent and reported only in the console.
     */
    async function trySilentReconnect() {
        if (isConnected()) return true;

        const saved = savedDevice.value;

        if (!saved || typeof navigator?.bluetooth?.getDevices !== 'function') {
            return false;
        }

        isConnecting.value = true;

        try {
            const result = await connectSavedDevice(saved);

            if (!result.ok) {
                disconnect();

                return false;
            }

            logger.info(`Reconexión con ${device.value?.name ?? 'la impresora guardada'}.`);

            return true;
        } catch (e) {
            logger.warn('No se pudo reconectar con la impresora guardada:', e);
            disconnect();

            return false;
        } finally {
            isConnecting.value = false;
        }
    }

    /**
     * Manual reconnect, triggered by the button so a user gesture is available.
     *
     * When the browser still remembers the printer the GATT link is restored in
     * place. When the permission was dropped only the picker can bring it back,
     * and the picker is opened here while the click activation is still alive
     * instead of leaving the button doing nothing.
     */
    async function reconnect() {
        error.value = null;

        const saved = savedDevice.value;
        const canLookup = !!saved && typeof navigator?.bluetooth?.getDevices === 'function';

        if (!canLookup) {
            logger.info('No hay impresora guardada: se abre el selector de dispositivos.');
            await scanAndConnect();

            return isConnected();
        }

        isConnecting.value = true;

        let outcome;

        try {
            outcome = await connectSavedDevice(saved);
        } catch (e) {
            logger.warn('No se pudo leer la impresora guardada:', e);
            outcome = { ok: false, reason: 'lookup' };
        } finally {
            isConnecting.value = false;
        }

        if (outcome.ok) {
            toast.add({
                severity: 'success',
                summary: 'Impresora conectada',
                detail: `${device.value?.name ?? 'La impresora'} lista para imprimir.`,
                life: 3000,
            });

            return true;
        }

        disconnect();

        // The browser forgot the printer, so the picker is the only way back and
        // the click still grants the activation requestDevice() needs.
        if (outcome.reason !== 'gatt') {
            logger.info('La impresora guardada ya no está disponible: se abre el selector.');
            await scanAndConnect();

            return isConnected();
        }

        // Known device that refused the link: the merchant has to wake it up.
        error.value = 'No se pudo conectar con la impresora. Verifica que esté encendida y cerca; si sigue igual, búscala de nuevo.';
        toast.add({
            severity: 'error',
            summary: 'No se pudo reconectar',
            detail: error.value,
            life: 6000,
        });

        return false;
    }

    // --- Enviar comandos crudos (Base64 decodificado a bytes) ---

    // The paper still feeds when the last block resolves, so the dialog waits a
    // breath before it says the ticket is done.
    const FINAL_SETTLE_MS = 120;

    async function sendRawCommands(base64Data) {
        if (!writableChar.value) {
            throw new Error('Impresora Bluetooth no conectada.');
        }

        const bytes = base64ToBytes(base64Data);
        const char = writableChar.value;
        const method = char.properties.writeWithoutResponse
            ? 'writeValueWithoutResponse'
            : 'writeValue';

        logger.info(`Enviando ${bytes.byteLength} bytes vía Bluetooth (método: ${method}).`);

        const started = performance.now();
        let sent;

        try {
            sent = await writeInBlocks(char, method, bytes, ({ from, to, error }) => {
                logger.warn(`Bloque de ${from} bytes rechazado (${error.message}): se reintenta de ${to}.`);
            });
        } catch (e) {
            logger.error('Error enviando datos Bluetooth:', e);
            throw e;
        }

        await delay(FINAL_SETTLE_MS);

        logger.info(
            `${bytes.byteLength} bytes enviados en ${sent.writes} bloques de `
            + `${sent.blockSize} en ${Math.round(performance.now() - started)} ms.`,
        );
    }

    // --- Desconexión ---
    function onDisconnected(event) {
        const deviceName = event.target?.name ?? 'Dispositivo';
        logger.warn(`Bluetooth desconectado: ${deviceName}`);
        toast.add({
            severity: 'warn',
            summary: 'Impresora desconectada',
            detail: 'Se perdió la conexión Bluetooth.',
            life: 4000,
        });
        disconnect();
    }

    function disconnect() {
        if (device.value) {
            device.value.removeEventListener('gattserverdisconnected', onDisconnected);
            if (device.value.gatt?.connected) {
                try {
                    device.value.gatt.disconnect();
                } catch (e) {
                    logger.error('Error al desconectar GATT:', e);
                }
            }
        }
        device.value = null;
        writableChar.value = null;
        error.value = null;
    }

    onUnmounted(() => {
        disconnect();
    });

    return {
        // Estado
        device,
        savedDevice,
        hasSavedPrinter,
        isScanning,
        isConnecting,
        error,
        isSupported,
        isSecure,
        isConnected,

        // Acciones
        scanAndConnect,
        trySilentReconnect,
        reconnect,
        sendRawCommands,
        disconnect,
    };
}