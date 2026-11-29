import { ref } from 'vue';

/**
 * Manage server-sorted table state across Inertia partial reloads.
 */
export function useServerTableSort(
    initialColumn: string,
    initialDir: 'asc' | 'desc',
    ascendingByDefaultColumns: string[] = ['shipping_status', 'customer_name'],
    onSortChanged?: () => void
) {
    const sortBy = ref<string>(initialColumn);
    const sortDir = ref<'asc' | 'desc'>(initialDir);

    function handleSort(column: string) {
        if (sortBy.value === column) {
            sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
        } else {
            sortBy.value = column;
            sortDir.value = ascendingByDefaultColumns.includes(column) ? 'asc' : 'desc';
        }
        onSortChanged?.();
    }

    function syncFromFilters(column?: string, dir?: string) {
        sortBy.value = column || initialColumn;
        sortDir.value = dir === 'asc' ? 'asc' : 'desc';
    }

    return {
        sortBy,
        sortDir,
        handleSort,
        syncFromFilters,
    };
}

