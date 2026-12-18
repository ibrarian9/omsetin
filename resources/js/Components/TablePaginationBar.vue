<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

const props = withDefaults(defineProps<{
    mode?: 'client' | 'server';
    from?: number | null;
    to?: number | null;
    total: number;
    perPage: number;
    perPageOptions?: number[];
    itemLabel?: string;
    currentPage?: number;
    totalPages?: number;
    links?: Array<{ url: string | null; label: string; active: boolean }>;
}>(), {
    mode: 'client',
    from: 0,
    to: 0,
    perPageOptions: () => [20, 50, 100],
    itemLabel: 'data',
    currentPage: 1,
    totalPages: 1,
    links: () => [],
});

const emit = defineEmits<{
    (e: 'update:currentPage', page: number): void;
    (e: 'update:perPage', size: number): void;
}>();

const visibleClientPages = computed<Array<number | 'ellipsis'>>(() => {
    const total = props.totalPages || 1;
    const current = props.currentPage || 1;
    if (total <= 7) {
        return Array.from({ length: total }, (_, i) => i + 1);
    }

    const pages: Array<number | 'ellipsis'> = [1];
    if (current > 3) pages.push('ellipsis');

    const start = Math.max(2, current - 1);
    const end = Math.min(total - 1, current + 1);
    for (let p = start; p <= end; p++) {
        pages.push(p);
    }

    if (current < total - 2) pages.push('ellipsis');
    pages.push(total);
    return pages;
});

function formatServerLinkLabel(rawLabel: string): string {
    if (rawLabel.includes('Previous')) return 'Sebelumnya';
    if (rawLabel.includes('Next')) return 'Berikutnya';
    return rawLabel;
}
</script>

<template>
    <div
        v-if="total > 0"
        class="px-5 py-3.5 bg-slate-50/80 border-t border-slate-200/80 flex flex-col md:flex-row md:items-center md:justify-between gap-3"
    >
        <!-- Left: Count Info + 20 / 50 / 100 Limit Selector -->
        <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600">
            <span>
                Menampilkan <strong class="text-slate-900">{{ from || 0 }}–{{ to || 0 }}</strong> dari <strong class="text-slate-900">{{ total }}</strong> {{ itemLabel }}
            </span>

            <div class="inline-flex items-center gap-1 bg-white px-2.5 py-1 rounded-xl border border-slate-200 shadow-2xs">
                <span class="text-[11px] font-semibold text-slate-500 mr-0.5">Tampilkan:</span>
                <button
                    v-for="opt in perPageOptions"
                    :key="opt"
                    type="button"
                    @click="emit('update:perPage', opt)"
                    class="min-h-[36px] sm:min-h-0 min-w-[32px] sm:min-w-0 px-2.5 sm:px-2 py-1 sm:py-0.5 rounded-lg text-[11px] font-bold transition cursor-pointer"
                    :class="Number(perPage) === opt
                        ? 'bg-indigo-600 text-white shadow-2xs'
                        : 'text-slate-600 hover:bg-slate-100'"
                >
                    {{ opt }}
                </button>
            </div>
        </div>

        <!-- Right: Client-Side Prev / Pages / Next -->
        <div v-if="mode === 'client' && totalPages > 1" class="flex items-center gap-1 flex-wrap">
            <button
                type="button"
                @click="emit('update:currentPage', Math.max(1, currentPage - 1))"
                :disabled="currentPage <= 1"
                class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-semibold border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 cursor-pointer transition"
            >
                <ChevronLeft class="w-3.5 h-3.5" />
                <span>Prev</span>
            </button>

            <template v-for="(item, idx) in visibleClientPages" :key="idx">
                <span v-if="item === 'ellipsis'" class="px-1.5 text-slate-400 text-xs">...</span>
                <button
                    v-else
                    type="button"
                    @click="emit('update:currentPage', item)"
                    class="min-w-[38px] sm:min-w-[30px] h-10 sm:h-8 px-2 rounded-xl text-xs font-bold transition cursor-pointer"
                    :class="item === currentPage
                        ? 'bg-indigo-600 text-white shadow-xs'
                        : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100'"
                >
                    {{ item }}
                </button>
            </template>

            <button
                type="button"
                @click="emit('update:currentPage', Math.min(totalPages, currentPage + 1))"
                :disabled="currentPage >= totalPages"
                class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-semibold border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 cursor-pointer transition"
            >
                <span>Next</span>
                <ChevronRight class="w-3.5 h-3.5" />
            </button>
        </div>

        <!-- Right: Server-Side Laravel Links -->
        <div v-else-if="mode === 'server' && links && links.length > 3" class="flex items-center gap-1 flex-wrap">
            <template v-for="(link, i) in links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center justify-center px-3 py-1.5 text-xs rounded-xl border font-semibold transition"
                    :class="link.active
                        ? 'bg-indigo-600 text-white border-indigo-600 font-bold shadow-xs'
                        : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100'"
                >
                    {{ formatServerLinkLabel(link.label) }}
                </Link>
                <span
                    v-else
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center justify-center px-3 py-1.5 text-xs rounded-xl border border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed"
                >
                    {{ formatServerLinkLabel(link.label) }}
                </span>
            </template>
        </div>
    </div>
</template>

