import { computed, ref } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import { useConfirm } from 'primevue/useconfirm';

/**
 * Money and date actions of the POS orders modal: collect a pending balance,
 * cancel a sale and move the due date of an apartado or a credit sale.
 *
 * Every action posts to the transaction endpoints the back office already uses,
 * so the rules (stock, debt, till) live in one place. That is also why an online
 * store order is collected against its sale transaction and not against the
 * order itself. The cashier never leaves the terminal: the server answers with
 * the usual flash (toast + ticket) and the list is reloaded in place through
 * `onRefresh`.
 *
 * @param {object} options
 * @param {import('vue').Ref<object|null>} options.activeSession Open cash session: the money needs it.
 * @param {Function} options.onRefresh Reloads the list after an action succeeds.
 */
export function usePosOrderActions({ activeSession, onRefresh }) {
    const toast = useToast();
    const confirm = useConfirm();

    // --- Collect a pending balance -------------------------------------------
    const orderToCollect = ref(null);
    const isPaymentModalVisible = ref(false);
    const isPaying = ref(false);

    /** Client shown on the payment modal: the sale already belongs to it. */
    const collectClient = computed(() => {
        const order = orderToCollect.value;

        if (!order?.customer_id) return null;

        // The summary column of the payment dialog prints the store-wide standing
        // of the client, so the balance travels with the order card.
        return {
            id: order.customer_id,
            name: order.customer_name,
            balance: Number(order.customer_balance ?? 0),
            available_credit: Number(order.customer_available_credit ?? 0),
        };
    });

    /** Money still owed on the open sale, never negative. */
    const collectTotal = computed(() => Math.max(Number(orderToCollect.value?.remaining_due ?? 0), 0));

    // --- Cancel a sale --------------------------------------------------------
    const orderToCancel = ref(null);
    const isCancellationModalVisible = ref(false);
    const isCancelling = ref(false);

    /** Shape the cancellation modal reads: the amount already collected. */
    const cancellationTarget = computed(() => {
        const order = orderToCancel.value;

        if (!order) return null;

        return {
            id: order.id,
            folio: order.order_number,
            customer_id: order.customer_id,
            payments: [{ amount: Number(order.paid_amount ?? 0) }],
        };
    });

    // --- Move the due date ----------------------------------------------------
    const orderToExtend = ref(null);
    const isExtendModalVisible = ref(false);

    /** A till is required to receive money: the ticket and the shift depend on it. */
    const hasOpenSession = () => {
        if (activeSession.value) return true;

        toast.add({
            severity: 'error',
            summary: 'Caja cerrada',
            detail: 'Abre una sesión de caja para cobrar.',
            life: 5000,
        });

        return false;
    };

    const openPayment = (order) => {
        if (!hasOpenSession()) return;

        orderToCollect.value = order;
        isPaymentModalVisible.value = true;
    };

    const closePayment = () => {
        isPaymentModalVisible.value = false;

        if (!isPaying.value) orderToCollect.value = null;
    };

    /** Registers the collected money against the sale (partial or full). */
    const submitPayment = (paymentData) => {
        const order = orderToCollect.value;

        if (!order || !activeSession.value) return;

        isPaying.value = true;

        // An online store order carries the id of its own row, so the money is
        // always posted against the sale that mirrors it.
        const transactionId = order.transaction_id ?? order.id;

        router.post(route('transactions.addPayment', transactionId), {
            ...paymentData,
            cash_register_session_id: activeSession.value.id,
        }, {
            // The terminal keeps the cart and the open modal: only the answers change.
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                isPaymentModalVisible.value = false;
                orderToCollect.value = null;
                onRefresh();
            },
            onError: () => {
                toast.add({
                    severity: 'error',
                    summary: 'No se pudo cobrar',
                    detail: 'Revisa los montos y el método de pago.',
                    life: 5000,
                });
            },
            onFinish: () => {
                isPaying.value = false;
            },
        });
    };

    /**
     * Nothing was collected yet, so there is no money to give back: the sale is
     * simply cancelled (the server releases the stock and forgives the debt).
     */
    const cancelWithoutPayment = (order) => {
        isCancelling.value = true;

        router.post(route('transactions.cancel', order.id), { action: 'penalty' }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                onRefresh();
            },
            onError: () => {
                toast.add({
                    severity: 'error',
                    summary: 'No se pudo cancelar',
                    detail: 'Intenta de nuevo en unos segundos.',
                    life: 5000,
                });
            },
            onFinish: () => {
                isCancelling.value = false;
            },
        });
    };

    const openCancellation = (order) => {
        const collected = Number(order.paid_amount ?? 0);

        if (collected > 0.01) {
            orderToCancel.value = order;
            isCancellationModalVisible.value = true;

            return;
        }

        confirm.require({
            message: `Se cancelará la venta #${order.order_number} y el inventario reservado volverá a estar disponible.`,
            header: '¿Cancelar esta venta?',
            icon: 'pi pi-exclamation-triangle',
            acceptLabel: 'Sí, cancelar',
            rejectLabel: 'No',
            acceptClass: 'p-button-danger',
            accept: () => cancelWithoutPayment(order),
        });
    };

    const openExtend = (order) => {
        orderToExtend.value = order;
        isExtendModalVisible.value = true;
    };

    /** The date was saved: the list re-reads it in place. */
    const closeExtend = () => {
        isExtendModalVisible.value = false;
        orderToExtend.value = null;
        onRefresh();
    };

    // --- Hand a paid order to the customer ------------------------------------
    const deliveringOrderId = ref(null);

    /**
     * A paid counter order that already left the store is handed to the customer
     * from its own card: the server closes the order and takes the stock it was
     * holding out of the branch, so nothing leaves the terminal unsettled.
     */
    const markDelivered = (order) => {
        confirm.require({
            message: `El pedido #${order.order_number} se entregará al cliente y sus productos saldrán del inventario de la sucursal.`,
            header: '¿Marcar como entregado?',
            icon: 'pi pi-box',
            acceptLabel: 'Sí, marcar entregado',
            rejectLabel: 'No',
            acceptClass: 'p-button-success',
            accept: () => deliverOrder(order),
        });
    };

    const deliverOrder = async (order) => {
        deliveringOrderId.value = order.id;

        try {
            const { data } = await axios.put(route('pos.counter-orders.deliver', order.id));

            toast.add({ severity: 'success', summary: 'Pedido entregado', detail: data.message, life: 3000 });
            onRefresh();
        } catch (error) {
            const message = error.response?.data?.message || 'No se pudo marcar el pedido como entregado.';
            toast.add({ severity: 'error', summary: 'Error', detail: message, life: 5000 });
        } finally {
            deliveringOrderId.value = null;
        }
    };

    return {
        // Collect
        orderToCollect,
        collectClient,
        collectTotal,
        isPaymentModalVisible,
        isPaying,
        openPayment,
        closePayment,
        submitPayment,
        // Cancel
        orderToCancel,
        cancellationTarget,
        isCancellationModalVisible,
        isCancelling,
        openCancellation,
        // Due date
        orderToExtend,
        isExtendModalVisible,
        openExtend,
        closeExtend,
        // Delivery
        deliveringOrderId,
        markDelivered,
    };
}
