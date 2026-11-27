<script setup lang="ts">
import Checkbox from '@/Components/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import GoogleAuthSection from '@/Components/GoogleAuthSection.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps<{
    canResetPassword?: boolean;
    canRegister?: boolean;
    googleEnabled?: boolean;
    firebaseEnabled?: boolean;
    status?: string;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => {
            form.reset('password');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Masuk" />

        <div class="mb-5 text-center">
            <h1 class="text-lg font-extrabold text-slate-900">Masuk ke Akun Anda</h1>
            <p class="mt-1 text-xs text-slate-500">
                Gunakan akun Google atau opsi login Email &amp; Password
            </p>
        </div>

        <div v-if="status" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-700">
            {{ status }}
        </div>

        <GoogleAuthSection mode="login" :google-enabled="googleEnabled" :firebase-enabled="firebaseEnabled" />

        <form @submit.prevent="submit" class="mt-4 space-y-4">
            <div>
                <InputLabel for="email" value="Email" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full rounded-xl"
                    v-model="form.email"
                    placeholder="adv-ibra@gmail.com"
                    required
                    autofocus
                    autocomplete="username"
                />

                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <InputLabel for="password" value="Password" />
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-xs font-semibold text-indigo-600 hover:text-indigo-700 focus:outline-none focus:underline"
                    >
                        Lupa password?
                    </Link>
                </div>

                <PasswordInput
                    id="password"
                    class="mt-1"
                    v-model="form.password"
                    placeholder="Masukkan kata sandi"
                    required
                    autocomplete="current-password"
                />

                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <div class="flex items-center justify-between pt-0.5">
                <label class="flex items-center cursor-pointer">
                    <Checkbox name="remember" v-model:checked="form.remember" />
                    <span class="ms-2 text-xs text-slate-600">Ingat saya</span>
                </label>
            </div>

            <PrimaryButton
                class="w-full justify-center py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold tracking-wide"
                :class="{ 'opacity-25': form.processing }"
                :disabled="form.processing"
            >
                Masuk dengan Email
            </PrimaryButton>
        </form>

        <div v-if="canRegister !== false" class="mt-5 pt-4 border-t border-slate-100 text-center text-xs text-slate-600">
            Belum punya akun?
            <Link
                :href="route('register')"
                class="font-bold text-indigo-600 hover:text-indigo-700 hover:underline ms-1"
            >
                Daftar sekarang
            </Link>
        </div>
    </GuestLayout>
</template>
