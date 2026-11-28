<script setup lang="ts">
import { onMounted, ref } from 'vue';

const model = defineModel<string>({ required: true });

const input = ref<HTMLInputElement | null>(null);

onMounted(() => {
    if (input.value?.hasAttribute('autofocus')) {
        input.value?.focus();
    }
});

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <input
        class="min-h-[44px] rounded-xl border-slate-500 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-500 shadow-2xs focus:border-indigo-600 focus:ring-indigo-600"
        v-model="model"
        ref="input"
    />
</template>
