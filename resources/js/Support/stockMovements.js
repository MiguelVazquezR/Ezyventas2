/**
 * Presentation helpers for stock movement activities (`stock_update` events).
 *
 * They translate the raw activity payload written by Product and ProductAttribute
 * into the labels, tones and before/change/after rows that any view needs to
 * render a readable movement. Keeping them here lets the product detail page and
 * the generic activity history share the same semantics.
 */

// Tone styles per movement kind: entry (green), exit (red), reserve (amber), info (blue).
export const toneStyles = {
    entry: {
        dot: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400',
        icon: 'pi-arrow-down-left',
    },
    exit: {
        dot: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400',
        icon: 'pi-arrow-up-right',
    },
    reserve: {
        dot: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400',
        icon: 'pi-box',
    },
    info: {
        dot: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-400',
        icon: 'pi-info-circle',
    },
};

export const getFolio = (description) => {
    if (!description) return null;
    // Folios like V-001 / OS-001 / ABONO-001
    const match = String(description).match(/#([A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)/);
    return match ? match[1] : null;
};

// Returns the destination (href) the folio should link to when the movement has an origin.
export const getMovementLink = (activity) => {
    const props = activity.properties || {};
    if (props.transaction_id) {
        return { href: route('transactions.show', props.transaction_id), tooltip: 'Ver transacción' };
    }
    if (props.service_order_id) {
        return { href: route('service-orders.show', props.service_order_id), tooltip: 'Ver orden de servicio' };
    }
    return null;
};

export const formatQty = (value) => Number(value ?? 0).toLocaleString('es-MX', { maximumFractionDigits: 2 });

export const formatSignedQty = (value) => {
    const num = Number(value ?? 0);
    return (num > 0 ? '+' : '') + num.toLocaleString('es-MX', { maximumFractionDigits: 2 });
};

// For reservations the "movement" is the reserved/released quantity, so it is shown without a sign.
export const formatMovementValue = (row) => {
    if (row.plain) return formatQty(Math.abs(row.change));
    return formatSignedQty(row.change);
};

// Resolves the concept of a stock movement from its description and properties.
export const resolveMovement = (activity) => {
    const props = activity.properties || {};
    const rawDesc = String(activity.description || '');
    const desc = rawDesc.toLowerCase();
    const isStockUpdate = activity.event === 'stock_update'
        || props.quantity_changed !== undefined
        || props.stock_field !== undefined;

    if (!isStockUpdate) return null;

    let label = null;
    let tone = null;

    // Counter sales (cash or credit)
    if (desc.includes('venta a cr')) { label = 'Venta a crédito'; tone = 'exit'; }
    else if (desc.includes('venta de contado')) { label = 'Venta de contado'; tone = 'exit'; }
    else if (desc.includes('venta y baja de stock')) { label = 'Venta'; tone = 'exit'; }
    // Orders and layaways lifecycle
    else if (desc.includes('pedido cancelado')) { label = 'Pedido cancelado'; tone = 'info'; }
    else if (desc.includes('pedido por entregar')) { label = 'Pedido por entregar'; tone = 'reserve'; }
    else if (desc.includes('apartado liquidado') || desc.includes('baja de reserva por liquidaci')) { label = 'Apartado liquidado'; tone = 'exit'; }
    else if (desc.includes('apartado modificado')) { label = 'Apartado modificado'; tone = 'reserve'; }
    else if (desc.includes('apartado cancelado') || desc.includes('liberaci')) { label = 'Apartado cancelado'; tone = 'info'; }
    else if (desc.includes('reserva de apartados') || desc.includes('reserva de stock')) { label = 'Apartado'; tone = 'reserve'; }
    // Returns and cancellations
    else if (desc.includes('venta cambiada')) { label = 'Venta cambiada'; tone = 'info'; }
    else if (desc.includes('venta cancelada')) { label = 'Venta cancelada'; tone = 'entry'; }
    else if (desc.includes('retorno de stock')) { label = 'Venta cancelada / reembolso'; tone = 'entry'; }
    else if (desc.includes('cancelaci')) { label = 'Cancelación / reembolso'; tone = 'entry'; }
    else if (desc.includes('devoluci')) { label = 'Devolución de cliente'; tone = 'entry'; }
    else if (desc.includes('cambio')) { label = 'Cambio de producto'; tone = 'info'; }
    // Manual adjustments, purchases and other origins
    else if (desc.includes('entrada manual')) { label = 'Entrada manual de inventario'; tone = 'entry'; }
    else if (desc.includes('salida manual')) { label = 'Salida manual de inventario'; tone = 'exit'; }
    else if (desc.includes('ajuste manual de apartados')) { label = 'Ajuste de apartados'; tone = 'reserve'; }
    else if (desc.includes('compra') || desc.includes('reabastecimiento')) { label = 'Compra / reabastecimiento'; tone = 'entry'; }
    else if (desc.includes('orden de servicio')) { label = 'Orden de servicio'; tone = 'exit'; }
    else if (desc.includes('(componente)')) { label = 'Componente de kit'; tone = 'info'; }

    const isEntry = (Number(props.quantity_changed) || 0) > 0;

    // Fallback by stock field (legacy records or notes without a category)
    if (!label) {
        if (props.stock_field === 'layaway_adjustment') { label = 'Ajuste de apartados'; tone = 'reserve'; }
        else if (props.stock_field === 'reserved_stock') { label = 'Apartado'; tone = 'reserve'; }
        else { label = isEntry ? 'Entrada de stock' : 'Salida de stock'; tone = isEntry ? 'entry' : 'exit'; }
    }

    // Extra detail (e.g. the reason after ":" in manual adjustments)
    let detail = null;
    if (props.stock_field !== 'layaway_adjustment') {
        const colonIdx = rawDesc.indexOf(':');
        if (colonIdx !== -1) {
            detail = rawDesc.slice(colonIdx + 1).trim();
        }
    }

    return {
        label,
        tone,
        toneStyle: toneStyles[tone] || toneStyles.info,
        folio: getFolio(rawDesc),
        detail,
    };
};

const movementCache = new WeakMap();
export const getMovement = (activity) => {
    if (!movementCache.has(activity)) movementCache.set(activity, resolveMovement(activity));
    return movementCache.get(activity);
};

// Stock breakdown in ONE row per movement: previous stock / movement / current stock.
// kind: 'stock' (physical) | 'available' (available) | 'reserved' (layaways, legacy records only).
export const getStockRows = (activity) => {
    const props = activity.properties || {};
    const rows = [];

    // Manual layaway/available adjustment: show only the field that actually changed.
    if (props.stock_field === 'layaway_adjustment') {
        const reservedChanged = props.reserved_before !== undefined && props.reserved_after !== undefined
            && Number(props.reserved_before) !== Number(props.reserved_after);
        const availableChanged = props.available_before !== undefined && props.available_after !== undefined
            && Number(props.available_before) !== Number(props.available_after);

        if (reservedChanged) {
            rows.push({
                label: 'Apartados', kind: 'reserved',
                before: Number(props.reserved_before),
                change: Number(props.reserved_after) - Number(props.reserved_before),
                after: Number(props.reserved_after),
            });
        }
        if (availableChanged) {
            rows.push({
                label: 'Disponible', kind: 'available',
                before: Number(props.available_before),
                change: Number(props.available_after) - Number(props.available_before),
                after: Number(props.available_after),
            });
        }
        return rows;
    }

    if (props.quantity_changed === undefined || props.stock_before === undefined || props.stock_after === undefined) {
        return rows;
    }

    const qty = Number(props.quantity_changed);

    // Layaway created or released: the physical stock does NOT change.
    // The current stock is shown equal to the previous one and the reserved/released
    // quantity goes in "movement" so it matches inventory and variants.
    if (props.stock_field === 'reserved_stock' && props.current_before !== undefined && props.current_after !== undefined) {
        rows.push({
            label: null, kind: 'reserved', plain: true,
            before: Number(props.current_before),
            change: qty, // reserved or released quantity (unsigned on screen)
            after: Number(props.current_after),
        });
        return rows;
    }

    // Legacy layaway records (without stored "available") and physical stock movements
    // (sales, returns, manual adjustments, layaway settlement...).
    rows.push({
        label: props.stock_field === 'reserved_stock' ? 'Apartados' : null,
        kind: props.stock_field === 'reserved_stock' ? 'reserved' : 'stock',
        before: Number(props.stock_before),
        change: qty,
        after: Number(props.stock_after),
    });

    return rows;
};

// Styles per stock row kind, used by the generic activity history timeline.
export const getMovementCellClass = (row) => {
    if (row.kind === 'reserved') {
        return 'bg-amber-50 border-amber-200 dark:bg-amber-900/20 dark:border-amber-800';
    }
    return row.change >= 0
        ? 'bg-green-50 border-green-200 dark:bg-green-900/20 dark:border-green-800'
        : 'bg-red-50 border-red-200 dark:bg-red-900/20 dark:border-red-800';
};

export const getMovementLabelClass = (row) => {
    if (row.kind === 'reserved') return 'text-amber-600 dark:text-amber-400';
    return row.change >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400';
};

export const getMovementTextClass = (row) => {
    if (row.kind === 'reserved') return 'text-amber-700 dark:text-amber-400';
    return row.change >= 0 ? 'text-green-700 dark:text-green-400' : 'text-red-600 dark:text-red-400';
};

export const getMovementRowIcon = (row) => {
    if (row.kind === 'reserved') return 'pi pi-box';
    return row.change >= 0 ? 'pi pi-arrow-down' : 'pi pi-arrow-up';
};

// Short note for when a layaway does NOT touch the physical stock.
export const getReservationNote = (activity) => {
    const props = activity.properties || {};
    if (props.stock_field !== 'reserved_stock' || props.current_before === undefined) return null;
    const qty = Number(props.quantity_changed) || 0;
    if (qty === 0) return null;
    const current = formatQty(props.current_before);
    if (qty > 0) {
        return `El stock actual no cambia (${current}): ${formatQty(qty)} quedó en apartado.`;
    }
    return `El stock actual no cambia (${current}): se liberó ${formatQty(Math.abs(qty))} del apartado.`;
};

export const formatDateTime = (dateString) => {
    if (!dateString) return '';

    if (typeof dateString === 'string' && !dateString.includes('-') && dateString.includes(' ')) return dateString;

    const date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString;

    const day = String(date.getDate()).padStart(2, '0');
    const month = date.toLocaleString('es-MX', { month: 'long' });
    const capitalizedMonth = month.charAt(0).toUpperCase() + month.slice(1);
    const year = date.getFullYear();

    let hours = date.getHours();
    const minutes = String(date.getMinutes()).padStart(2, '0');
    const ampm = hours >= 12 ? 'pm' : 'am';

    hours = hours % 12;
    hours = hours ? hours : 12;

    return `${day} ${capitalizedMonth}, ${year} - ${hours}:${minutes}${ampm}`;
};
