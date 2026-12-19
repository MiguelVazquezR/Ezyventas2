/**
 * Shared PrimeVue pass-through configurations for the listing screens.
 *
 * Only layout concerns live here (density, alignment, typography scale). Colors,
 * borders, radii and shapes stay untouched so every component renders with the
 * PrimeVue defaults that the Ezyventas preset already maps to the design tokens.
 */

export const dataTablePt = {
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-2xs uppercase tracking-widest font-bold py-3.5 px-4' },
    bodyRow: { class: 'transition-colors text-sm group' },
    bodyCell: { class: 'py-3.5 px-4' },
    paginator: { root: { class: 'p-3' } },
};

export const compactDataTablePt = {
    root: { class: 'overflow-hidden' },
    headerCell: { class: 'text-3xs uppercase tracking-widest font-bold py-3 px-3' },
    bodyRow: { class: 'transition-colors text-xs group' },
    bodyCell: { class: 'py-3 px-3' },
};

export const menuPt = {
    root: { class: '!p-2' },
    content: { class: '!transition-colors' },
    label: { class: 'text-sm font-medium' },
    icon: { class: '!text-sm mr-3' },
};

export const tagPt = {
    root: { class: '!px-3 !py-1 !text-2xs !uppercase !tracking-widest !font-bold' },
};

export const inputPt = {
    root: { class: 'transition-colors w-full' },
};

export const selectPt = {
    root: { class: 'transition-colors !text-sm w-full' },
    label: { class: '!text-sm' },
    dropdown: { class: '!text-sm' },
    panel: { class: '!p-2' },
    item: { class: '!text-sm' },
};

export const popoverPt = {
    content: { class: '!p-2' },
};

export const drawerPt = {
    // Mobile gets tighter padding so a full width drawer does not waste space.
    header: { class: 'px-4 py-4 md:px-6 md:py-5' },
    title: { class: 'text-lg font-medium tracking-tight m-0' },
    content: { class: 'p-0 custom-scrollbar' },
    closeButton: { class: 'transition-colors w-8 h-8 flex items-center justify-center' },
    closeButtonIcon: { class: '!text-sm' },
};

export const paginatorPt = {
    root: { class: '!p-0' },
};
