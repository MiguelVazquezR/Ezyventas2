/**
 * Camera helpers shared by the camera scanner of the Point of Sale.
 *
 * The composable owns the stream and the preview; these helpers only answer the
 * questions it asks before touching `getUserMedia` and turn its failures into
 * something a cashier can understand.
 */

export function isCameraSupported() {
    return typeof navigator !== 'undefined' && Boolean(navigator.mediaDevices?.getUserMedia);
}

export function isSecureContextForCamera() {
    if (typeof window === 'undefined') return false;
    return window.isSecureContext || ['localhost', '127.0.0.1'].includes(window.location?.hostname || '');
}

/**
 * Turns a `getUserMedia` failure into something a cashier can understand.
 *
 * @param {Error & {name?: string}} error
 * @returns {{code: string, message: string}}
 */
export function describeCameraError(error) {
    const name = error?.name || '';

    if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError') {
        return {
            code: 'no_camera',
            message: 'No hay ninguna cámara conectada en esta computadora.',
        };
    }

    if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
        return {
            code: 'permission_denied',
            message: 'El navegador bloqueó el acceso a la cámara. Habilítalo desde el candado de la barra de direcciones.',
        };
    }

    if (name === 'NotReadableError' || name === 'TrackStartError') {
        return {
            code: 'camera_busy',
            message: 'La cámara está siendo usada por otro programa. Ciérralo y vuelve a intentarlo.',
        };
    }

    return {
        code: 'camera_error',
        message: error?.message || 'No se pudo abrir la cámara.',
    };
}