import { onMounted, onBeforeUnmount } from 'vue';

/**
 * Invoke a close callback when the Escape key is pressed.
 */
export function useEscapeKey(onEscape: () => void) {
    function handleKeydown(event: KeyboardEvent) {
        if (event.key === 'Escape') {
            onEscape();
        }
    }

    onMounted(() => {
        window.addEventListener('keydown', handleKeydown);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('keydown', handleKeydown);
    });
}

