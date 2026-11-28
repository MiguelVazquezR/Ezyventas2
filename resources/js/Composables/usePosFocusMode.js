import { nextTick, onBeforeUnmount, onMounted } from 'vue';
import { useFullscreen } from '@vueuse/core';
import { useLayout } from '@/Layouts/composables/layout';

/**
 * Immersive mode for the POS terminal:
 *
 * 1. Hides the application sidebar while the POS is open (more room for the
 *    product grid) and restores the previous sidebar state when leaving.
 * 2. Owns the browser fullscreen state: tries to enter it when the POS opens
 *    and exposes a toggle for the toolbar button.
 *
 * Both are best effort: a browser can refuse fullscreen when it is not triggered
 * by a user gesture (e.g. a hard reload or a deep link), so nothing here throws.
 *
 * @param {{ autoFullscreen?: boolean }} options
 */
export function usePosFocusMode({ autoFullscreen = true } = {}) {
    const { layoutState } = useLayout();
    const { isFullscreen, isSupported: isFullscreenSupported, enter, exit } = useFullscreen();

    let previousStaticMenuDesktopInactive = null;
    let enteredFullscreenAutomatically = false;

    const requestFullscreen = async () => {
        if (!isFullscreenSupported.value || isFullscreen.value) {
            return false;
        }

        try {
            await enter();

            return true;
        } catch (error) {
            // Chrome and Safari reject the request without a user gesture.
            console.warn('[POS] Fullscreen was refused by the browser.', error);

            return false;
        }
    };

    const exitFullscreen = async () => {
        if (!isFullscreen.value) {
            return;
        }

        try {
            await exit();
        } catch (error) {
            console.warn('[POS] Fullscreen could not be exited.', error);
        }
    };

    const toggleFullscreen = () => (isFullscreen.value ? exitFullscreen() : requestFullscreen());

    onMounted(async () => {
        previousStaticMenuDesktopInactive = layoutState.staticMenuDesktopInactive;
        layoutState.staticMenuDesktopInactive = true;

        if (!autoFullscreen) {
            return;
        }

        // Let the page paint first: the gesture window of the navigation click is
        // still open, and the terminal never shows a half rendered layout.
        await nextTick();
        enteredFullscreenAutomatically = await requestFullscreen();
    });

    onBeforeUnmount(() => {
        if (previousStaticMenuDesktopInactive !== null) {
            layoutState.staticMenuDesktopInactive = previousStaticMenuDesktopInactive;
            previousStaticMenuDesktopInactive = null;
        }

        // Only undo what we did: a cashier who went fullscreen by hand keeps it.
        if (enteredFullscreenAutomatically) {
            enteredFullscreenAutomatically = false;
            void exitFullscreen();
        }
    });

    return {
        isFullscreen,
        isFullscreenSupported,
        requestFullscreen,
        exitFullscreen,
        toggleFullscreen,
    };
}
