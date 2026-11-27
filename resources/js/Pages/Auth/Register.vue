<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import GoogleAuthSection from '@/Components/GoogleAuthSection.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{
    googleEnabled?: boolean;
    firebaseEnabled?: boolean;
}>();

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const passwordStrength = computed(() => {
    const pw = form.password || '';
    if (!pw) return null;
    let score = 0;
    if (pw.length >= 8) score++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
    if (/[0-9]/.test(pw) || /[^A-Za-z0-9]/.test(pw)) score++;
    if (score <= 1) return { label: 'Lemah', color: 'bg-rose-500', text: 'text-rose-600', width: 'w-1/3' };
    if (score === 2) return { label: 'Sedang', color: 'bg-amber-500', text: 'text-amber-700', width: 'w-2/3' };
    return { label: 'Kuat', color: 'bg-emerald-500', text: 'text-emerald-700', width: 'w-full' };
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Daftar Akun" />

        <div class="mb-5 text-center">
            <h1 class="text-lg font-extrabold text-slate-900">Buat Akun Baru</h1>
            <p class="mt-1 text-xs text-slate-500">
                Daftar cepat dengan Google atau lengkapi form Email
            </p>
        </div>

        <GoogleAuthSection mode="register" :google-enabled="googleEnabled" :firebase-enabled="firebaseEnabled" />

        <form @submit.prevent="submit" class="mt-4 space-y-4">
            <div>
                <InputLabel for="name" value="Nama Lengkap" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1 block w-full rounded-xl"
                    v-model="form.name"
                    placeholder="Nama lengkap Anda"
                    required
                    autofocus
                    autocomplete="name"
                />

                <InputError class="mt-1.5" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Email" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full rounded-xl"
                    v-model="form.email"
                    placeholder="nama@email.com"
                    required
                    autocomplete="username"
                />

                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="Password" />

                <PasswordInput
                    id="password"
                    class="mt-1"
                    v-model="form.password"
                    placeholder="Minimal 8 karakter"
                    required
                    autocomplete="new-password"
                />

                <div v-if="passwordStrength" class="mt-2 space-y-1">
                    <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full transition-all duration-200 rounded-full" :class="[passwordStrength.color, passwordStrength.width]"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-slate-500">Kekuatan kata sandi</span>
                        <span class="font-bold" :class="passwordStrength.text">{{ passwordStrength.label }}</span>
                    </div>
                </div>

                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" value="Konfirmasi Password" />

                <PasswordInput
                    id="password_confirmation"
                    class="mt-1"
                    v-model="form.password_confirmation"
                    placeholder="Ulangi password"
                    required
                    autocomplete="new-password"
                />

                <InputError class="mt-1.5" :message="form.errors.password_confirmation" />
            </div>

            <PrimaryButton
                class="w-full justify-center py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold tracking-wide"
                :class="{ 'opacity-25': form.processing }"
                :disabled="form.processing"
            >
                Daftar dengan Email
            </PrimaryButton>
        </form>

        <div class="mt-5 pt-4 border-t border-slate-100 text-center text-xs text-slate-600">
            Sudah punya akun?
            <Link
                :href="route('login')"
                class="font-bold text-indigo-600 hover:text-indigo-700 hover:underline ms-1"
            >
                Masuk di sini
            </Link>
        </div>
    </GuestLayout>
</template>
