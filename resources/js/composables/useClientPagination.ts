import { computed, ref, watch, type ComputedRef, type Ref } from 'vue';

export interface ClientPaginationResult<T> {
    pageSize: Ref<number>;
    currentPage: Ref<number>;
    totalPages: ComputedRef<number>;
    paginatedItems: ComputedRef<T[]>;
    from: ComputedRef<number>;
    to: ComputedRef<number>;
    resetPage: () => void;
}

/**
 * Reusable client-side pagination helper for filtered/sorted arrays.
 */
export function useClientPagination<T>(
    itemsSource: () => T[],
    initialPerPage = 20
): ClientPaginationResult<T> {
    const pageSize = ref<number>(initialPerPage);
    const currentPage = ref<number>(1);

    const totalPages = computed(() =>
        Math.max(1, Math.ceil((itemsSource()?.length || 0) / pageSize.value))
    );

    const paginatedItems = computed(() => {
        const list = itemsSource() || [];
        const start = (currentPage.value - 1) * pageSize.value;
        return list.slice(start, start + pageSize.value);
    });

    const from = computed(() => {
        const len = itemsSource()?.length || 0;
        return len ? (currentPage.value - 1) * pageSize.value + 1 : 0;
    });

    const to = computed(() =>
        Math.min(currentPage.value * pageSize.value, itemsSource()?.length || 0)
    );

    function resetPage() {
        currentPage.value = 1;
    }

    watch([itemsSource, pageSize], () => {
        currentPage.value = 1;
    });

    return {
        pageSize,
        currentPage,
        totalPages,
        paginatedItems,
        from,
        to,
        resetPage,
    };
}

