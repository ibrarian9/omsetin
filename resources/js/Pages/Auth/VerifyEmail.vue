<script setup lang="ts">
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MailCheck, CheckCircle2, LogOut } from 'lucide-vue-next';

const props = defineProps<{
    status?: string;
}>();

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout>
        <Head title="Verifikasi Email" />

        <div class="mb-5 text-center">
            <div class="mx-auto mb-3 h-11 w-11 rounded-2xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center">
                <MailCheck class="w-5 h-5" />
            </div>
            <h1 class="text-lg font-extrabold text-slate-900">Verifikasi Alamat Email</h1>
            <p class="mt-1 text-xs text-slate-500 leading-relaxed">
                Silakan klik tautan verifikasi yang telah kami kirimkan ke email Anda untuk mulai menggunakan seluruh fitur sistem.
            </p>
        </div>

        <div
            class="mb-4 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-700"
            v-if="verificationLinkSent"
        >
            <CheckCircle2 class="w-4 h-4 shrink-0 mt-0.5 text-emerald-600" />
            <span>Tautan verifikasi baru telah dikirim ke alamat email Anda.</span>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <PrimaryButton
                class="w-full justify-center py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold tracking-wide"
                :class="{ 'opacity-25': form.processing }"
                :disabled="form.processing"
            >
                Kirim Ulang Email Verifikasi
            </PrimaryButton>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-center">
                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-rose-600 transition cursor-pointer"
                >
                    <LogOut class="w-3.5 h-3.5" />
                    <span>Keluar Akun</span>
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
