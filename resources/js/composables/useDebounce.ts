import { onBeforeUnmount } from 'vue';

/**
 * Debounce rapid input events and automatically cancel timers on unmount.
 */
export function useDebouncedCallback<T extends (...args: any[]) => void>(
    fn: T,
    delayMs = 350
): (...args: Parameters<T>) => void {
    let timerId: ReturnType<typeof setTimeout> | null = null;

    function cancel() {
        if (timerId !== null) {
            clearTimeout(timerId);
            timerId = null;
        }
    }

    onBeforeUnmount(cancel);

    return (...args: Parameters<T>) => {
        cancel();
        timerId = setTimeout(() => {
            timerId = null;
            fn(...args);
        }, delayMs);
    };
}

