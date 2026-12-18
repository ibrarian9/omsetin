<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue';
import { ChevronDown } from 'lucide-vue-next';

withDefaults(
    defineProps<{
        label?: string;
        align?: 'left' | 'right';
        badgeCount?: number;
    }>(),
    {
        label: 'Opsi Lain',
        align: 'right',
        badgeCount: 0,
    }
);

const open = ref(false);
const rootRef = ref<HTMLElement | null>(null);

function close() {
    open.value = false;
}

function toggle() {
    open.value = !open.value;
}

function handleDocumentClick(event: MouseEvent) {
    if (open.value && rootRef.value && !rootRef.value.contains(event.target as Node)) {
        close();
    }
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && open.value) {
        close();
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="rootRef" class="relative inline-block text-left">
        <button
            type="button"
            @click="toggle"
            :aria-expanded="open"
            aria-haspopup="menu"
            class="min-h-[44px] sm:min-h-[38px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-2xs transition cursor-pointer"
        >
            <span>{{ label }}</span>
            <span
                v-if="badgeCount > 0"
                class="px-1.5 py-0.5 rounded-full bg-amber-600 text-white text-[10px] font-mono leading-none"
            >
                {{ badgeCount }}
            </span>
            <ChevronDown class="w-3.5 h-3.5 text-slate-500 transition-transform" :class="{ 'rotate-180': open }" aria-hidden="true" />
        </button>

        <div
            v-if="open"
            role="menu"
            class="absolute z-40 mt-1.5 min-w-[210px] rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg space-y-1"
            :class="align === 'left' ? 'left-0' : 'right-0'"
        >
            <slot :close="close" />
        </div>
    </div>
</template>

