<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import PrintPluginGuideDialog from '@/Components/Printing/PrintPluginGuideDialog.vue';
import PrinterSetupDialog from '@/Components/Printing/PrinterSetupDialog.vue';
import PluginMissingNotice from '@/Components/Printing/PluginMissingNotice.vue';
import PrinterPickerRow from '@/Components/Printing/PrinterPickerRow.vue';
import ReceiptPaper from '@/Components/Printing/ReceiptPaper.vue';
import TemplatePickerPopover from '@/Components/Printing/TemplatePickerPopover.vue';
import TicketHtmlPreviewDialog from '@/Components/Printing/TicketHtmlPreviewDialog.vue';
import WhatsAppShareRow from '@/Components/Printing/WhatsAppShareRow.vue';
import { useBluetoothPrinter } from '@/Composables/useBluetoothPrinter';
import { usePermissions } from '@/Composables/usePermissions';
import { usePrintPlugin } from '@/Composables/usePrintPlugin';
import { usePrintPreview } from '@/Composables/usePrintPreview';
import { useWhatsAppTicket, normalizeMexicanPhone } from '@/Composables/useWhatsAppTicket';
import { PLUGIN_DOWNLOAD_URL } from '@/constants/printPlugin';

const props = defineProps({
    visible: Boolean,
    dataSource: Object,
    availableTemplates: Array,
});
const emit = defineEmits(['update:visible']);

const toast = useToast();
const { hasPermission } = usePermissions();
const canEditFavorites = computed(() => hasPermission('settings.templates.edit'));

// Ticket summary drawn inside the printer illustration.
const {
    preview,
    loading: previewLoading,
    error: previewError,
    context,
    load: loadPreview,
    reset: resetPreview,
} = usePrintPreview();

// Desktop plugin.
const {
    printers: pluginPrinters,
    selectedTicketPrinter,
    selectedLabelPrinter,
    isLoadingPrinters: isLoadingPluginPrinters,
    pluginError,
    fetchPrinters: fetchPluginPrinters,
    sendToPlugin,
} = usePrintPlugin();

// Web Bluetooth.
const {
    device: btDevice,
    savedDevice: btSavedDevice,
    hasSavedPrinter: btHasSavedPrinter,
    isScanning: btScanning,
    isConnecting: btConnecting,
    error: btError,
    isSupported: btSupported,
    isSecure: btSecure,
    isConnected: btIsConnected,
    scanAndConnect: btScanAndConnect,
    trySilentReconnect: btTrySilentReconnect,
    reconnect: btReconnect,
    sendRawCommands: btSendRaw,
    disconnect: btDisconnect,
} = useBluetoothPrinter();

// WhatsApp delivery.
const {
    enviarTicketWhatsApp,
    enviarAbonoWhatsApp,
    enviarOrderWhatsApp,
    enviarOrderPaymentWhatsApp,
} = useWhatsAppTicket();

const isMobile = computed(() => /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)
    || ('ontouchstart' in window && window.innerWidth < 1024));

// --- Modal state ---
// The mode that really printed last time is remembered, so a merchant with a
// paired Bluetooth printer keeps printing over Bluetooth on the next sale.
const PRINT_MODE_KEY = 'ezyPrintMode';
const savedPrintMode = localStorage.getItem(PRINT_MODE_KEY);

const printJobs = ref([]);
// The last mode that printed wins; when nothing was stored yet, a printer that
// is already paired in this browser means the merchant prints over Bluetooth.
const initialPrintMode = () => {
    if (isMobile.value) return 'bluetooth';
    if (savedPrintMode === 'bluetooth' || savedPrintMode === 'plugin') return savedPrintMode;

    return btHasSavedPrinter.value ? 'bluetooth' : 'plugin';
};
const printMode = ref(initialPrintMode());
const ticketStatus = ref('idle');
const hasPrinted = ref(false);
const isPrinting = ref(false);
const generalError = ref(null);
// The cash drawer is part of the normal sale flow, so it opens by default.
const openDrawer = ref(true);
const openKey = ref(0);
// Shared with the guide dialogs: one place to bump the published installer.
const pluginDownloadUrl = PLUGIN_DOWNLOAD_URL;

const isSetupVisible = ref(false);
const isPluginGuideVisible = ref(false);
const isHtmlPreviewVisible = ref(false);
const ticketHtml = ref('');
const htmlLoading = ref(false);

// Label offsets are stored per printer (desktop plugin only).
const labelOffsetX = ref(0);
const labelOffsetY = ref(0);

// --- WhatsApp state ---
const isSendingWhatsApp = ref(false);
const whatsappTicketData = ref(null);
const whatsappCustomerId = ref(null);
const whatsappPhone = ref('');
const whatsappPhoneError = ref(null);
// Number the document already has, used to skip an unnecessary save.
const whatsappStoredPhone = ref('');

/**
 * Pasted numbers may arrive with the country code, so only the national part is
 * kept: the row always shows ten digits next to the fixed +52.
 */
const normalizePhoneInput = normalizeMexicanPhone;

// The row always shows a 10 digit national number, the country code is fixed.
const whatsappPhoneDigits = computed({
    get: () => normalizePhoneInput(whatsappPhone.value),
    set: (value) => {
        whatsappPhone.value = normalizePhoneInput(value);
        whatsappPhoneError.value = null;
    },
});

const isAbono = computed(() => props.dataSource?.type === 'abono');
const isOrderPayment = computed(() => props.dataSource?.type === 'order_payment');

// Abonos print the document of their sale (or the customer card when the
// payment was applied to the general balance).
const printSource = computed(() => {
    if (isAbono.value || isOrderPayment.value) {
        return props.dataSource?.transaction_id
            ? { type: 'transaction', id: props.dataSource.transaction_id }
            : { type: 'customer', id: props.dataSource?.customer_id };
    }

    return { type: props.dataSource?.type, id: props.dataSource?.id };
});

const canSendWhatsApp = computed(() => !!context.value.canShareWhatsApp && !!props.dataSource);

const whatsappHint = computed(() => {
    const digits = whatsappPhoneDigits.value;

    // No placeholder copy: the row stays clean until there is a number to show.
    if (digits.length !== 10) return '';

    return `Se enviará al +52 ${digits.slice(0, 2)} ${digits.slice(2, 6)} ${digits.slice(6)}`;
});

// The stored customer phone is the starting point of the WhatsApp row.
watch(preview, (value) => {
    if (whatsappPhone.value) return;

    whatsappPhone.value = normalizePhoneInput(value?.customer?.phone);
});

// --- Print jobs ---
const addJob = (template) => {
    if (!template || printJobs.value.some((job) => job.template.id === template.id)) return;
    printJobs.value.push({ id: `job-${Date.now()}-${Math.random()}`, template, copies: 1 });
};

const removeJob = (index) => printJobs.value.splice(index, 1);

const updateCopies = ({ index, value }) => {
    const job = printJobs.value[index];
    if (!job) return;
    job.copies = Math.min(10, Math.max(1, Number(value) || 1));
};

const hasTicketJobs = computed(() => printJobs.value.some((job) => job.template.type === 'ticket_venta'));
const hasLabelJobs = computed(() => printJobs.value.some((job) => job.template.type === 'etiqueta'));

// Mobile browsers without Web Bluetooth (iOS/Safari) print from the HTML preview.
const needsBtFallback = computed(() => isMobile.value && (!btSupported.value || !btSecure.value));

const canPrint = computed(() => {
    if (printJobs.value.length === 0) return false;

    if (printMode.value === 'bluetooth') {
        return needsBtFallback.value || btIsConnected();
    }

    const ticketsReady = !hasTicketJobs.value || !!selectedTicketPrinter.value;
    const labelsReady = !hasLabelJobs.value || !!selectedLabelPrinter.value;

    return ticketsReady && labelsReady;
});

const printerTitle = computed(() => (printMode.value === 'bluetooth'
    ? 'Impresora Bluetooth'
    : 'Impresora del plugin'));

// Name of the device that will actually receive the job (null when there is none).
const printerTarget = computed(() => {
    if (printMode.value === 'bluetooth') {
        if (needsBtFallback.value) return 'Vista previa del navegador';

        return btIsConnected() ? btDevice.value?.name ?? 'Bluetooth' : null;
    }

    if (isLoadingPluginPrinters.value) return null;

    return selectedTicketPrinter.value ?? selectedLabelPrinter.value ?? null;
});

const printerSummary = computed(() => {
    if (printMode.value === 'bluetooth') {
        if (needsBtFallback.value) return 'Se imprimirá desde la vista previa';

        if (btIsConnected()) return btDevice.value?.name ?? 'Conectada';

        // The paired printer is named even when it has to be reconnected.
        return btSavedDevice.value?.name
            ? `${btSavedDevice.value.name} · sin conectar`
            : 'Sin conectar';
    }

    if (isLoadingPluginPrinters.value) return 'Buscando impresoras…';

    return printerTarget.value ?? 'Sin impresoras detectadas';
});

// The illustration mirrors the job that is about to be printed: ticket first.
const illustrationJob = computed(() => printJobs.value.find((job) => job.template.type === 'ticket_venta')
    ?? printJobs.value[0]
    ?? null);

// Templates carry their own roll, so the deck repeats 58 mm or 80 mm for real.
const paperWidth = computed(() => (illustrationJob.value?.template?.content?.config?.paperWidth === '58mm'
    ? '58mm'
    : '80mm'));

// The deck names the printer that will receive the job, never a brand.
const printerDeckName = computed(() => {
    if (printMode.value === 'plugin' && isLoadingPluginPrinters.value) return 'Buscando impresoras…';

    if (printerTarget.value) return printerTarget.value;

    return printMode.value === 'bluetooth' ? 'Sin impresora conectada' : 'Sin impresora seleccionada';
});

// Status light of the printer row: green when ready, orange when it needs work.
const printerLed = computed(() => {
    if (printMode.value === 'bluetooth') {
        if (needsBtFallback.value || btIsConnected()) return 'ready';

        return 'warning';
    }

    if (isLoadingPluginPrinters.value) return 'idle';
    if (pluginError.value) return 'warning';

    return (pluginPrinters.value?.length ?? 0) > 0 ? 'ready' : 'warning';
});

// The plugin is installed but closed (or reports no printers at all).
const showPluginNotice = computed(() => printMode.value === 'plugin'
    && !isLoadingPluginPrinters.value
    && ((pluginPrinters.value?.length ?? 0) === 0 || !!pluginError.value));


// Grouped into two objects so the setup dialog keeps a small API.
const bluetoothState = computed(() => ({
    deviceName: btDevice.value?.name ?? null,
    savedName: btSavedDevice.value?.name ?? null,
    connected: btIsConnected(),
    scanning: btScanning.value,
    connecting: btConnecting.value,
    error: btError.value,
    supported: btSupported.value,
    secure: btSecure.value,
}));

const pluginState = computed(() => ({
    printers: pluginPrinters.value,
    ticketPrinter: selectedTicketPrinter.value,
    labelPrinter: selectedLabelPrinter.value,
    loading: isLoadingPluginPrinters.value,
    error: pluginError.value,
}));

// --- Label offsets (desktop plugin only) ---
const loadOffsetsForPrinter = (printerName) => {
    if (!printerName) {
        labelOffsetX.value = 0;
        labelOffsetY.value = 0;

        return;
    }

    try {
        const saved = JSON.parse(localStorage.getItem(`printer_offset_${printerName}`));

        labelOffsetX.value = Number(saved?.x ?? 0);
        labelOffsetY.value = Number(saved?.y ?? 0);
    } catch (e) {
        labelOffsetX.value = 0;
        labelOffsetY.value = 0;
    }
};

const saveCurrentLabelOffsets = () => {
    if (!selectedLabelPrinter.value) return;

    localStorage.setItem(`printer_offset_${selectedLabelPrinter.value}`, JSON.stringify({
        x: labelOffsetX.value,
        y: labelOffsetY.value,
    }));
};

watch([labelOffsetX, labelOffsetY], saveCurrentLabelOffsets);
watch(selectedLabelPrinter, (printerName) => loadOffsetsForPrinter(printerName));
// --- Printing ---
const printViaPlugin = async () => {
    for (const job of printJobs.value) {
        const printer = job.template.type === 'ticket_venta'
            ? selectedTicketPrinter.value
            : selectedLabelPrinter.value;

        for (let copy = 0; copy < job.copies; copy++) {
            const payload = {
                template_id: job.template.id,
                data_source_type: printSource.value.type,
                data_source_id: printSource.value.id,
            };

            if (job.template.type === 'etiqueta') {
                payload.offset_x = labelOffsetX.value;
                payload.offset_y = labelOffsetY.value;
            }

            if (job.template.type === 'ticket_venta') {
                payload.open_drawer = openDrawer.value;
            }

            const { data } = await axios.post(route('print.payload'), payload);

            await sendToPlugin(printer, data.operations, data.paperWidth);
        }
    }
};

const printViaBluetooth = async () => {
    for (const job of printJobs.value) {
        // The server rasterizes the ticket for this payload, so it is asked for
        // once and handed to the printer as many times as copies were requested.
        const { data } = await axios.post(route('print.bluetooth-payload'), {
            template_id: job.template.id,
            data_source_type: printSource.value.type,
            data_source_id: printSource.value.id,
            open_drawer: openDrawer.value,
        });

        if (!data?.commands_base64 || data.commands_base64.length < 10) {
            throw new Error(`La plantilla "${job.template.name}" no generó contenido para imprimir.`);
        }

        for (let copy = 0; copy < job.copies; copy++) {
            await btSendRaw(data.commands_base64);
        }
    }
};

/**
 * Printing is always manual: opening the modal only previews the ticket.
 */
const print = async () => {
    if (printJobs.value.length === 0 || isPrinting.value) return;

    generalError.value = null;
    pluginError.value = null;

    // Browsers without Web Bluetooth print the ticket from the HTML preview.
    if (printMode.value === 'bluetooth' && needsBtFallback.value) {
        await openTicketPreview();

        return;
    }

    if (!canPrint.value) {
        generalError.value = 'Selecciona la plantilla y la impresora antes de imprimir.';

        return;
    }

    isPrinting.value = true;
    ticketStatus.value = 'printing';

    try {
        if (printMode.value === 'bluetooth') {
            await printViaBluetooth();
        } else {
            await printViaPlugin();
        }

        ticketStatus.value = 'printed';
        hasPrinted.value = true;
        // The mode that worked is the one the next dialog opens with, so a
        // printer on Bluetooth never falls back to the plugin by itself.
        localStorage.setItem(PRINT_MODE_KEY, printMode.value);
        // The dialog closes itself once the ticket has fed out.
        scheduleAutoClose();
    } catch (e) {
        ticketStatus.value = 'error';
        generalError.value = e.message || 'No se pudo imprimir el ticket.';
        toast.add({
            severity: 'error',
            summary: 'Error de impresión',
            detail: generalError.value,
            life: 6000,
        });
    } finally {
        isPrinting.value = false;
    }
};

const reprint = () => {
    ticketStatus.value = 'idle';
    print();
};

// --- HTML preview (AirPrint / download) ---
const openTicketPreview = async () => {
    if (printJobs.value.length === 0) return;

    isHtmlPreviewVisible.value = true;
    htmlLoading.value = true;
    ticketHtml.value = '';

    try {
        const { data } = await axios.post(route('print.ticket-html'), {
            template_id: printJobs.value[0].template.id,
            data_source_type: printSource.value.type,
            data_source_id: printSource.value.id,
        });

        ticketHtml.value = data.html;
    } catch (e) {
        isHtmlPreviewVisible.value = false;
        generalError.value = 'No se pudo generar la vista previa del ticket.';
        toast.add({ severity: 'error', summary: 'Error', detail: generalError.value, life: 5000 });
    } finally {
        htmlLoading.value = false;
    }
};

const printViaAirPrint = () => {
    if (!ticketHtml.value) return;

    const printWindow = window.open('', '_blank', 'width=320,height=600');

    if (!printWindow) {
        toast.add({
            severity: 'warn',
            summary: 'Ventana bloqueada',
            detail: 'Permite las ventanas emergentes para imprimir el ticket.',
            life: 5000,
        });

        return;
    }

    printWindow.document.write(ticketHtml.value);
    printWindow.document.close();
    printWindow.focus();
    printWindow.onload = () => {
        printWindow.print();
        printWindow.onafterprint = () => printWindow.close();
    };

    setTimeout(() => {
        printWindow.print();
        printWindow.onafterprint = () => printWindow.close();
    }, 800);
};

const downloadHtml = () => {
    if (!ticketHtml.value) return;

    const blob = new Blob([ticketHtml.value], { type: 'text/html' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `ticket-${printSource.value.type}-${printSource.value.id}.html`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
};

const openCashDrawer = async () => {
    if (printMode.value !== 'plugin' || !selectedTicketPrinter.value) {
        toast.add({
            severity: 'warn',
            summary: 'Sin impresora',
            detail: 'Configura una impresora de tickets con el plugin para abrir el cajón.',
            life: 5000,
        });

        return;
    }

    try {
        await sendToPlugin(selectedTicketPrinter.value, [{ nombre: 'AbrirCajon', argumentos: [] }], '80mm');
        toast.add({ severity: 'success', summary: 'Cajón abierto', detail: 'Se envió la instrucción a la impresora.', life: 3000 });
    } catch (e) {
        toast.add({ severity: 'error', summary: 'No se pudo abrir el cajón', detail: e.message, life: 6000 });
    }
};
// --- WhatsApp ---
/**
 * Remembers the number the document already has and only pre-fills the field
 * when it is empty: a number the cashier just typed is never overwritten by the
 * stored phone of the customer.
 */
const applyStoredPhone = (phone) => {
    whatsappStoredPhone.value = normalizePhoneInput(phone);

    if (whatsappPhone.value) return;

    whatsappPhone.value = normalizePhoneInput(phone);
};

const fetchWhatsAppTicket = async () => {
    if (whatsappTicketData.value) return whatsappTicketData.value;

    if (['abono', 'order_payment'].includes(props.dataSource.type)) {
        // The ticket payload already comes from the backend.
        whatsappTicketData.value = props.dataSource.payload ?? null;
        whatsappCustomerId.value = props.dataSource.customer_id || null;
        applyStoredPhone(props.dataSource.customer_phone || preview.value?.customer?.phone);

        return whatsappTicketData.value;
    }

    const { data } = await axios.post(route('print.whatsapp-ticket'), {
        data_source_type: props.dataSource.type,
        data_source_id: props.dataSource.id,
    });

    whatsappTicketData.value = data.ticket ?? null;
    whatsappCustomerId.value = data.customer_id || null;
    applyStoredPhone(data.customer_phone || preview.value?.customer?.phone);

    return whatsappTicketData.value;
};

const handleSendWhatsApp = async () => {
    if (!props.dataSource || isSendingWhatsApp.value) return;

    whatsappPhoneError.value = null;

    // Validated before the request: the typed number cannot be lost meanwhile.
    const phone = whatsappPhoneDigits.value;

    if (phone.length !== 10) {
        whatsappPhoneError.value = 'Ingresa un número de 10 dígitos.';

        return;
    }

    isSendingWhatsApp.value = true;

    try {
        const ticket = await fetchWhatsAppTicket();

        if (!ticket) {
            toast.add({
                severity: 'warn',
                summary: 'Sin datos',
                detail: 'No se encontró un ticket para enviar por WhatsApp.',
                life: 4000,
            });

            return;
        }

        // Only save the number when the sale has a customer and it really changed.
        if (whatsappCustomerId.value && phone !== whatsappStoredPhone.value) {
            await axios.post(route('customers.phone', whatsappCustomerId.value), { phone });
        }

        openWhatsAppWithTicket(phone);
    } catch (e) {
        whatsappPhoneError.value = e.response?.data?.errors?.phone?.[0]
            ?? e.response?.data?.message
            ?? 'No se pudo enviar el ticket por WhatsApp.';
    } finally {
        isSendingWhatsApp.value = false;
    }
};

const openWhatsAppWithTicket = (phone) => {
    // The builder follows the real ticket kind, so forwarded orders keep theirs.
    const kind = whatsappTicketData.value?.kind;
    let windowRef;

    if (kind === 'abono') {
        windowRef = enviarAbonoWhatsApp(phone, whatsappTicketData.value);
    } else if (kind === 'order_payment') {
        windowRef = enviarOrderPaymentWhatsApp(phone, whatsappTicketData.value);
    } else if (kind === 'order') {
        windowRef = enviarOrderWhatsApp(phone, whatsappTicketData.value);
    } else {
        windowRef = enviarTicketWhatsApp(phone, whatsappTicketData.value);
    }

    if (!windowRef) {
        toast.add({
            severity: 'warn',
            summary: 'Ventana bloqueada',
            detail: 'Permite las ventanas emergentes para abrir WhatsApp.',
            life: 5000,
        });
    }
};

// --- Templates ---
const evaluateAutoSelection = () => {
    if (!props.visible || printJobs.value.length > 0) return;

    const templates = props.availableTemplates ?? [];

    if (templates.length === 0) return;

    // Preselect the favourite templates, or the first one when none is marked.
    const favorites = templates.filter((template) => template.is_default);
    (favorites.length > 0 ? favorites : [templates[0]]).forEach(addJob);
};

const toggleDefaultTemplate = (template) => {
    router.patch(route('print-templates.toggle-default', template.id), {}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            toast.add({
                severity: 'success',
                summary: 'Configuración actualizada',
                detail: template.is_default
                    ? 'Se removió la auto-selección'
                    : 'Plantilla marcada para auto-selección',
                life: 2000,
            });
        },
        onError: () => {
            toast.add({ severity: 'error', summary: 'Error', detail: 'No se pudo actualizar la plantilla', life: 3000 });
        },
    });
};

// --- Open / close ---
// The dialog closes itself once the ticket is printed, so the cashier goes back
// to the sale without an extra click. The delay lets the paper finish feeding.
const AUTO_CLOSE_DELAY = 1800;
let autoCloseTimer = null;

// The paper feed only starts once the dialog is painted. If it started while the
// window was still being drawn, the sheet appeared half fed and then jumped: that
// jump was the flicker reported on opening.
const PAPER_ARM_DELAY = 140;
const paperArmed = ref(false);
let paperArmTimer = null;

const clearPaperArm = () => {
    if (paperArmTimer === null) return;

    clearTimeout(paperArmTimer);
    paperArmTimer = null;
};

const armPaper = () => {
    clearPaperArm();
    paperArmed.value = false;

    paperArmTimer = setTimeout(() => {
        paperArmTimer = null;
        paperArmed.value = true;
    }, PAPER_ARM_DELAY);
};

const clearAutoClose = () => {
    if (autoCloseTimer === null) return;

    clearTimeout(autoCloseTimer);
    autoCloseTimer = null;
};

const scheduleAutoClose = () => {
    clearAutoClose();

    autoCloseTimer = setTimeout(() => {
        autoCloseTimer = null;
        closeModal();
    }, AUTO_CLOSE_DELAY);
};

// --- Printer selection on open ---
/**
 * Reconnects the printer that is already paired, without asking again: the
 * dialog opens pointing at it instead of showing "sin conectar".
 */
const reconnectBluetooth = async () => {
    if (btIsConnected()) return;

    await btTrySilentReconnect();
};

/**
 * Picks the printer that will receive the job when the dialog opens.
 *
 * Mobile always prints over Bluetooth. On desktop the last mode that really
 * printed wins, and when the plugin is not answering the paired Bluetooth
 * printer takes over instead of leaving the ticket unprintable.
 */
const selectPrintTarget = async () => {
    if (isMobile.value) {
        printMode.value = 'bluetooth';
        reconnectBluetooth();

        return;
    }

    if (printMode.value === 'bluetooth') {
        reconnectBluetooth();
    }

    await fetchPluginPrinters();
    loadOffsetsForPrinter(selectedLabelPrinter.value);

    if (printMode.value === 'plugin' && pluginError.value && btHasSavedPrinter.value) {
        printMode.value = 'bluetooth';
        reconnectBluetooth();
    }
};

// The saved-printer lookup finishes after the dialog is already open (it asks
// the browser, not localStorage). When the merchant never stored a mode, a
// printer seen there is enough to make Bluetooth the target of this ticket.
watch(btHasSavedPrinter, (hasSavedPrinter) => {
    if (!hasSavedPrinter || savedPrintMode || !props.visible) return;
    if (printMode.value === 'bluetooth') return;

    printMode.value = 'bluetooth';
    reconnectBluetooth();
});

const closeModal = () => {
    // A pending auto close must not reach the next ticket.
    clearAutoClose();
    clearPaperArm();
    paperArmed.value = false;
    emit('update:visible', false);
    printJobs.value = [];
    resetPreview();
    ticketStatus.value = 'idle';
    hasPrinted.value = false;
    generalError.value = null;
    whatsappPhoneError.value = null;
    // A new sale always starts from the customer stored phone.
    whatsappTicketData.value = null;
    whatsappCustomerId.value = null;
    whatsappStoredPhone.value = '';
    whatsappPhone.value = '';
};

onBeforeUnmount(() => {
    clearAutoClose();
    clearPaperArm();
});

watch(() => props.visible, (isVisible) => {
    if (!isVisible) return;

    clearAutoClose();
    generalError.value = null;
    pluginError.value = null;
    btError.value = null;
    ticketStatus.value = 'idle';
    hasPrinted.value = false;
    // Every new ticket starts with the drawer enabled.
    openDrawer.value = true;
    isSetupVisible.value = false;
    isHtmlPreviewVisible.value = false;
    ticketHtml.value = '';
    // WhatsApp always starts from the customer stored phone.
    whatsappPhoneError.value = null;
    whatsappTicketData.value = null;
    whatsappCustomerId.value = null;
    whatsappStoredPhone.value = '';
    whatsappPhone.value = '';
    // Restarts the sheet feed of the illustration, from a clean frame.
    openKey.value += 1;
    armPaper();

    loadPreview(props.dataSource);
    evaluateAutoSelection();
    selectPrintTarget();
}, { immediate: true });

watch(() => props.availableTemplates, () => evaluateAutoSelection(), { deep: true, immediate: true });

// --- Header menu ---
const menu = ref(null);
const toggleMenu = (event) => menu.value?.toggle(event);

const menuItems = computed(() => [
    {
        label: 'Reimprimir',
        icon: 'pi pi-replay',
        disabled: !canPrint.value || isPrinting.value,
        command: reprint,
    },
    {
        label: 'Ver ticket completo',
        icon: 'pi pi-eye',
        disabled: printJobs.value.length === 0,
        command: openTicketPreview,
    },
    { separator: true },
    {
        label: 'Abrir cajón',
        icon: 'pi pi-inbox',
        disabled: printMode.value !== 'plugin' || !selectedTicketPrinter.value,
        command: openCashDrawer,
    },
]);

// --- Printing modes ---
const useBluetoothMode = () => {
    printMode.value = 'bluetooth';
    isSetupVisible.value = true;
};

// --- Footer actions ---
const primaryAction = computed(() => {
    if (hasPrinted.value) {
        return {
            label: context.value.secondaryLabel,
            icon: 'pi pi-arrow-right',
            hint: 'Cerrar esta ventana',
            kbd: 'Enter',
            disabled: false,
            loading: false,
            run: closeModal,
        };
    }

    return {
        label: 'Imprimir ticket',
        icon: 'pi pi-print',
        hint: canPrint.value ? 'Todo listo para imprimir' : 'Revisa la plantilla y la impresora',
        kbd: canPrint.value ? 'Enter' : null,
        disabled: !canPrint.value,
        loading: isPrinting.value,
        run: print,
    };
});

const secondaryAction = computed(() => (hasPrinted.value
    ? {
        label: 'Reimprimir',
        icon: 'pi pi-replay',
        disabled: !canPrint.value,
        run: reprint,
    }
    : {
        label: context.value.secondaryLabel,
        icon: context.value.secondaryIcon,
        disabled: false,
        run: closeModal,
    }));

// Enter runs the primary action, except while typing in the WhatsApp field.
const onEnter = (event) => {
    const tag = event?.target?.tagName?.toLowerCase();

    if (['input', 'textarea', 'select', 'button', 'a'].includes(tag)) return;

    primaryAction.value.run();
};
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        :draggable="false"
        :closable="false"
        :style="{ width: '34rem' }"
        :breakpoints="{ '640px': '95vw' }"
        :pt="{
            root: { class: '!overflow-hidden !rounded-3xl' },
            header: { class: '!px-5 !pb-1 !pt-4' },
            content: { class: '!px-5 !pb-2 !pt-0' },
            footer: { class: '!flex !flex-col !px-5 !pb-4 !pt-2' },
        }"
        @update:visible="closeModal"
    >
        <template #header>
            <div class="flex w-full items-center justify-between gap-2">
                <div class="flex min-w-0 flex-col">
                    <h3 class="m-0 text-base font-semibold text-gray-900 dark:text-white">Impresión</h3>
                    <p class="m-0 truncate text-xs text-gray-500">{{ context.title }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-0.5">
                    <Button
                        icon="pi pi-ellipsis-h"
                        text
                        rounded
                        severity="secondary"
                        class="!size-8 !p-0"
                        v-tooltip.bottom="'Más opciones'"
                        @click="toggleMenu"
                    />
                    <Button
                        icon="pi pi-times"
                        text
                        rounded
                        severity="secondary"
                        class="!size-8 !p-0"
                        v-tooltip.bottom="'Cerrar'"
                        @click="closeModal"
                    />
                </div>
            </div>
        </template>

        <div class="flex flex-col gap-3" @keydown.enter="onEnter">
            <!-- The ticket leaves the printer slot once the dialog is on screen -->
            <ReceiptPaper
                :key="openKey"
                :preview="preview"
                :context="context"
                :status="ticketStatus"
                :loading="previewLoading"
                :error="previewError"
                :printer-name="printerDeckName"
                :paper-width="paperWidth"
                :armed="paperArmed"
            />

            <!-- Controls: templates, printer and WhatsApp delivery -->
            <div class="flex flex-col gap-2.5">
                <div
                    class="overflow-hidden rounded-3xl border border-gray-200 bg-white dark:border-[#3a3a3a] dark:bg-[#232323]"
                >
                    <TemplatePickerPopover
                        :templates="availableTemplates ?? []"
                        :jobs="printJobs"
                        :can-edit-favorites="canEditFavorites"
                        @add="addJob"
                        @remove="removeJob"
                        @update-copies="updateCopies"
                        @toggle-default="toggleDefaultTemplate"
                    />

                    <PluginMissingNotice
                        v-if="showPluginNotice"
                        class="m-2"
                        :download-url="pluginDownloadUrl"
                        :allow-bluetooth="btSupported && btSecure"
                        @guide="isPluginGuideVisible = true"
                        @use-bluetooth="useBluetoothMode"
                    />

                    <div class="mx-3 border-t border-gray-200 dark:border-[#3a3a3a]" />

                    <PrinterPickerRow
                        :title="printerTitle"
                        :summary="printerSummary"
                        :status="printerLed"
                        @select="isSetupVisible = true"
                    />
                </div>

                <WhatsAppShareRow
                    v-if="canSendWhatsApp"
                    v-model:phone="whatsappPhoneDigits"
                    :hint="whatsappHint"
                    :error="whatsappPhoneError"
                    :loading="isSendingWhatsApp"
                    @send="handleSendWhatsApp"
                />

                <Message v-if="generalError" severity="error" variant="simple" size="small">
                    {{ generalError }}
                </Message>
            </div>

        </div>

        <template #footer>
            <div class="flex w-full flex-col gap-1.5">
                <Button
                    autofocus
                    :loading="primaryAction.loading"
                    :disabled="primaryAction.disabled"
                    :pt="{
                        root: { class: '!w-full !justify-center !rounded-full !py-3' },
                    }"
                    @click="primaryAction.run()"
                >
                    <span class="flex items-center gap-2">
                        <i :class="primaryAction.icon" class="!text-sm" />
                        <span class="text-sm font-semibold">{{ primaryAction.label }}</span>
                        <kbd
                            v-if="primaryAction.kbd"
                            class="rounded-md border border-white/30 bg-white/15 px-1.5 text-3xs font-bold uppercase tracking-wider"
                        >
                            {{ primaryAction.kbd }}
                        </kbd>
                    </span>
                </Button>

                <div class="flex items-center justify-between gap-2">
                    <p class="m-0 text-2xs leading-snug text-gray-500">
                        {{ primaryAction.hint }}
                    </p>
                    <Button
                        :label="secondaryAction.label"
                        :icon="secondaryAction.icon"
                        text
                        severity="secondary"
                        :disabled="secondaryAction.disabled"
                        :pt="{
                            root: { class: '!shrink-0 !rounded-full !px-2' },
                            label: { class: '!text-xs' },
                        }"
                        @click="secondaryAction.run()"
                    />
                </div>
            </div>
        </template>
    </Dialog>

    <Menu ref="menu" :model="menuItems" popup :pt="{ root: { class: '!p-1' } }" />

    <PrinterSetupDialog
        :visible="isSetupVisible"
        :mode="printMode"
        :is-mobile="isMobile"
        :bluetooth="bluetoothState"
        :plugin="pluginState"
        :has-ticket-jobs="hasTicketJobs"
        :has-label-jobs="hasLabelJobs"
        :label-offset-x="labelOffsetX"
        :label-offset-y="labelOffsetY"
        :open-drawer="openDrawer"
        :download-url="pluginDownloadUrl"
        @update:visible="isSetupVisible = $event"
        @update:mode="printMode = $event"
        @update:ticket-printer="selectedTicketPrinter = $event"
        @update:label-printer="selectedLabelPrinter = $event"
        @update:label-offset-x="labelOffsetX = $event"
        @update:label-offset-y="labelOffsetY = $event"
        @update:open-drawer="openDrawer = $event"
        @scan="btScanAndConnect"
        @reconnect="btReconnect"
        @disconnect="btDisconnect"
        @refresh="fetchPluginPrinters"
        @show-guide="isPluginGuideVisible = true"
    />

    <TicketHtmlPreviewDialog
        :visible="isHtmlPreviewVisible"
        :html="ticketHtml"
        :loading="htmlLoading"
        @update:visible="isHtmlPreviewVisible = $event"
        @print="printViaAirPrint"
        @download="downloadHtml"
    />

    <!-- Guided help: printing plugin installation -->
    <PrintPluginGuideDialog v-model:visible="isPluginGuideVisible" :download-url="pluginDownloadUrl" />
</template>

