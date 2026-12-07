import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Single source of truth for every listing screen: search, sorting, pagination
 * and the extra filters all end up in one Inertia visit, so the URL stays
 * shareable and the back button keeps working.
 *
 * Query params keep the names the controllers already understand:
 * `search`, `sortField`, `sortOrder`, `page`, `rows` plus any extra filter key.
 *
 * @param {object} options
 * @param {string} options.routeName       Ziggy route name of the listing.
 * @param {object} [options.filters]       `filters` prop coming from the controller.
 * @param {object} [options.defaults]      Default value per extra filter key.
 * @param {string} [options.defaultSortField]
 * @param {string} [options.defaultSortOrder]
 * @param {number} [options.rows]          Page size used on the first visit.
 * @param {number} [options.searchDebounce] Milliseconds before the search hits the server.
 */
export function useTableQuery({
    routeName,
    filters = {},
    defaults = {},
    defaultSortField = 'created_at',
    defaultSortOrder = 'desc',
    rows = 20,
    searchDebounce = 300,
}) {
    // Start from the defaults and hydrate them with whatever the server sent.
    const initialFilters = { ...defaults };
    Object.keys(defaults).forEach((key) => {
        if (filters[key] !== undefined && filters[key] !== null) {
            initialFilters[key] = filters[key];
        }
    });

    const search = ref(filters.search ?? '');
    const filterValues = reactive(initialFilters);
    const sortField = ref(filters.sortField || defaultSortField);
    const sortOrder = ref(filters.sortOrder || defaultSortOrder);
    const page = ref(1);
    const perPage = ref(Number(filters.rows) || rows);

    let searchTimer = null;

    const isInactive = (key, value) => {
        if (value === null || value === undefined || value === '') {
            return true;
        }

        return String(value) === String(defaults[key] ?? '');
    };

    const buildParams = () => {
        const params = { page: page.value, rows: perPage.value };

        if (search.value) {
            params.search = search.value;
        }

        if (sortField.value && sortOrder.value) {
            params.sortField = sortField.value;
            params.sortOrder = sortOrder.value;
        }

        Object.entries(filterValues).forEach(([key, value]) => {
            if (!isInactive(key, value)) {
                params[key] = value;
            }
        });

        return params;
    };

    const apply = () => {
        router.get(route(routeName), buildParams(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    /** DataTable `@sort` handler: asc → desc → default sort. */
    const onSort = (event) => {
        if (!event?.sortField || !event?.sortOrder) {
            sortField.value = defaultSortField;
            sortOrder.value = defaultSortOrder;
        } else {
            sortField.value = event.sortField;
            sortOrder.value = event.sortOrder === 1 ? 'asc' : 'desc';
        }

        page.value = 1;
        apply();
    };

    /** Paginator / DataTable `@page` handler. */
    const onPage = (event) => {
        page.value = event.page + 1;
        perPage.value = event.rows;
        apply();
    };

    const setFilter = (key, value) => {
        filterValues[key] = value;
        page.value = 1;
        apply();
    };

    const clearFilters = () => {
        Object.keys(filterValues).forEach((key) => {
            filterValues[key] = defaults[key] ?? null;
        });

        page.value = 1;
        apply();
    };

    /** Clears the search box together with every extra filter. */
    const resetAll = () => {
        search.value = '';
        clearFilters();
    };

    const activeFilterCount = computed(
        () => Object.entries(filterValues).filter(([key, value]) => !isInactive(key, value)).length,
    );

    /** Value binding for the mobile sort popover (`field:order`). */
    const sortValue = computed({
        get: () => `${sortField.value}:${sortOrder.value}`,
        set: (value) => {
            const [field, order] = String(value ?? '').split(':');

            if (!field || !order) {
                return;
            }

            sortField.value = field;
            sortOrder.value = order;
            page.value = 1;
            apply();
        },
    });

    /** PrimeVue expects 1 / -1 on the DataTable sortOrder prop. */
    const sortOrderNumber = computed(() => (sortOrder.value === 'asc' ? 1 : -1));

    watch(search, () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            page.value = 1;
            apply();
        }, searchDebounce);
    });

    onBeforeUnmount(() => clearTimeout(searchTimer));

    return {
        search,
        filterValues,
        sortField,
        sortOrder,
        sortOrderNumber,
        sortValue,
        page,
        perPage,
        activeFilterCount,
        apply,
        onSort,
        onPage,
        setFilter,
        clearFilters,
        resetAll,
    };
}
