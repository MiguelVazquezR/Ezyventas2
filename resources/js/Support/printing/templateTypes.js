/**
 * Catalogue of the printable template types.
 *
 * The list of templates and the three editors read the same names and icons, so
 * a merchant recognises a ticket, a label or a quote wherever it appears.
 */
export const TEMPLATE_TYPE_CATALOG = {
    ticket_venta: { label: 'Ticket de venta', icon: 'pi pi-receipt', severity: 'info' },
    etiqueta: { label: 'Etiqueta', icon: 'pi pi-tags', severity: 'warn' },
    cotizacion: { label: 'Cotización', icon: 'pi pi-file-pdf', severity: 'danger' },
    recibo_servicio: { label: 'Recibo de servicio', icon: 'pi pi-wrench', severity: 'success' },
    tarjeta_regalo: { label: 'Tarjeta de regalo', icon: 'pi pi-gift', severity: 'secondary' },
};

/** Same catalogue as a list, ready for a select or a tab strip. */
export const TEMPLATE_TYPE_OPTIONS = Object.entries(TEMPLATE_TYPE_CATALOG).map(([value, config]) => ({
    value,
    ...config,
}));
