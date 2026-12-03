import { computed, ref } from 'vue';
import axios from 'axios';

/**
 * Copy of the print modal per print context.
 *
 * The context comes from the `dataSource.type` the pages already send, so the
 * eight screens that open the modal need no changes.
 */
const CONTEXT_BY_SOURCE = {
    pos: {
        title: 'Ticket de venta',
        successTitle: '¡Venta exitosa!',
        label: 'Venta',
        secondaryLabel: 'Nueva venta',
        secondaryIcon: 'pi pi-plus',
        canShareWhatsApp: true,
    },
    transaction: {
        title: 'Ticket de venta',
        successTitle: 'Ticket de venta',
        label: 'Venta',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: true,
    },
    order: {
        title: 'Ticket de pedido',
        successTitle: '¡Pedido creado!',
        label: 'Pedido',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: true,
    },
    abono: {
        title: 'Ticket de abono',
        successTitle: '¡Abono registrado!',
        label: 'Abono',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: true,
    },
    order_payment: {
        title: 'Ticket de pago',
        successTitle: '¡Pago registrado!',
        label: 'Pago',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: true,
    },
    service_order: {
        title: 'Ticket de servicio',
        successTitle: 'Orden de servicio',
        label: 'Servicio',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: false,
    },
    product: {
        title: 'Etiqueta de producto',
        successTitle: 'Etiqueta lista',
        label: 'Etiqueta',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: false,
    },
    customer: {
        title: 'Estado de cuenta',
        successTitle: 'Estado de cuenta',
        label: 'Cuenta',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: false,
    },
    general: {
        title: 'Documento',
        successTitle: 'Documento listo',
        label: 'Documento',
        secondaryLabel: 'Cerrar',
        secondaryIcon: 'pi pi-times',
        canShareWhatsApp: false,
    },
};

const DEFAULT_CONTEXT = {
    title: 'Documento',
    successTitle: 'Documento listo',
    label: 'Documento',
    secondaryLabel: 'Cerrar',
    secondaryIcon: 'pi pi-times',
    canShareWhatsApp: false,
};

/**
 * Reads an amount out of a receipt string such as "$30.00 MXN".
 */
function parseMoney(value) {
    const amount = Number(String(value ?? '').replace(/[^0-9.-]/g, ''));

    return Number.isFinite(amount) ? amount : 0;
}

/**
 * Abonos and order payments already travel as a WhatsApp payload built by the
 * backend (flash.print_data), so they are mapped locally instead of asking the
 * server again.
 */
function mapPaymentPayload(dataSource) {
    const payload = dataSource?.payload ?? {};
    const isOrderPayment = dataSource?.type === 'order_payment';
    const isGeneralAbono = payload.scope === 'general';

    return {
        kind: isOrderPayment ? 'order_payment' : 'abono',
        folio: payload.folio ?? null,
        title: isOrderPayment
            ? 'Pago de pedido'
            : (isGeneralAbono ? 'Abono a cuenta' : 'Abono a venta'),
        business_name: payload.businessName ?? null,
        customer: {
            id: dataSource?.customer_id ?? null,
            name: payload.customer ?? null,
            phone: dataSource?.customer_phone ?? null,
        },
        occurred_at: payload.date ?? null,
        items: [],
        amounts: {
            total: parseMoney(payload.saleTotal ?? payload.total),
            paid: parseMoney(payload.abonado ?? payload.totalAbonado),
            change: 0,
            remaining: parseMoney(payload.remainingDue ?? payload.totalRemaining),
            previousDue: parseMoney(payload.previousDue),
        },
        payments: [],
        extra: {
            status_label: payload.estado ?? (payload.liquidated ? 'Liquidado' : null),
            payment_method: payload.paymentMethod ?? '',
        },
    };
}

/**
 * Summary shown inside the printer illustration of the print modal.
 *
 * Sales, orders, service orders, labels and customer cards are summarised by
 * the backend (POST /print/preview); abonos reuse the payload the controllers
 * already flash.
 */
export function usePrintPreview() {
    const preview = ref(null);
    const loading = ref(false);
    const error = ref(null);
    const sourceType = ref(null);

    const context = computed(() => CONTEXT_BY_SOURCE[sourceType.value] ?? DEFAULT_CONTEXT);

    const reset = () => {
        preview.value = null;
        loading.value = false;
        error.value = null;
        sourceType.value = null;
    };

    const load = async (dataSource) => {
        reset();
        sourceType.value = dataSource?.type ?? null;

        if (!dataSource) {
            return;
        }

        if (['abono', 'order_payment'].includes(dataSource.type)) {
            preview.value = mapPaymentPayload(dataSource);

            return;
        }

        loading.value = true;

        try {
            const { data } = await axios.post(route('print.preview'), {
                data_source_type: dataSource.type,
                data_source_id: dataSource.id,
            });

            // A redirect (validation error) answers HTML, so the shape is checked
            // before the ticket tries to render it.
            if (!data || typeof data !== 'object' || !data.kind) {
                throw new Error('Respuesta inesperada del servidor.');
            }

            preview.value = data;
        } catch (e) {
            error.value = 'No se pudo cargar el resumen del documento.';
        } finally {
            loading.value = false;
        }
    };

    return {
        preview,
        loading,
        error,
        context,
        sourceType,
        load,
        reset,
    };
}
