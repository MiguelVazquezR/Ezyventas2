<script setup>
import { computed } from 'vue';
import { resolveSampleText } from '@/Support/printing/ticketSamples';
import {
    columnItems,
    sampleQuoteBreakdown,
    sampleQuoteRows,
} from '@/Pages/Template/Partials/documentElements';

/**
 * Draws one block of a quote or a service receipt the way `Quote/Print.vue`
 * prints it: the rich text is the same HTML with its variables resolved, the
 * concept table repeats the columns of the print view, a signature is a line
 * with its label and a columns block lays out its own text or signatures. The
 * sample data makes the preview read like a real document instead of a page
 * full of placeholders.
 */
const props = defineProps({
    element: { type: Object, required: true },
});

const data = computed(() => props.element?.data ?? {});

const rows = computed(() => sampleQuoteRows());

const breakdown = computed(() => sampleQuoteBreakdown());

const currency = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);

const richText = computed(() => resolveSampleText(data.value.content));

const sampleText = (html) => resolveSampleText(html);

/** Columns of the block, with the old two-column template already normalized. */
const columns = computed(() => columnItems(props.element));

/**
 * Tailwind class of an alignment. Written as full literals so the classes exist
 * in the bundle; a template literal such as `items-${align}` would be purged.
 */
const alignmentClass = (align) =>
    ({ start: 'items-start', center: 'items-center', end: 'items-end' })[align] ?? 'items-center';
</script>

<template>
    <!-- Rich text: the same HTML the document prints -->
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div v-if="element.type === 'rich_text'" class="prose max-w-none break-words text-sm" v-html="richText"></div>

    <!-- Concept table: the columns of the print view, with sample prices -->
    <div v-else-if="element.type === 'quote_table'" class="w-full">
        <table class="w-full border-collapse text-xs">
            <thead>
                <tr :style="{ backgroundColor: data.headerColor, color: data.headerTextColor }">
                    <th v-if="data.showImages" class="w-10 border-b p-1 text-center">Img</th>
                    <th class="w-12 border-b p-1 text-center">Cant.</th>
                    <th class="border-b p-1 text-left">Descripción</th>
                    <th class="w-20 border-b p-1 text-right">P. unit.</th>
                    <th class="w-20 border-b p-1 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, index) in rows" :key="index" class="border-b border-gray-200">
                    <td v-if="data.showImages" class="p-1 text-center">
                        <div class="mx-auto size-8 rounded bg-gray-200"></div>
                    </td>
                    <td class="p-1 text-center">{{ row.quantity }}</td>
                    <td class="p-1">
                        <span class="font-medium">Producto: {{ row.description }}</span>
                    </td>
                    <td class="p-1 text-right">{{ currency(row.unitPrice) }}</td>
                    <td class="p-1 text-right">{{ currency(row.lineTotal) }}</td>
                </tr>
            </tbody>
        </table>

        <div v-if="data.showBreakdown !== false" class="mt-2 flex justify-end border-t border-gray-200 pt-1 text-xs">
            <div class="w-40 space-y-1 text-right">
                <div class="flex justify-between"><span class="text-gray-500">Subtotal:</span>
                    <span>{{ currency(breakdown.subtotal) }}</span>
                </div>
                <div class="flex justify-between"><span class="text-gray-500">Impuestos:</span>
                    <span>{{ currency(breakdown.tax) }}</span>
                </div>
                <div class="flex justify-between font-bold"><span>Total:</span>
                    <span>{{ currency(breakdown.total) }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Columns: each cell holds a text or a signature -->
    <div v-else-if="element.type === 'columns' || element.type === 'columns_2'" class="flex items-stretch"
        :style="{ gap: data.gap }">
        <div v-for="(column, index) in columns" :key="index" class="min-w-0 flex-1">
            <div v-if="column.kind === 'signature'" class="flex flex-col" :class="alignmentClass(column.align)">
                <div class="mt-4 border-t border-black pt-1" :style="{ width: column.lineWidth || '100%' }"></div>
                <span class="mt-1 text-xs">{{ sampleText(column.label) }}</span>
            </div>
            <!-- eslint-disable-next-line vue/no-v-html -->
            <div v-else class="prose max-w-none break-words text-sm" v-html="sampleText(column.content)"></div>
        </div>
    </div>

    <!-- Separator -->
    <div v-else-if="element.type === 'separator'"
        :style="{ borderTop: `${data.height}px ${data.style} ${data.color}`, margin: `${data.margin} 0` }"></div>

    <!-- Blank space -->
    <div v-else-if="element.type === 'spacer'" :style="{ height: `${Number(data.height) || 0}px` }"></div>

    <!-- Signature -->
    <div v-else-if="element.type === 'signature'" class="mt-8 flex flex-col" :class="alignmentClass(data.align)">
        <div class="border-t border-black pt-1" :style="{ width: data.lineWidth }"></div>
        <span class="mt-1 text-xs">{{ sampleText(data.label) }}</span>
    </div>

    <!-- Image -->
    <div v-else-if="element.type === 'image'" :style="{ width: `${data.width}px` }">
        <img v-if="data.url" :src="data.url" alt="" class="block h-auto w-full" />
        <div v-else
            class="flex h-16 w-full items-center justify-center gap-1 rounded-md border border-dashed border-gray-400 bg-gray-50 text-3xs text-gray-500">
            <i class="pi pi-image !text-3xs" aria-hidden="true"></i> Sin imagen
        </div>
    </div>

    <!-- Shape -->
    <div v-else-if="element.type === 'shape'"
        :style="{
            width: `${data.width}px`,
            height: `${data.height}px`,
            backgroundColor: data.shapeType !== 'star' ? data.color : 'transparent',
            opacity: (Number(data.opacity) || 0) / 100,
            transform: `rotate(${Number(data.rotation) || 0}deg)`,
            borderRadius: data.shapeType === 'circle' ? '50%' : '0',
        }">
        <svg v-if="data.shapeType === 'star'" viewBox="0 0 24 24" class="h-full w-full"
            :style="{ fill: data.color }">
            <path
                d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
        </svg>
    </div>
</template>
