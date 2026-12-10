/**
 * Handing a ticket over to the Bluetooth printer.
 *
 * A packet of the default BLE link carries 20 bytes, so the ticket used to
 * leave the browser 20 bytes at a time with a 25 ms pause after each one: a
 * logo alone kept the merchant waiting more than ten seconds for a ticket the
 * desktop plugin prints at once. Chrome splits a long write into as many
 * packets as the link needs, so the bytes now travel in blocks as large as the
 * printer accepts and the ladder only steps down when a block is refused.
 */

/** Block sizes to try: the largest Chrome accepts, down to one BLE packet. */
export const WRITE_BLOCK_SIZES = [512, 244, 100, 20];

/**
 * Bytes of a Base64 payload.
 *
 * @param {string} base64Data
 * @returns {Uint8Array}
 */
export function base64ToBytes(base64Data) {
    const binaryString = atob(base64Data);
    const bytes = new Uint8Array(binaryString.length);

    for (let i = 0; i < binaryString.length; i++) {
        bytes[i] = binaryString.charCodeAt(i);
    }

    return bytes;
}

/**
 * Writes the bytes in the largest block the characteristic takes.
 *
 * Stepping down is only allowed before the first block is accepted: from there
 * on a failure means the link is gone, and printing smaller blocks would only
 * hide it behind a ticket cut in half.
 *
 * @param {Record<string, Function>} characteristic GATT characteristic
 * @param {'writeValue'|'writeValueWithoutResponse'} method
 * @param {Uint8Array} bytes
 * @param {(info: {from: number, to: number, error: Error}) => void} [onFallback]
 * @returns {Promise<{blockSize: number, writes: number}>}
 */
export async function writeInBlocks(characteristic, method, bytes, onFallback) {
    let blockSize = WRITE_BLOCK_SIZES[0];
    let offset = 0;
    let writes = 0;

    while (offset < bytes.byteLength) {
        const block = bytes.subarray(offset, offset + blockSize);

        try {
            await characteristic[method](block);
            offset += block.byteLength;
            writes += 1;
        } catch (error) {
            const next = WRITE_BLOCK_SIZES[WRITE_BLOCK_SIZES.indexOf(blockSize) + 1];

            if (offset > 0 || !next) {
                throw new Error(`Error al enviar datos: ${error.message}`);
            }

            onFallback?.({ from: blockSize, to: next, error });
            blockSize = next;
        }
    }

    return { blockSize, writes };
}
