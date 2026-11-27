<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { CheckCircle2, MailWarning, UserCheck } from 'lucide-vue-next';

defineProps<{
    mustVerifyEmail?: boolean;
    status?: string | null;
}>();

const page = usePage();
const user = page.props.auth.user;

const form = useForm({
    name: user.name,
    email: user.email,
});

function formatGlobalRole(role?: string): string {
    if (role === 'owner') return 'Owner';
    if (role === 'accounting') return 'Akuntansi';
    return 'Anggota Tim';
}
</script>

<template>
    <section class="om-panel">
        <div class="om-panel-header border-l-4 border-l-indigo-600">
            <div class="flex items-center gap-2.5">
                <div class="p-2 rounded-xl bg-indigo-100/80 text-indigo-700 shrink-0">
                    <UserCheck class="w-4 h-4" />
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                        Informasi Profil Akun
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Perbarui nama tampilan dan alamat email utama yang digunakan untuk login
                    </p>
                </div>
            </div>

            <span
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold shrink-0"
                :class="user.email_verified_at ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-1 ring-amber-200'"
            >
                <CheckCircle2 v-if="user.email_verified_at" class="w-3.5 h-3.5" />
                <MailWarning v-else class="w-3.5 h-3.5" />
                <span>{{ user.email_verified_at ? 'Email Terverifikasi' : 'Belum Terverifikasi' }}</span>
            </span>
        </div>

        <form
            @submit.prevent="form.patch(route('profile.update'), { preserveScroll: true })"
            class="p-5 sm:p-6 space-y-5"
        >
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="profile-name" value="Nama Lengkap" />
                    <TextInput
                        id="profile-name"
                        type="text"
                        class="mt-1 block w-full rounded-xl"
                        v-model="form.name"
                        required
                        autocomplete="name"
                    />
                    <InputError class="mt-1.5" :message="form.errors.name" />
                </div>

                <div>
                    <InputLabel for="profile-email" value="Alamat Email Login" />
                    <TextInput
                        id="profile-email"
                        type="email"
                        class="mt-1 block w-full rounded-xl"
                        v-model="form.email"
                        required
                        autocomplete="username"
                    />
                    <InputError class="mt-1.5" :message="form.errors.email" />
                </div>
            </div>

            <!-- Read-only metadata tiles -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                <div class="om-card-tile flex items-center justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Peran Sistem Global</span>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-indigo-100 text-indigo-800">
                        {{ formatGlobalRole(user.global_role) }}
                    </span>
                </div>
                <div class="om-card-tile flex items-center justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Kode Inisial Anggota</span>
                    <span class="font-mono text-xs font-extrabold text-slate-800 bg-white px-2.5 py-0.5 rounded border border-slate-200">
                        {{ user.cs_code || '-' }}
                    </span>
                </div>
            </div>

            <div
                v-if="mustVerifyEmail && user.email_verified_at === null"
                class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-800 space-y-1.5"
            >
                <p class="font-semibold">Alamat email Anda belum terverifikasi.</p>
                <Link
                    :href="route('verification.send')"
                    method="post"
                    as="button"
                    class="font-bold text-indigo-700 underline hover:text-indigo-900 cursor-pointer"
                >
                    Klik di sini untuk mengirim ulang tautan verifikasi
                </Link>
                <div v-show="status === 'verification-link-sent'" class="font-semibold text-emerald-700">
                    Tautan verifikasi baru sudah dikirim ke email Anda.
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <PrimaryButton
                    class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-xs font-bold"
                    :disabled="form.processing"
                >
                    Simpan Perubahan Profil
                </PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <span
                        v-if="form.recentlySuccessful || status === 'profile-updated'"
                        class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-3 py-1.5 rounded-xl"
                    >
                        <CheckCircle2 class="w-3.5 h-3.5" />
                        <span>Profil berhasil disimpan</span>
                    </span>
                </Transition>
            </div>
        </form>
    </section>
</template>
