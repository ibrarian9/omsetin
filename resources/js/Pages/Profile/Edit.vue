<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConnectedAccountsAndSessions, { ActiveSessionItem } from './Partials/ConnectedAccountsAndSessions.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import TeamMembershipSection, { ProfileMembership } from './Partials/TeamMembershipSection.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref, onMounted } from 'vue';
import { ShieldCheck, MailCheck, KeyRound, Globe, User as UserIcon } from 'lucide-vue-next';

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
const activeTab = ref<'profile' | 'security'>('profile');

onMounted(() => {
    if (typeof window !== 'undefined' && ['#keamanan', '#koneksi'].includes(window.location.hash)) {
        activeTab.value = 'security';
    }
});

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
                        Profil &amp; Keamanan Akun
                    </h2>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Kelola identitas profil, keanggotaan tim, kata sandi, akun Google, dan sesi perangkat aktif.
                    </p>
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- Kartu Ringkas Identitas Akun -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-4 sm:p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div class="flex items-center gap-3.5 min-w-0">
                    <img
                        v-if="user.avatar"
                        :src="user.avatar"
                        :alt="user.name"
                        referrerpolicy="no-referrer"
                        class="h-14 w-14 rounded-2xl object-cover border border-slate-200 shrink-0"
                    />
                    <div
                        v-else
                        class="h-14 w-14 rounded-2xl bg-indigo-600 text-white flex items-center justify-center font-black text-xl shrink-0"
                    >
                        {{ user.name.charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-base sm:text-lg font-extrabold text-slate-900 truncate">{{ user.name }}</h1>
                            <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold">
                                {{ globalRoleLabel }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 truncate mt-0.5">{{ user.email }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border" :class="user.email_verified_at ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'">
                        <MailCheck class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>{{ user.email_verified_at ? 'Email Aktif' : 'Belum Verifikasi' }}</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border" :class="hasPassword !== false ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'">
                        <KeyRound class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>{{ hasPassword !== false ? 'Password Aktif' : 'Belum Ada Password' }}</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border" :class="user.google_id ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-700 border-slate-200'">
                        <ShieldCheck v-if="user.google_id" class="w-3.5 h-3.5" aria-hidden="true" />
                        <Globe v-else class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>{{ user.google_id ? 'Google Terhubung' : 'Google Belum Taut' }}</span>
                    </span>
                </div>
            </div>

            <!-- 2 Tab Bersih: Profil & Tim | Keamanan & Sesi -->
            <div class="inline-flex items-center gap-1 rounded-2xl bg-white p-1.5 border border-slate-200 shadow-2xs" role="tablist">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'profile'"
                    @click="activeTab = 'profile'"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                    :class="activeTab === 'profile' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                >
                    <UserIcon class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Profil &amp; Tim</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'security'"
                    @click="activeTab = 'security'"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                    :class="activeTab === 'security' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                >
                    <ShieldCheck class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Keamanan &amp; Sesi</span>
                </button>
            </div>

            <!-- TAB 1: Profil & Keanggotaan Tim -->
            <div v-if="activeTab === 'profile'" class="space-y-5">
                <UpdateProfileInformationForm
                    :must-verify-email="mustVerifyEmail"
                    :status="status"
                />
                <TeamMembershipSection
                    :memberships="memberships || []"
                    :global-role="user.global_role"
                />
            </div>

            <!-- TAB 2: Password, Koneksi Google, Sesi & Hapus Akun -->
            <div v-else class="space-y-5">
                <UpdatePasswordForm :status="status" />
                <ConnectedAccountsAndSessions
                    :google-enabled="googleEnabled"
                    :firebase-enabled="firebaseEnabled"
                    :has-password="hasPassword"
                    :sessions="sessions || []"
                    :session-driver="sessionDriver"
                    :status="status"
                />
                <DeleteUserForm />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
