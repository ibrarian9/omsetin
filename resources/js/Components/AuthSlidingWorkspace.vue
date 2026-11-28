<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { BarChart3, ClipboardList, Wallet } from 'lucide-vue-next';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Checkbox from '@/Components/Checkbox.vue';
import GoogleAuthSection from '@/Components/GoogleAuthSection.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const props = withDefaults(
    defineProps<{
        initialMode?: 'login' | 'register';
        canResetPassword?: boolean;
        canRegister?: boolean;
        googleEnabled?: boolean;
        firebaseEnabled?: boolean;
        status?: string;
    }>(),
    {
        initialMode: 'login',
        canResetPassword: false,
        canRegister: true,
        googleEnabled: false,
        firebaseEnabled: false,
    }
);

const activeMode = ref<'login' | 'register'>(
    props.initialMode === 'register' && props.canRegister !== false ? 'register' : 'login'
);
const isDesktop = ref(true);

let mediaQuery: MediaQueryList | null = null;
function updateDesktopFlag() {
    isDesktop.value = mediaQuery ? mediaQuery.matches : window.innerWidth >= 1024;
}

watch(
    () => props.initialMode,
    (next) => {
        activeMode.value = next === 'register' && props.canRegister !== false ? 'register' : 'login';
    }
);

const loginForm = useForm({
    email: '',
    password: '',
    remember: false,
});

const registerForm = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const passwordStrength = computed(() => {
    const pw = registerForm.password || '';
    if (!pw) return null;
    let score = 0;
    if (pw.length >= 8) score++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
    if (/[0-9]/.test(pw) || /[^A-Za-z0-9]/.test(pw)) score++;
    if (score <= 1) return { label: 'Lemah', color: 'bg-rose-600', text: 'text-rose-700', width: 'w-1/3' };
    if (score === 2) return { label: 'Sedang', color: 'bg-amber-600', text: 'text-amber-800', width: 'w-2/3' };
    return { label: 'Kuat', color: 'bg-emerald-600', text: 'text-emerald-700', width: 'w-full' };
});

function syncBrowserPath(mode: 'login' | 'register') {
    if (typeof window === 'undefined') return;
    try {
        const targetUrl = mode === 'register' ? route('register') : route('login');
        const targetPath = new URL(targetUrl, window.location.origin).pathname;
        if (window.location.pathname !== targetPath) {
            window.history.pushState(window.history.state, '', targetUrl);
        }
    } catch {
        // Ignore route resolution mismatch in isolated environments
    }
}

function switchMode(target: 'login' | 'register') {
    if (target === 'register' && props.canRegister === false) return;
    if (activeMode.value === target) return;

    loginForm.clearErrors();
    registerForm.clearErrors();
    activeMode.value = target;
    syncBrowserPath(target);
}

function handlePopState() {
    if (typeof window === 'undefined') return;
    const wantsRegister = window.location.pathname.includes('/register') && props.canRegister !== false;
    activeMode.value = wantsRegister ? 'register' : 'login';
}

onMounted(() => {
    mediaQuery = window.matchMedia('(min-width: 1024px)');
    updateDesktopFlag();
    mediaQuery.addEventListener('change', updateDesktopFlag);
    window.addEventListener('popstate', handlePopState);
});

onBeforeUnmount(() => {
    mediaQuery?.removeEventListener('change', updateDesktopFlag);
    window.removeEventListener('popstate', handlePopState);
});

function submitLogin() {
    loginForm.post(route('login'), {
        onFinish: () => {
            loginForm.reset('password');
        },
    });
}

function submitRegister() {
    registerForm.post(route('register'), {
        onFinish: () => {
            registerForm.reset('password', 'password_confirmation');
        },
    });
}

const highlights = [
    {
        icon: ClipboardList,
        title: 'Daftar Order & Resi Terpadu',
        desc: 'Catat order COD atau transfer, impor dari chat WA atau AI, dan pantau detail pengiriman secara instan.',
    },
    {
        icon: BarChart3,
        title: 'Kontrol Spend Iklan Harian',
        desc: 'Rekap belanja iklan harian plus PPN 1%, biaya per chat, dan performa ROAS masing-masing pengiklan.',
    },
    {
        icon: Wallet,
        title: 'Rekon COD & Pencairan JD',
        desc: 'Cocokkan dana COD yang cair dari kurir serta lacak saldo siap cair Junior Dealer dengan akurat.',
    },
];
</script>

<template>
    <GuestLayout variant="stage">
        <Head :title="activeMode === 'register' ? 'Daftar Akun' : 'Masuk'" />

        <!-- Dual-Column Sliding Auth Stage: Register on Left, Login on Right -->
        <div class="relative rounded-3xl border border-slate-200/90 bg-white shadow-xl shadow-slate-900/5 lg:grid lg:grid-cols-2 lg:min-h-[660px] overflow-hidden">
            <!-- LEFT PANEL: REGISTER FORM -->
            <section
                aria-label="Formulir daftar akun"
                :aria-hidden="activeMode !== 'register' ? 'true' : undefined"
                :inert="isDesktop && activeMode !== 'register' ? true : undefined"
                class="bg-white px-6 py-7 sm:px-9 sm:py-9 lg:px-11 lg:py-10 flex-col justify-between transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                :class="activeMode === 'register'
                    ? 'flex opacity-100 translate-x-0 pointer-events-auto'
                    : 'hidden lg:flex lg:opacity-0 lg:-translate-x-8 lg:pointer-events-none'"
            >
                <!-- Header Strip -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/"
                        class="inline-flex items-center gap-2.5 rounded-xl py-1 pr-2 text-slate-900"
                    >
                        <ApplicationLogo class="h-9 w-9 shrink-0 shadow-xs" />
                        <div>
                            <div class="text-base font-extrabold tracking-tight text-slate-900 leading-none">Omsetin</div>
                            <div class="text-[11px] font-medium text-slate-600 mt-1">Operasional &amp; Keuangan</div>
                        </div>
                    </Link>

                    <div
                        role="tablist"
                        aria-label="Pilih mode akun"
                        class="inline-flex items-center rounded-xl bg-slate-100 p-1 border border-slate-200/80"
                    >
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeMode === 'register'"
                            @click="switchMode('register')"
                            class="min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs transition-all cursor-pointer"
                            :class="activeMode === 'register'
                                ? 'bg-white text-slate-900 font-bold shadow-xs'
                                : 'text-slate-600 hover:text-slate-900 font-semibold'"
                        >
                            Daftar
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeMode === 'login'"
                            @click="switchMode('login')"
                            class="min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs transition-all cursor-pointer"
                            :class="activeMode === 'login'
                                ? 'bg-white text-slate-900 font-bold shadow-xs'
                                : 'text-slate-600 hover:text-slate-900 font-semibold'"
                        >
                            Masuk
                        </button>
                    </div>
                </div>

                <!-- Register Form Body -->
                <div class="flex-1 flex flex-col justify-center py-5">
                    <div class="w-full max-w-[400px] mx-auto">
                        <div class="mb-4">
                            <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                                Buat Akun Baru
                            </h1>
                            <p class="mt-1 text-sm text-slate-600 leading-relaxed">
                                Daftar cepat dengan Google atau lengkapi data akun di bawah ini.
                            </p>
                        </div>

                        <GoogleAuthSection
                            mode="register"
                            :google-enabled="googleEnabled"
                            :firebase-enabled="firebaseEnabled"
                        />

                        <form @submit.prevent="submitRegister" class="mt-4 space-y-3.5">
                            <div>
                                <InputLabel for="reg-name" value="Nama Lengkap" class="text-slate-800 font-semibold" />
                                <TextInput
                                    id="reg-name"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="registerForm.name"
                                    placeholder="Nama lengkap Anda"
                                    required
                                    autocomplete="name"
                                />
                                <InputError class="mt-1" :message="registerForm.errors.name" />
                            </div>

                            <div>
                                <InputLabel for="reg-email" value="Email" class="text-slate-800 font-semibold" />
                                <TextInput
                                    id="reg-email"
                                    type="email"
                                    class="mt-1 block w-full"
                                    v-model="registerForm.email"
                                    placeholder="nama@email.com"
                                    required
                                    autocomplete="username"
                                />
                                <InputError class="mt-1" :message="registerForm.errors.email" />
                            </div>

                            <div>
                                <InputLabel for="reg-password" value="Kata Sandi" class="text-slate-800 font-semibold" />
                                <PasswordInput
                                    id="reg-password"
                                    class="mt-1"
                                    v-model="registerForm.password"
                                    placeholder="Minimal 8 karakter"
                                    required
                                    autocomplete="new-password"
                                />

                                <div v-if="passwordStrength" class="mt-2 space-y-1">
                                    <div class="h-1.5 w-full rounded-full bg-slate-200 overflow-hidden">
                                        <div class="h-full transition-all duration-200 rounded-full" :class="[passwordStrength.color, passwordStrength.width]"></div>
                                    </div>
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="text-slate-600">Kekuatan kata sandi</span>
                                        <span class="font-bold" :class="passwordStrength.text">{{ passwordStrength.label }}</span>
                                    </div>
                                </div>

                                <InputError class="mt-1" :message="registerForm.errors.password" />
                            </div>

                            <div>
                                <InputLabel for="reg-password-confirmation" value="Konfirmasi Kata Sandi" class="text-slate-800 font-semibold" />
                                <PasswordInput
                                    id="reg-password-confirmation"
                                    class="mt-1"
                                    v-model="registerForm.password_confirmation"
                                    placeholder="Ulangi kata sandi"
                                    required
                                    autocomplete="new-password"
                                />
                                <InputError class="mt-1" :message="registerForm.errors.password_confirmation" />
                            </div>

                            <button
                                type="submit"
                                :disabled="registerForm.processing"
                                class="w-full min-h-[44px] inline-flex items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-xs hover:bg-indigo-700 active:bg-indigo-800 disabled:opacity-60 transition-colors cursor-pointer"
                            >
                                {{ registerForm.processing ? 'Mendaftarkan...' : 'Daftar dengan Email' }}
                            </button>
                        </form>

                        <div class="mt-5 pt-4 border-t border-slate-200 text-center text-sm text-slate-600">
                            Sudah punya akun?
                            <button
                                type="button"
                                @click="switchMode('login')"
                                class="inline-flex items-center min-h-[44px] font-bold text-indigo-700 hover:text-indigo-800 hover:underline ms-1 rounded px-1.5 cursor-pointer"
                            >
                                Masuk di sini
                            </button>
                        </div>
                    </div>
                </div>

                <div class="text-[11px] text-slate-600 text-center sm:text-left">
                    Setelah mendaftar, hubungi Owner atau Ketua Tim untuk masuk ke tim aktif.
                </div>
            </section>

            <!-- RIGHT PANEL: LOGIN FORM -->
            <section
                aria-label="Formulir masuk"
                :aria-hidden="activeMode !== 'login' ? 'true' : undefined"
                :inert="isDesktop && activeMode !== 'login' ? true : undefined"
                class="bg-white px-6 py-7 sm:px-9 sm:py-9 lg:px-11 lg:py-10 flex-col justify-between transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                :class="activeMode === 'login'
                    ? 'flex opacity-100 translate-x-0 pointer-events-auto'
                    : 'hidden lg:flex lg:opacity-0 lg:translate-x-8 lg:pointer-events-none'"
            >
                <!-- Header Strip -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/"
                        class="inline-flex items-center gap-2.5 rounded-xl py-1 pr-2 text-slate-900"
                    >
                        <ApplicationLogo class="h-9 w-9 shrink-0 shadow-xs" />
                        <div>
                            <div class="text-base font-extrabold tracking-tight text-slate-900 leading-none">Omsetin</div>
                            <div class="text-[11px] font-medium text-slate-600 mt-1">Operasional &amp; Keuangan</div>
                        </div>
                    </Link>

                    <div
                        v-if="canRegister !== false"
                        role="tablist"
                        aria-label="Pilih mode akun"
                        class="inline-flex items-center rounded-xl bg-slate-100 p-1 border border-slate-200/80"
                    >
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeMode === 'register'"
                            @click="switchMode('register')"
                            class="min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs transition-all cursor-pointer"
                            :class="activeMode === 'register'
                                ? 'bg-white text-slate-900 font-bold shadow-xs'
                                : 'text-slate-600 hover:text-slate-900 font-semibold'"
                        >
                            Daftar
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeMode === 'login'"
                            @click="switchMode('login')"
                            class="min-h-[38px] px-3.5 py-1.5 rounded-lg text-xs transition-all cursor-pointer"
                            :class="activeMode === 'login'
                                ? 'bg-white text-slate-900 font-bold shadow-xs'
                                : 'text-slate-600 hover:text-slate-900 font-semibold'"
                        >
                            Masuk
                        </button>
                    </div>
                </div>

                <!-- Login Form Body -->
                <div class="flex-1 flex flex-col justify-center py-6">
                    <div class="w-full max-w-[400px] mx-auto">
                        <div class="mb-5">
                            <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                                Selamat datang kembali
                            </h1>
                            <p class="mt-1.5 text-sm text-slate-600 leading-relaxed">
                                Masuk menggunakan akun Google atau email tim Anda.
                            </p>
                        </div>

                        <div
                            v-if="status"
                            role="status"
                            class="mb-4 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-700"
                        >
                            {{ status }}
                        </div>

                        <GoogleAuthSection
                            mode="login"
                            :google-enabled="googleEnabled"
                            :firebase-enabled="firebaseEnabled"
                        />

                        <form @submit.prevent="submitLogin" class="mt-5 space-y-4">
                            <div>
                                <InputLabel for="login-email" value="Email" class="text-slate-800 font-semibold" />
                                <TextInput
                                    id="login-email"
                                    type="email"
                                    class="mt-1.5 block w-full"
                                    v-model="loginForm.email"
                                    placeholder="nama@email.com"
                                    required
                                    autofocus
                                    autocomplete="username"
                                />
                                <InputError class="mt-1.5" :message="loginForm.errors.email" />
                            </div>

                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <InputLabel for="login-password" value="Kata Sandi" class="text-slate-800 font-semibold" />
                                    <Link
                                        v-if="canResetPassword"
                                        :href="route('password.request')"
                                        class="inline-flex items-center min-h-[44px] px-1 text-xs font-bold text-indigo-700 hover:text-indigo-800 hover:underline rounded"
                                    >
                                        Lupa kata sandi?
                                    </Link>
                                </div>

                                <PasswordInput
                                    id="login-password"
                                    class="mt-1"
                                    v-model="loginForm.password"
                                    placeholder="Masukkan kata sandi"
                                    required
                                    autocomplete="current-password"
                                />

                                <InputError class="mt-1.5" :message="loginForm.errors.password" />
                            </div>

                            <div class="flex items-center justify-between">
                                <label class="inline-flex items-center min-h-[44px] cursor-pointer">
                                    <Checkbox name="remember" v-model:checked="loginForm.remember" />
                                    <span class="ms-2.5 text-sm text-slate-700">Ingat saya di perangkat ini</span>
                                </label>
                            </div>

                            <button
                                type="submit"
                                :disabled="loginForm.processing"
                                class="w-full min-h-[44px] inline-flex items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-xs hover:bg-indigo-700 active:bg-indigo-800 disabled:opacity-60 transition-colors cursor-pointer"
                            >
                                {{ loginForm.processing ? 'Memproses...' : 'Masuk dengan Email' }}
                            </button>
                        </form>

                        <div
                            v-if="canRegister !== false"
                            class="mt-6 pt-4 border-t border-slate-200 text-center text-sm text-slate-600"
                        >
                            Belum punya akun?
                            <button
                                type="button"
                                @click="switchMode('register')"
                                class="inline-flex items-center min-h-[44px] font-bold text-indigo-700 hover:text-indigo-800 hover:underline ms-1 rounded px-1.5 cursor-pointer"
                            >
                                Daftar sekarang
                            </button>
                        </div>
                    </div>
                </div>

                <div class="text-[11px] text-slate-600 text-center sm:text-left">
                    Hak akses menu menyesuaikan peran aktif tim Anda setelah berhasil masuk.
                </div>
            </section>

            <!-- DESKTOP SMOOTH SLIDING OVERLAY PANEL (Left during Login -> glides Right for Register) -->
            <aside
                aria-label="Ringkasan alur operasional"
                class="hidden lg:flex lg:flex-col lg:justify-between lg:absolute lg:inset-y-0 lg:left-0 lg:w-1/2 lg:z-20 bg-slate-900 text-white p-11 transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] shadow-2xl"
                :class="activeMode === 'register' ? 'translate-x-full' : 'translate-x-0'"
            >
                <div class="space-y-6">
                    <div class="space-y-2.5">
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-indigo-300">
                            <span class="h-0.5 w-6 bg-indigo-400 rounded-full"></span>
                            <span>{{ activeMode === 'register' ? 'Bergabung Ke Tim' : 'Ruang Kerja Operasional' }}</span>
                        </div>
                        <h2 class="text-2xl font-extrabold leading-snug text-white tracking-tight">
                            {{
                                activeMode === 'register'
                                    ? 'Siapkan akun untuk mencatat order, chat CS, dan analisa iklan lebih rapi.'
                                    : 'Pantau order harian, spend iklan, dan pencairan tim dalam satu alur.'
                            }}
                        </h2>
                        <p class="text-sm leading-relaxed text-slate-300">
                            Setiap anggota tim melihat data dan laporan sesuai dengan peran operasional hariannya.
                        </p>
                    </div>

                    <div class="space-y-3 pt-1">
                        <div
                            v-for="item in highlights"
                            :key="item.title"
                            class="rounded-2xl bg-slate-800/75 border border-slate-700/80 p-4 flex items-start gap-3.5"
                        >
                            <div class="p-2.5 rounded-xl bg-indigo-500/15 border border-indigo-400/25 text-indigo-300 shrink-0">
                                <component :is="item.icon" class="w-4 h-4" aria-hidden="true" />
                            </div>
                            <div class="min-w-0">
                                <div class="text-sm font-bold text-white leading-snug">
                                    {{ item.title }}
                                </div>
                                <p class="text-xs leading-relaxed text-slate-300 mt-1">
                                    {{ item.desc }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="space-y-4 border-t border-slate-800 pt-5">
                    <div v-if="canRegister !== false" class="flex items-center justify-between gap-3">
                        <span class="text-xs text-slate-300">
                            {{ activeMode === 'login' ? 'Belum punya akun anggota?' : 'Sudah terdaftar di sistem?' }}
                        </span>
                        <button
                            type="button"
                            @click="switchMode(activeMode === 'login' ? 'register' : 'login')"
                            class="min-h-[40px] px-4 py-2 rounded-xl border border-slate-600 bg-slate-800 hover:bg-slate-700 text-xs font-bold text-white transition cursor-pointer shrink-0"
                        >
                            {{ activeMode === 'login' ? 'Buka Formulir Daftar' : 'Buka Formulir Masuk' }}
                        </button>
                    </div>
                    <p class="text-[11px] leading-relaxed text-slate-400">
                        Mendukung peran Owner, Akuntansi, Ketua Tim, Finance Tim, Advertiser, Junior Dealer, dan CS.
                    </p>
                </div>
            </aside>

            <!-- MOBILE SUMMARY PANEL (Cleanly stacked beneath active form below 1024px) -->
            <aside
                aria-label="Ringkasan fitur"
                class="lg:hidden bg-slate-900 text-white px-6 py-7 sm:px-9 space-y-4 border-t border-slate-800"
            >
                <div class="text-xs font-bold uppercase tracking-wider text-indigo-300">
                    Ruang Kerja Operasional
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div
                        v-for="item in highlights"
                        :key="item.title"
                        class="rounded-xl bg-slate-800/75 border border-slate-700/80 p-3.5"
                    >
                        <div class="text-xs font-bold text-white">{{ item.title }}</div>
                        <p class="text-[11px] text-slate-300 mt-1 leading-relaxed">{{ item.desc }}</p>
                    </div>
                </div>
            </aside>
        </div>
    </GuestLayout>
</template>
