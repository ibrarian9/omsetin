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
                'block w-full pr-10 border-slate-300 shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-sm',
                inputClass,
            ]"
            v-bind="$attrs"
        />
        <button
            type="button"
            @click="showPassword = !showPassword"
            :title="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
            :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
            class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-700 focus:outline-none cursor-pointer"
        >
            <EyeOff v-if="showPassword" class="w-4 h-4" />
            <Eye v-else class="w-4 h-4" />
        </button>
    </div>
</template>

