<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import GoogleAuthSection from '@/Components/GoogleAuthSection.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps<{
    googleEnabled?: boolean;
}>();

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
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

        <GoogleAuthSection mode="register" :google-enabled="googleEnabled" />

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

                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full rounded-xl"
                    v-model="form.password"
                    placeholder="Minimal 8 karakter"
                    required
                    autocomplete="new-password"
                />

                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" value="Konfirmasi Password" />

                <TextInput
                    id="password_confirmation"
                    type="password"
                    class="mt-1 block w-full rounded-xl"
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
