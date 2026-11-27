<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Lock } from 'lucide-vue-next';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => {
            form.reset();
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Konfirmasi Kata Sandi" />

        <div class="mb-5 text-center">
            <div class="mx-auto mb-3 h-11 w-11 rounded-2xl bg-amber-50 text-amber-600 border border-amber-100 flex items-center justify-center">
                <Lock class="w-5 h-5" />
            </div>
            <h1 class="text-lg font-extrabold text-slate-900">Konfirmasi Keamanan</h1>
            <p class="mt-1 text-xs text-slate-500 leading-relaxed">
                Area sensitif. Masukkan kata sandi akun Anda untuk melanjutkan.
            </p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <InputLabel for="password" value="Kata Sandi" />
                <PasswordInput
                    id="password"
                    class="mt-1"
                    v-model="form.password"
                    placeholder="Masukkan kata sandi saat ini"
                    required
                    autocomplete="current-password"
                    autofocus
                />
                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <PrimaryButton
                class="w-full justify-center py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold tracking-wide"
                :class="{ 'opacity-25': form.processing }"
                :disabled="form.processing"
            >
                Konfirmasi &amp; Lanjutkan
            </PrimaryButton>
        </form>
    </GuestLayout>
</template>
