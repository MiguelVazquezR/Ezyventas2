<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import PrintPluginGuideDialog from '@/Components/Printing/PrintPluginGuideDialog.vue';
import PrinterSetupDialog from '@/Components/Printing/PrinterSetupDialog.vue';
import PrinterTicketAnimation from '@/Components/Printing/PrinterTicketAnimation.vue';
import PrintActionsRow from '@/Components/Printing/PrintActionsRow.vue';
import TemplatePickerPopover from '@/Components/Printing/TemplatePickerPopover.vue';
import TicketHtmlPreviewDialog from '@/Components/Printing/TicketHtmlPreviewDialog.vue';
import WhatsAppShareRow from '@/Components/Printing/WhatsAppShareRow.vue';
import { useBluetoothPrinter } from '@/Composables/useBluetoothPrinter';
import { usePermissions } from '@/Composables/usePermissions';
import { usePrintPlugin } from '@/Composables/usePrintPlugin';
import { usePrintPreview } from '@/Composables/usePrintPreview';
import { useWhatsAppTicket } from '@/Composables/useWhatsAppTicket';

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
    isScanning: btScanning,
    isConnecting: btConnecting,
    error: btError,
    isSupported: btSupported,
    isSecure: btSecure,
    isConnected: btIsConnected,
    scanAndConnect: btScanAndConnect,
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
const printJobs = ref([]);
const printMode = ref(isMobile.value ? 'bluetooth' : 'plugin');
const ticketStatus = ref('idle');
const hasPrinted = ref(false);
const isPrinting = ref(false);
const generalError = ref(null);
const openDrawer = ref(false);
const openKey = ref(0);
// Keep the version in sync with the installer in public/downloads.
const pluginDownloadUrl = '/downloads/ezy_plugin_v1.1.0.exe';

const isSetupVisible = ref(false);
const isPluginGuideVisible = ref(false);
const isHtmlPreviewVisible = ref(false);
const ticketHtml = ref('');
const htmlLoading = ref(false);

// Label offsets are stored per printer (desktop plugin only).
const labelOffsetX = ref(0);
const labelOffsetY = ref(0);

// --- WhatsApp state ---
const isWhatsAppModalVisible = ref(false);
const isSendingWhatsApp = ref(false);
const isSavingWhatsAppPhone = ref(false);
const whatsappTicketData = ref(null);
const whatsappCustomerId = ref(null);
const whatsappPhone = ref('');
const whatsappPhoneError = ref(null);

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
    const phone = preview.value?.customer?.phone;

    return phone ? `Se enviará al ${phone}` : 'Se pedirá el número del cliente.';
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

const printerSummary = computed(() => {
    if (printMode.value === 'bluetooth') {
        if (btIsConnected()) return btDevice.value?.name ?? 'Conectada';
        if (needsBtFallback.value) return 'Se imprimirá desde la vista previa';

        return 'Sin conectar';
    }

    if (isLoadingPluginPrinters.value) return 'Buscando impresoras…';

    return selectedTicketPrinter.value ?? selectedLabelPrinter.value ?? 'Sin impresoras detectadas';
});

// Grouped into two objects so the setup dialog keeps a small API.
const bluetoothState = computed(() => ({
    deviceName: btDevice.value?.name ?? null,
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
        for (let copy = 0; copy < job.copies; copy++) {
            const { data } = await axios.post(route('print.bluetooth-payload'), {
                template_id: job.template.id,
                data_source_type: printSource.value.type,
                data_source_id: printSource.value.id,
                open_drawer: openDrawer.value,
            });

            if (!data?.commands_base64 || data.commands_base64.length < 10) {
                throw new Error(`La plantilla "${job.template.name}" no generó contenido para imprimir.`);
            }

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
const handleSendWhatsApp = async () => {
    if (!props.dataSource) return;

    isSendingWhatsApp.value = true;
    whatsappPhoneError.value = null;

    try {
        let ticket = null;
        let customerPhone = null;
        let customerId = null;

        if (['abono', 'order_payment'].includes(props.dataSource.type)) {
            // The ticket payload already comes from the backend.
            ticket = props.dataSource.payload;
            customerPhone = props.dataSource.customer_phone || null;
            customerId = props.dataSource.customer_id || null;
        } else {
            const { data } = await axios.post(route('print.whatsapp-ticket'), {
                data_source_type: props.dataSource.type,
                data_source_id: props.dataSource.id,
            });

            ticket = data.ticket;
            customerPhone = data.customer_phone;
            customerId = data.customer_id;
        }

        if (!ticket) {
            toast.add({
                severity: 'warn',
                summary: 'Sin datos',
                detail: 'No se encontró un ticket para enviar por WhatsApp.',
                life: 4000,
            });

            return;
        }

        whatsappTicketData.value = ticket;
        whatsappCustomerId.value = customerId;

        if (customerPhone) {
            openWhatsAppWithTicket(customerPhone);

            return;
        }

        whatsappPhone.value = preview.value?.customer?.phone ?? '';
        isWhatsAppModalVisible.value = true;
    } catch (e) {
        toast.add({
            severity: 'error',
            summary: 'Error',
            detail: 'No se pudo generar el ticket para WhatsApp.',
            life: 5000,
        });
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

const submitWhatsAppPhone = async () => {
    if (!whatsappPhone.value.replace(/\D/g, '')) {
        whatsappPhoneError.value = 'Ingresa un número de teléfono.';

        return;
    }

    isSavingWhatsAppPhone.value = true;
    whatsappPhoneError.value = null;

    try {
        if (whatsappCustomerId.value) {
            await axios.post(route('customers.phone', whatsappCustomerId.value), {
                phone: whatsappPhone.value,
            });
        }

        isWhatsAppModalVisible.value = false;
        openWhatsAppWithTicket(whatsappPhone.value);
    } catch (e) {
        whatsappPhoneError.value = e.response?.data?.message || 'No se pudo guardar el teléfono.';
    } finally {
        isSavingWhatsAppPhone.value = false;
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
const closeModal = () => {
    emit('update:visible', false);
    printJobs.value = [];
    resetPreview();
    ticketStatus.value = 'idle';
    hasPrinted.value = false;
    generalError.value = null;
    isWhatsAppModalVisible.value = false;
    whatsappPhoneError.value = null;
};

watch(() => props.visible, (isVisible) => {
    if (!isVisible) return;

    generalError.value = null;
    pluginError.value = null;
    btError.value = null;
    ticketStatus.value = 'idle';
    hasPrinted.value = false;
    openDrawer.value = false;
    isSetupVisible.value = false;
    isHtmlPreviewVisible.value = false;
    ticketHtml.value = '';
    // Mobile devices always print over Bluetooth; desktop prefers the plugin.
    printMode.value = isMobile.value ? 'bluetooth' : 'plugin';
    // Restarts the ticket animation of the illustration.
    openKey.value += 1;

    loadPreview(props.dataSource);
    evaluateAutoSelection();

    if (!isMobile.value) {
        fetchPluginPrinters().then(() => loadOffsetsForPrinter(selectedLabelPrinter.value));
    }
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

// --- Footer actions ---
const primaryAction = computed(() => {
    if (hasPrinted.value) {
        return {
            label: context.value.secondaryLabel,
            icon: 'pi pi-arrow-right',
            hint: 'Cerrar esta ventana',
            disabled: false,
            run: closeModal,
        };
    }

    return {
        label: 'Imprimir ticket',
        icon: 'pi pi-print',
        hint: canPrint.value ? 'También puedes usar Enter' : 'Revisa plantilla e impresora',
        disabled: !canPrint.value,
        run: print,
    };
});

const secondaryAction = computed(() => (hasPrinted.value
    ? {
        label: 'Reimprimir',
        icon: 'pi pi-replay',
        hint: 'Enviar otra copia',
        disabled: !canPrint.value,
        run: reprint,
    }
    : {
        label: context.value.secondaryLabel,
        icon: context.value.secondaryIcon,
        hint: 'Seguir en esta pantalla',
        disabled: false,
        run: closeModal,
    }));

// Enter prints, except while typing in a field or after a finished print.
const onEnter = (event) => {
    const tag = event?.target?.tagName?.toLowerCase();

    if (['input', 'textarea', 'select'].includes(tag) || hasPrinted.value) return;

    print();
};
</script>

<template>
    <Dialog
        :visible="visible"
        modal
        :draggable="false"
        :style="{ width: '30rem' }"
        :breakpoints="{ '640px': '95vw' }"
        :pt="{
            root: { class: '!rounded-3xl !border !border-gray-100 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323]' },
            header: { class: '!px-5 !pb-2 !pt-4' },
            content: { class: '!px-5 !pb-3 !pt-0' },
            footer: { class: '!px-5 !pb-5 !pt-2' },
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

        <div class="space-y-3" @keydown.enter="onEnter">
            <PrinterTicketAnimation
                :key="openKey"
                :preview="preview"
                :context="context"
                :status="ticketStatus"
                :loading="previewLoading"
                :error="previewError"
            />

            <div class="rounded-2xl border border-gray-100 dark:border-[#3a3a3a]">
                <TemplatePickerPopover
                    :templates="availableTemplates ?? []"
                    :jobs="printJobs"
                    :can-edit-favorites="canEditFavorites"
                    @add="addJob"
                    @remove="removeJob"
                    @update-copies="updateCopies"
                    @toggle-default="toggleDefaultTemplate"
                />

                <div class="mx-3 border-t border-gray-100 dark:border-[#3a3a3a]" />

                <Button
                    severity="secondary"
                    text
                    class="w-full"
                    :pt="{
                        root: { class: '!w-full !justify-between !rounded-2xl !px-3 !py-2 hover:!bg-gray-50 dark:hover:!bg-[#262626]' },
                        label: { class: '!w-full' },
                    }"
                    @click="isSetupVisible = true"
                >
                    <span class="flex w-full items-center gap-2">
                        <i class="pi pi-cog !text-xs opacity-60" />
                        <span class="flex min-w-0 flex-col items-start">
                            <span class="text-xs font-semibold text-gray-700 dark:text-gray-200">
                                {{ printerTitle }}
                            </span>
                            <span class="truncate text-2xs font-normal text-gray-400">
                                {{ printerSummary }}
                            </span>
                        </span>
                        <i class="pi pi-chevron-right ml-auto !text-2xs opacity-50" />
                    </span>
                </Button>
            </div>

            <WhatsAppShareRow
                v-if="canSendWhatsApp"
                :hint="whatsappHint"
                :loading="isSendingWhatsApp"
                @send="handleSendWhatsApp"
            />

            <Message v-if="generalError" severity="error" variant="simple" size="small">
                {{ generalError }}
            </Message>
        </div>

        <template #footer>
            <PrintActionsRow
                :primary-label="primaryAction.label"
                :primary-icon="primaryAction.icon"
                :primary-hint="primaryAction.hint"
                :primary-loading="isPrinting"
                :primary-disabled="primaryAction.disabled"
                :secondary-label="secondaryAction.label"
                :secondary-icon="secondaryAction.icon"
                :secondary-hint="secondaryAction.hint"
                :secondary-disabled="secondaryAction.disabled"
                @primary="primaryAction.run()"
                @secondary="secondaryAction.run()"
            />
        </template>
    </Dialog>

    <Menu
        ref="menu"
        :model="menuItems"
        popup
        :pt="{
            root: { class: '!rounded-2xl !border !border-gray-100 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323] !p-1' },
            item: { class: '!rounded-xl' },
        }"
    />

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

    <!-- Phone of the customer, only when the sale has no number yet -->
    <Dialog
        v-model:visible="isWhatsAppModalVisible"
        modal
        header="Teléfono del cliente"
        :style="{ width: '26rem' }"
        :breakpoints="{ '640px': '95vw' }"
        :pt="{
            root: { class: '!rounded-3xl !border !border-gray-100 dark:!border-[#3a3a3a] !bg-white dark:!bg-[#232323]' },
            header: { class: '!px-5 !pb-2 !pt-5' },
            content: { class: '!px-5 !pb-4 !pt-2' },
            footer: { class: '!px-5 !pb-5 !pt-0' },
        }"
    >
        <div class="flex flex-col gap-3">
            <p class="m-0 text-sm text-gray-600 dark:text-gray-300">
                <template v-if="whatsappCustomerId">
                    Este cliente no tiene teléfono registrado. Agrégalo para enviarle el ticket; se guardará en su ficha.
                </template>
                <template v-else>
                    Esta venta no tiene un cliente asociado. Ingresa el teléfono al que deseas enviar el ticket.
                </template>
            </p>

            <div class="flex flex-col gap-1.5">
                <label class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">Teléfono *</label>
                <InputText
                    v-model="whatsappPhone"
                    placeholder="Ej. 33 1234 5678"
                    class="w-full"
                    :pt="{ root: { class: '!rounded-2xl !border-gray-100 !bg-gray-50 dark:!border-[#3a3a3a] dark:!bg-[#1a1a1a]' } }"
                />
                <Message v-if="whatsappPhoneError" severity="error" variant="simple" size="small">
                    {{ whatsappPhoneError }}
                </Message>
            </div>
        </div>

        <template #footer>
            <Button
                label="Cancelar"
                text
                severity="secondary"
                @click="isWhatsAppModalVisible = false"
            />
            <Button
                :label="whatsappCustomerId ? 'Guardar y enviar' : 'Enviar'"
                icon="pi pi-whatsapp"
                severity="success"
                :loading="isSavingWhatsAppPhone"
                :pt="{ root: { class: '!rounded-full' } }"
                @click="submitWhatsAppPhone"
            />
        </template>
    </Dialog>

    <!-- Guided help: printing plugin installation -->
    <PrintPluginGuideDialog v-model:visible="isPluginGuideVisible" :download-url="pluginDownloadUrl" />
</template>
