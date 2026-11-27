<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    Link2,
    Monitor,
    Smartphone,
    LogOut,
    CheckCircle2,
    AlertCircle,
    Unlink,
    Loader2,
} from 'lucide-vue-next';
import { isFirebaseAuthEnabled, signInWithFirebaseGoogle } from '@/firebase';

export interface ActiveSessionItem {
    id: string;
    ip_address: string;
    is_current_device: boolean;
    is_desktop: boolean;
    platform: string;
    browser: string;
    last_active: string;
}

const props = defineProps<{
    googleEnabled?: boolean;
    firebaseEnabled?: boolean;
    hasPassword?: boolean;
    sessions?: ActiveSessionItem[];
    sessionDriver?: string;
    status?: string | null;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const connectingGoogle = ref(false);
const localOauthError = ref('');
const oauthError = computed(() => localOauthError.value || ((page.props as any)?.errors?.oauth as string | undefined));
const usesFirebaseAuth = computed(() => !props.googleEnabled && (Boolean(props.firebaseEnabled) || isFirebaseAuthEnabled));

const disconnectingGoogle = ref(false);
const confirmingSessionLogout = ref(false);
const sessionForm = useForm({
    password: '',
    confirm_disconnect: true,
});

async function connectFirebaseGoogle() {
    if (connectingGoogle.value) return;
    localOauthError.value = '';
    connectingGoogle.value = true;

    try {
        const idToken = await signInWithFirebaseGoogle();
        router.post(
            route('profile.firebase.google.connect'),
            { id_token: idToken },
            {
                preserveScroll: true,
                onFinish: () => {
                    connectingGoogle.value = false;
                },
                onError: () => {
                    connectingGoogle.value = false;
                },
            }
        );
    } catch (err: any) {
        localOauthError.value = err?.message || 'Gagal menghubungkan akun Google Firebase.';
        connectingGoogle.value = false;
    }
}

function disconnectGoogle() {
    disconnectingGoogle.value = true;
    router.delete(route('profile.google.disconnect'), {
        preserveScroll: true,
        onFinish: () => {
            disconnectingGoogle.value = false;
        },
    });
}

function submitOtherSessionsLogout() {
    sessionForm.delete(route('profile.other-sessions.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            confirmingSessionLogout.value = false;
            sessionForm.reset('password');
        },
    });
}
</script>

<template>
    <div id="koneksi" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Connected Accounts Card (Google OAuth) -->
        <section class="om-panel flex flex-col justify-between">
            <div>
                <div class="om-panel-header border-l-4 border-l-sky-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-sky-100/80 text-sky-700 shrink-0">
                            <Link2 class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Metode Login &amp; Akun Google
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Kelola akses masuk satu klik menggunakan akun Google
                            </p>
                        </div>
                    </div>
                </div>

                <div class="p-5 space-y-4">
                    <div
                        v-if="oauthError"
                        class="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700"
                    >
                        <AlertCircle class="w-4 h-4 shrink-0 mt-0.5 text-rose-600" />
                        <span>{{ oauthError }}</span>
                    </div>

                    <div
                        v-if="props.status === 'google-connected' || props.status === 'google-disconnected'"
                        class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-700"
                    >
                        <CheckCircle2 class="w-4 h-4 shrink-0" />
                        <span>
                            {{ props.status === 'google-connected' ? 'Akun Google berhasil ditautkan.' : 'Tautan akun Google berhasil diputuskan.' }}
                        </span>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 flex items-center justify-between gap-4">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="h-10 w-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center shrink-0 shadow-2xs">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
                                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
                                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
                                    <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
                                    <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <div class="text-xs font-extrabold text-slate-900">Google OAuth</div>
                                <div class="text-[11px] text-slate-500 mt-0.5 truncate">
                                    {{ user.google_id ? 'Terhubung untuk login cepat satu klik' : 'Belum terhubung ke akun Google' }}
                                </div>
                            </div>
                        </div>

                        <div class="shrink-0">
                            <button
                                v-if="user.google_id"
                                type="button"
                                @click="disconnectGoogle"
                                :disabled="disconnectingGoogle || !hasPassword"
                                :title="!hasPassword ? 'Buat password lokal dulu sebelum memutus tautan Google' : 'Putuskan tautan Google'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                                :class="hasPassword ? 'bg-white border-rose-200 text-rose-600 hover:bg-rose-50' : 'bg-slate-100 border-slate-200 text-slate-400'"
                            >
                                <Unlink class="w-3.5 h-3.5" />
                                <span>Putuskan</span>
                            </button>

                            <a
                                v-else-if="googleEnabled"
                                :href="route('profile.google.connect')"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 shadow-2xs transition"
                            >
                                Hubungkan Google
                            </a>

                            <button
                                v-else-if="usesFirebaseAuth"
                                type="button"
                                @click="connectFirebaseGoogle"
                                :disabled="connectingGoogle"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 shadow-2xs transition cursor-pointer disabled:opacity-60"
                            >
                                <Loader2 v-if="connectingGoogle" class="w-3.5 h-3.5 animate-spin" />
                                <span>{{ connectingGoogle ? 'Menghubungkan...' : 'Hubungkan Google' }}</span>
                            </button>

                            <span
                                v-else
                                class="px-2.5 py-1 rounded-lg bg-slate-200/80 text-slate-600 text-[10px] font-bold"
                            >
                                OAuth Belum Diset
                            </span>
                        </div>
                    </div>

                    <p v-if="user.google_id && !hasPassword" class="text-[11px] text-amber-700 leading-relaxed">
                        Catatan keamanan: Buat kata sandi lokal terlebih dahulu jika ingin memutuskan tautan Google.
                    </p>
                </div>
            </div>
        </section>

        <!-- Active Browser Sessions Card -->
        <section class="om-panel flex flex-col justify-between">
            <div>
                <div class="om-panel-header border-l-4 border-l-slate-700">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-slate-200/80 text-slate-700 shrink-0">
                            <Monitor class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Sesi Perangkat Aktif
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Pantau perangkat yang sedang login dan amankan akses jarak jauh
                            </p>
                        </div>
                    </div>
                </div>

                <div class="p-5 space-y-4">
                    <div
                        v-if="props.status === 'sessions-cleared'"
                        class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-700"
                    >
                        <CheckCircle2 class="w-4 h-4 shrink-0" />
                        <span>Semua sesi pada perangkat lain telah dikeluarkan.</span>
                    </div>

                    <div v-if="sessions && sessions.length > 0" class="space-y-2.5">
                        <div
                            v-for="session in sessions"
                            :key="session.id"
                            class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="p-2 rounded-lg bg-white border border-slate-200 text-slate-600 shrink-0">
                                    <Monitor v-if="session.is_desktop" class="w-4 h-4" />
                                    <Smartphone v-else class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold text-slate-900">
                                        <span>{{ session.platform }} &bull; {{ session.browser }}</span>
                                        <span
                                            v-if="session.is_current_device"
                                            class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold"
                                        >
                                            Perangkat Ini
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                                        IP {{ session.ip_address }} &bull; Aktif {{ session.last_active }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs text-slate-500">
                        Driver sesi saat ini adalah <span class="font-mono font-bold text-slate-700">{{ sessionDriver || 'database' }}</span>. Daftar sesi browser database belum mencatat perangkat tambahan.
                    </div>
                </div>
            </div>

            <div class="px-5 pb-5">
                <button
                    type="button"
                    @click="confirmingSessionLogout = true"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition cursor-pointer"
                >
                    <LogOut class="w-3.5 h-3.5 text-slate-500" />
                    <span>Keluar dari Perangkat Lain</span>
                </button>
            </div>
        </section>

        <!-- Modal Confirm Other Sessions Logout -->
        <Modal :show="confirmingSessionLogout" @close="confirmingSessionLogout = false">
            <div class="p-6 space-y-4">
                <h3 class="text-base font-extrabold text-slate-900">
                    Keluar dari Semua Perangkat Lain
                </h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Semua browser dan perangkat lain yang terhubung ke akun Anda akan langsung diminta login ulang. Perangkat yang sedang Anda gunakan tetap aktif.
                </p>

                <div v-if="hasPassword">
                    <InputLabel for="session-logout-password" value="Konfirmasi Kata Sandi" />
                    <PasswordInput
                        id="session-logout-password"
                        v-model="sessionForm.password"
                        class="mt-1"
                        placeholder="Masukkan kata sandi Anda"
                    />
                    <InputError :message="sessionForm.errors.password" class="mt-1.5" />
                </div>

                <div class="flex justify-end gap-2.5 pt-2">
                    <SecondaryButton @click="confirmingSessionLogout = false">
                        Batal
                    </SecondaryButton>
                    <button
                        type="button"
                        @click="submitOtherSessionsLogout"
                        :disabled="sessionForm.processing"
                        class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                    >
                        Keluar Perangkat Lain
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>

