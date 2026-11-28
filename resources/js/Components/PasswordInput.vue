<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Eye, EyeOff } from 'lucide-vue-next';

defineOptions({
    inheritAttrs: false,
});

const model = defineModel<string>({ required: true });

withDefaults(
    defineProps<{
        id?: string;
        placeholder?: string;
        autocomplete?: string;
        required?: boolean;
        autofocus?: boolean;
        inputClass?: string;
    }>(),
    {
        inputClass: 'rounded-xl',
    }
);

const showPassword = ref(false);
const input = ref<HTMLInputElement | null>(null);

onMounted(() => {
    if (input.value?.hasAttribute('autofocus')) {
        input.value?.focus();
    }
});

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="relative">
        <input
            :id="id"
            ref="input"
            v-model="model"
            :type="showPassword ? 'text' : 'password'"
            :placeholder="placeholder"
            :autocomplete="autocomplete"
            :required="required"
            :autofocus="autofocus"
            :class="[
                'block w-full min-h-[44px] pl-3.5 pr-12 py-2 border-slate-500 bg-white text-slate-900 placeholder:text-slate-500 shadow-2xs focus:border-indigo-600 focus:ring-indigo-600 text-sm',
                inputClass,
            ]"
            v-bind="$attrs"
        />
        <button
            type="button"
            @click="showPassword = !showPassword"
            :title="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
            :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
            :aria-pressed="showPassword"
            class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-xl text-slate-600 hover:text-slate-900 active:text-indigo-700 cursor-pointer"
        >
            <EyeOff v-if="showPassword" class="w-4 h-4" aria-hidden="true" />
            <Eye v-else class="w-4 h-4" aria-hidden="true" />
        </button>
    </div>
</template>
