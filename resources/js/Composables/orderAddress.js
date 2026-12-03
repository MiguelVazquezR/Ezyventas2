/**
 * Delivery address helpers for the POS order wizard.
 *
 * Customers keep their address as a JSON object (`street`, `exterior_number`,
 * …), while a pedido only stores one line of text (`shipping_address`). The
 * wizard edits the parts and these helpers normalize a customer address into
 * the form and compose it back into the string the order expects.
 */

export const ADDRESS_FIELDS = Object.freeze([
    'street',
    'exterior_number',
    'interior_number',
    'neighborhood',
    'city',
    'state',
    'zip_code',
    'notes',
]);

/** Longest value the `shipping_address` column/validation accepts. */
export const ADDRESS_MAX_LENGTH = 255;

/** Empty address with every field the wizard renders. */
export function createEmptyAddress() {
    return ADDRESS_FIELDS.reduce((address, field) => {
        address[field] = '';

        return address;
    }, {});
}

const asText = (value) => (value == null ? '' : String(value).trim());

/**
 * Builds an editable address from whatever the customer has stored: a JSON
 * object, the legacy `{ text: '…' }` shape or a plain string.
 *
 * @param {object|string|null|undefined} source
 * @returns {Record<string, string>}
 */
export function normalizeAddress(source) {
    const address = createEmptyAddress();

    if (!source) return address;

    if (typeof source === 'string') {
        address.street = source.trim();

        return address;
    }

    if (typeof source !== 'object') return address;

    // Records created from onboarding keep the whole address inside `text`.
    if (source.text && !source.street) {
        address.street = asText(source.text);

        return address;
    }

    for (const field of ADDRESS_FIELDS) {
        address[field] = asText(source[field]);
    }

    return address;
}

/** Street, colonia and city are the minimum to reach a delivery. */
export function isAddressComplete(address) {
    if (!address) return false;

    return asText(address.street).length >= 2
        && asText(address.neighborhood).length >= 2
        && asText(address.city).length >= 2;
}

/** True when the address has no data at all (a plain "no address" state). */
export function isAddressEmpty(address) {
    if (!address) return true;

    return ADDRESS_FIELDS.every((field) => asText(address[field]) === '');
}

/**
 * Structured address written back to `customers.address` when the cashier asks
 * to keep the delivery address in the customer profile. Only the editable
 * fields travel; keys the stored record already has (for example
 * `cross_streets`) are preserved by the backend, never overwritten here.
 *
 * @param {object|null|undefined} address
 * @returns {Record<string, string>}
 */
export function toCustomerAddress(address) {
    return ADDRESS_FIELDS.reduce((payload, field) => {
        payload[field] = asText(address?.[field]);

        return payload;
    }, {});
}

/**
 * Single line stored in `shipping_address`, with the same wording the customer
 * cards use: "Av. Hidalgo #120, Int. 3, Col. Centro, León, Gto., C.P. 37000".
 *
 * @param {object|null|undefined} address
 * @returns {string}
 */
export function formatAddress(address) {
    if (!address) return '';

    const parts = [];
    const street = asText(address.street);
    const neighborhood = asText(address.neighborhood);
    const city = asText(address.city);
    const state = asText(address.state);
    const zipCode = asText(address.zip_code);

    if (street) parts.push(street);
    if (asText(address.exterior_number)) parts.push(`#${asText(address.exterior_number)}`);
    if (asText(address.interior_number)) parts.push(`Int. ${asText(address.interior_number)}`);
    if (neighborhood) parts.push(`Col. ${neighborhood}`);
    if (city) parts.push(city);
    if (state) parts.push(state);
    if (zipCode) parts.push(`C.P. ${zipCode}`);
    if (asText(address.notes)) parts.push(asText(address.notes));

    return parts.join(', ');
}
