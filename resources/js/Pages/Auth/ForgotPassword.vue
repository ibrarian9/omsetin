<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { KeyRound, ArrowLeft, CheckCircle2 } from 'lucide-vue-next';

defineProps<{
    status?: string;
}>();

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout>
        <Head title="Lupa Kata Sandi" />

        <div class="mb-5 text-center">
            <div class="mx-auto mb-3 h-11 w-11 rounded-2xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center">
                <KeyRound class="w-5 h-5" />
            </div>
            <h1 class="text-lg font-extrabold text-slate-900">Lupa Kata Sandi</h1>
            <p class="mt-1 text-xs text-slate-500 leading-relaxed">
                Masukkan alamat email akun Anda, kami akan mengirimkan tautan untuk mengatur ulang kata sandi baru.
            </p>
        </div>

        <div
            v-if="status"
            class="mb-4 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-700"
        >
            <CheckCircle2 class="w-4 h-4 shrink-0 mt-0.5 text-emerald-600" />
            <span>{{ status }}</span>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <InputLabel for="email" value="Email Terdaftar" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full rounded-xl"
                    v-model="form.email"
                    placeholder="nama@gmail.com"
                    required
                    autofocus
                    autocomplete="username"
                />

                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <PrimaryButton
                class="w-full justify-center py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold tracking-wide"
                :class="{ 'opacity-25': form.processing }"
                :disabled="form.processing"
            >
                Kirim Tautan Reset Password
            </PrimaryButton>
        </form>

        <div class="mt-5 pt-4 border-t border-slate-100 text-center">
            <Link
                :href="route('login')"
                class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-600 hover:text-indigo-700 hover:underline"
            >
                <ArrowLeft class="w-3.5 h-3.5" />
                <span>Kembali ke Halaman Login</span>
            </Link>
        </div>
    </GuestLayout>
</template>
