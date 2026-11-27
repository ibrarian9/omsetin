<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConnectedAccountsAndSessions, { ActiveSessionItem } from './Partials/ConnectedAccountsAndSessions.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import TeamMembershipSection, { ProfileMembership } from './Partials/TeamMembershipSection.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ShieldCheck, MailCheck, KeyRound, Globe } from 'lucide-vue-next';

defineProps<{
    mustVerifyEmail?: boolean;
    status?: string | null;
    googleEnabled?: boolean;
    firebaseEnabled?: boolean;
    hasPassword?: boolean;
    memberships?: ProfileMembership[];
    sessions?: ActiveSessionItem[];
    sessionDriver?: string;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const globalRoleLabel = computed(() => {
    const role = user.value.global_role;
    if (role === 'owner') return 'Owner';
    if (role === 'accounting') return 'Akuntansi';
    return 'Anggota Tim';
});
</script>

<template>
    <Head title="Profil & Keamanan" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Profil &amp; Ekosistem Keamanan Akun
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Kelola identitas profil, keanggotaan tim, kata sandi, koneksi Google, dan sesi perangkat aktif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <a href="#keamanan" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 font-semibold transition">
                        Kata Sandi
                    </a>
                    <a href="#koneksi" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 font-semibold transition">
                        Google &amp; Sesi
                    </a>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Account Hero Summary Card -->
            <div class="om-panel">
                <div class="p-5 sm:p-6 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex flex-col md:flex-row md:items-center md:justify-between gap-5">
                    <div class="flex items-center gap-4 min-w-0">
                        <img
                            v-if="user.avatar"
                            :src="user.avatar"
                            :alt="user.name"
                            referrerpolicy="no-referrer"
                            class="h-16 w-16 rounded-2xl object-cover border-2 border-indigo-400/50 shrink-0 shadow-lg"
                        />
                        <div
                            v-else
                            class="h-16 w-16 rounded-2xl bg-indigo-500/30 border-2 border-indigo-400/40 text-white flex items-center justify-center font-black text-2xl shrink-0 shadow-lg"
                        >
                            {{ user.name.charAt(0).toUpperCase() }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h1 class="text-lg sm:text-xl font-extrabold tracking-tight truncate">{{ user.name }}</h1>
                                <span class="px-2.5 py-0.5 rounded-full bg-indigo-500/30 border border-indigo-300/30 text-[11px] font-bold uppercase tracking-wider text-indigo-100">
                                    {{ globalRoleLabel }}
                                </span>
                            </div>
                            <p class="text-xs sm:text-sm text-slate-300 truncate mt-0.5">{{ user.email }}</p>
                        </div>
                    </div>

                    <!-- Security Hygiene Pills -->
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/10 border border-white/15 text-xs font-semibold">
                            <MailCheck class="w-4 h-4" :class="user.email_verified_at ? 'text-emerald-400' : 'text-amber-300'" />
                            <span>{{ user.email_verified_at ? 'Email Terverifikasi' : 'Belum Verifikasi Email' }}</span>
                        </div>
                        <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/10 border border-white/15 text-xs font-semibold">
                            <KeyRound class="w-4 h-4" :class="hasPassword !== false ? 'text-emerald-400' : 'text-amber-300'" />
                            <span>{{ hasPassword !== false ? 'Password Lokal Aktif' : 'Belum Ada Password' }}</span>
                        </div>
                        <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/10 border border-white/15 text-xs font-semibold">
                            <ShieldCheck v-if="user.google_id" class="w-4 h-4 text-emerald-400" />
                            <Globe v-else class="w-4 h-4 text-slate-300" />
                            <span>{{ user.google_id ? 'Google Terhubung' : 'Google Belum Taut' }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 1. Profile Details -->
            <UpdateProfileInformationForm
                :must-verify-email="mustVerifyEmail"
                :status="status"
            />

            <!-- 2. Team Memberships & Operational Roles -->
            <TeamMembershipSection
                :memberships="memberships || []"
                :global-role="user.global_role"
            />

            <!-- 3. Password & Security -->
            <UpdatePasswordForm :status="status" />

            <!-- 4. Connected Google Account & Active Browser Sessions -->
            <ConnectedAccountsAndSessions
                :google-enabled="googleEnabled"
                :firebase-enabled="firebaseEnabled"
                :has-password="hasPassword"
                :sessions="sessions || []"
                :session-driver="sessionDriver"
                :status="status"
            />

            <!-- 5. Account Deletion Zone -->
            <DeleteUserForm />
        </div>
    </AuthenticatedLayout>
</template>
