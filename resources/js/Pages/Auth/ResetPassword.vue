<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ShieldCheck } from 'lucide-vue-next';

const props = defineProps<{
    email: string;
    token: string;
}>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Atur Ulang Kata Sandi" />

        <div class="mb-5 text-center">
            <div class="mx-auto mb-3 h-11 w-11 rounded-2xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center">
                <ShieldCheck class="w-5 h-5" />
            </div>
            <h1 class="text-lg font-extrabold text-slate-900">Buat Kata Sandi Baru</h1>
            <p class="mt-1 text-xs text-slate-500">
                Masukkan kata sandi baru minimal 8 karakter untuk mengamankan akun Anda
            </p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <InputLabel for="email" value="Email" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full rounded-xl"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                />

                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="Kata Sandi Baru" />

                <PasswordInput
                    id="password"
                    class="mt-1"
                    v-model="form.password"
                    placeholder="Minimal 8 karakter"
                    required
                    autocomplete="new-password"
                />

                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <div>
                <InputLabel
                    for="password_confirmation"
                    value="Konfirmasi Kata Sandi Baru"
                />

                <PasswordInput
                    id="password_confirmation"
                    class="mt-1"
                    v-model="form.password_confirmation"
                    placeholder="Ulangi kata sandi baru"
                    required
                    autocomplete="new-password"
                />

                <InputError
                    class="mt-1.5"
                    :message="form.errors.password_confirmation"
                />
            </div>

            <PrimaryButton
                class="w-full justify-center py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold tracking-wide"
                :class="{ 'opacity-25': form.processing }"
                :disabled="form.processing"
            >
                Simpan Kata Sandi Baru
            </PrimaryButton>
        </form>

        <div class="mt-5 pt-4 border-t border-slate-100 text-center text-xs">
            <Link :href="route('login')" class="font-bold text-indigo-600 hover:text-indigo-700 hover:underline">
                Kembali ke Login
            </Link>
        </div>
    </GuestLayout>
</template>
