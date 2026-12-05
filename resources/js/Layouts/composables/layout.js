import { computed, reactive } from 'vue';

/**
 * Theme bootstrap contract.
 *
 * The inline script in resources/views/app.blade.php reads the same storage key
 * and applies the same class before the first paint, so a user who picked dark
 * mode never sees the light shell flash white while the bundle loads.
 */
export const THEME_STORAGE_KEY = 'ezyventas-theme';
export const DARK_MODE_CLASS = 'app-dark';

const readStoredTheme = () => {
    if (typeof window === 'undefined') return null;

    try {
        const stored = window.localStorage.getItem(THEME_STORAGE_KEY);

        return stored === 'dark' || stored === 'light' ? stored : null;
    } catch {
        return null;
    }
};

const prefersDarkScheme = () => {
    if (typeof window === 'undefined') return false;

    return Boolean(window.matchMedia?.('(prefers-color-scheme: dark)').matches);
};

/**
 * Saved choice first, operating system preference on the very first visit.
 */
const resolveTheme = () => readStoredTheme() ?? (prefersDarkScheme() ? 'dark' : 'light');

/**
 * Paints the theme on the document and remembers the choice for the next visit.
 */
const applyTheme = (isDark) => {
    if (typeof document === 'undefined') return;

    document.documentElement.classList.toggle(DARK_MODE_CLASS, isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';

    try {
        window.localStorage.setItem(THEME_STORAGE_KEY, isDark ? 'dark' : 'light');
    } catch {
        // Private mode or blocked storage: the theme still applies to this visit.
    }
};

const layoutConfig = reactive({
    preset: 'Aura',
    primary: 'emerald',
    surface: null,
    darkTheme: resolveTheme() === 'dark',
    menuMode: 'static'
});

const layoutState = reactive({
    staticMenuDesktopInactive: false,
    overlayMenuActive: false,
    profileSidebarVisible: false,
    configSidebarVisible: false,
    staticMenuMobileActive: false,
    menuHoverActive: false,
    activeMenuItem: null
});

/**
 * Syncs the reactive store with the document. Call once on boot so the restored
 * preference and the markup can never disagree.
 */
export function initializeTheme() {
    layoutConfig.darkTheme = resolveTheme() === 'dark';
    applyTheme(layoutConfig.darkTheme);
}

export function useLayout() {
    const setActiveMenuItem = (item) => {
        layoutState.activeMenuItem = item.value || item;
    };

    const setDarkMode = (isDark) => {
        layoutConfig.darkTheme = isDark;
        applyTheme(isDark);
    };

    const toggleDarkMode = () => {
        setDarkMode(!layoutConfig.darkTheme);
    };

    const toggleMenu = () => {
        if (layoutConfig.menuMode === 'overlay') {
            layoutState.overlayMenuActive = !layoutState.overlayMenuActive;
        }

        if (window.innerWidth > 991) {
            layoutState.staticMenuDesktopInactive = !layoutState.staticMenuDesktopInactive;
        } else {
            layoutState.staticMenuMobileActive = !layoutState.staticMenuMobileActive;
        }
    };

    const isSidebarActive = computed(() => layoutState.overlayMenuActive || layoutState.staticMenuMobileActive);

    const isDarkTheme = computed(() => layoutConfig.darkTheme);

    const getPrimary = computed(() => layoutConfig.primary);

    const getSurface = computed(() => layoutConfig.surface);

    return {
        layoutConfig,
        layoutState,
        toggleMenu,
        isSidebarActive,
        isDarkTheme,
        getPrimary,
        getSurface,
        setActiveMenuItem,
        toggleDarkMode,
        setDarkMode
    };
}
