<script setup lang="ts">
import { computed, onBeforeUnmount, watch } from 'vue';
import { AlertTriangle, CheckCircle2 } from 'lucide-vue-next';

const props = withDefaults(defineProps<{
    show: boolean;
    title: string;
    message: string;
    confirmLabel?: string;
    cancelLabel?: string;
    tone?: 'danger' | 'warning' | 'primary';
    busy?: boolean;
}>(), {
    confirmLabel: 'Ya, Lanjutkan',
    cancelLabel: 'Batal',
    tone: 'danger',
    busy: false,
});

const emit = defineEmits<{
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();

const toneClasses = computed(() => {
    if (props.tone === 'primary') {
        return {
            iconWrap: 'bg-indigo-100 text-indigo-700',
            confirmBtn: 'bg-indigo-600 hover:bg-indigo-700 text-white',
            isCheck: true,
        };
    }
    if (props.tone === 'warning') {
        return {
            iconWrap: 'bg-amber-100 text-amber-700',
            confirmBtn: 'bg-amber-600 hover:bg-amber-700 text-white',
            isCheck: false,
        };
    }
    return {
        iconWrap: 'bg-rose-100 text-rose-600',
        confirmBtn: 'bg-rose-600 hover:bg-rose-700 text-white',
        isCheck: false,
    };
});

function handleKeydown(e: KeyboardEvent) {
    if (e.key === 'Escape' && props.show && !props.busy) {
        emit('cancel');
    }
}

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            window.addEventListener('keydown', handleKeydown);
        } else {
            window.removeEventListener('keydown', handleKeydown);
        }
    },
    { immediate: true }
);

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div
        v-if="show"
        @click.self="!busy && emit('cancel')"
        role="dialog"
        aria-modal="true"
        :aria-label="title"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
            <div class="flex items-start gap-3">
                <div class="p-2.5 rounded-xl shrink-0" :class="toneClasses.iconWrap">
                    <CheckCircle2 v-if="toneClasses.isCheck" class="w-5 h-5" aria-hidden="true" />
                    <AlertTriangle v-else class="w-5 h-5" aria-hidden="true" />
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-extrabold text-slate-900">{{ title }}</h3>
                    <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                        {{ message }}
                    </p>
                    <slot />
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button
                    type="button"
                    @click="emit('cancel')"
                    :disabled="busy"
                    class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer disabled:opacity-50"
                >
                    {{ cancelLabel }}
                </button>
                <button
                    type="button"
                    @click="emit('confirm')"
                    :disabled="busy"
                    :class="toneClasses.confirmBtn"
                    class="px-4 py-2 rounded-xl text-xs font-bold shadow-xs transition cursor-pointer disabled:opacity-50"
                >
                    {{ busy ? 'Memproses...' : confirmLabel }}
                </button>
            </div>
        </div>
    </div>
</template>

