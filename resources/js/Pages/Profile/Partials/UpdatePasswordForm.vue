<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { KeyRound, CheckCircle2, ShieldAlert } from 'lucide-vue-next';

const props = defineProps<{
    status?: string | null;
}>();

const page = usePage();
const hasPassword = computed(() => page.props.auth.has_password !== false);

const passwordInput = ref<InstanceType<typeof PasswordInput> | null>(null);
const currentPasswordInput = ref<InstanceType<typeof PasswordInput> | null>(null);

const form = useForm({
    current_password: '',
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

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
        },
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
                passwordInput.value?.focus();
            }
            if (form.errors.current_password) {
                form.reset('current_password');
                currentPasswordInput.value?.focus();
            }
        },
    });
};
</script>

<template>
    <section id="keamanan" class="om-panel">
        <div class="om-panel-header border-l-4 border-l-emerald-600">
            <div class="flex items-center gap-2.5">
                <div class="p-2 rounded-xl bg-emerald-100/80 text-emerald-700 shrink-0">
                    <KeyRound class="w-4 h-4" />
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                        Keamanan &amp; Kata Sandi
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ hasPassword ? 'Gunakan kata sandi acak minimal 8 karakter dan perbarui secara berkala' : 'Buat kata sandi lokal agar Anda bisa masuk melalui Email selain Google' }}
                    </p>
                </div>
            </div>

            <span
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold shrink-0"
                :class="hasPassword ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-1 ring-amber-200'"
            >
                <CheckCircle2 v-if="hasPassword" class="w-3.5 h-3.5" />
                <ShieldAlert v-else class="w-3.5 h-3.5" />
                <span>{{ hasPassword ? 'Password Lokal Aktif' : 'Belum Ada Password Lokal' }}</span>
            </span>
        </div>

        <form @submit.prevent="updatePassword" class="p-5 sm:p-6 space-y-5">
            <div
                v-if="!hasPassword"
                class="rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-800 leading-relaxed"
            >
                Akun Anda terdaftar menggunakan Google dan belum memiliki kata sandi lokal. Isi kata sandi baru di bawah jika ingin mengaktifkan login dengan Email &amp; Password juga.
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div v-if="hasPassword" class="md:col-span-2 max-w-md">
                    <InputLabel for="current_password" value="Kata Sandi Saat Ini" />
                    <PasswordInput
                        id="current_password"
                        ref="currentPasswordInput"
                        v-model="form.current_password"
                        class="mt-1"
                        placeholder="Masukkan kata sandi saat ini"
                        autocomplete="current-password"
                    />
                    <InputError :message="form.errors.current_password" class="mt-1.5" />
                </div>

                <div>
                    <InputLabel for="new_password" value="Kata Sandi Baru" />
                    <PasswordInput
                        id="new_password"
                        ref="passwordInput"
                        v-model="form.password"
                        class="mt-1"
                        placeholder="Minimal 8 karakter"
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
                    <InputError :message="form.errors.password" class="mt-1.5" />
                </div>

                <div>
                    <InputLabel for="password_confirmation" value="Konfirmasi Kata Sandi Baru" />
                    <PasswordInput
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        class="mt-1"
                        placeholder="Ulangi kata sandi baru"
                        autocomplete="new-password"
                    />
                    <InputError :message="form.errors.password_confirmation" class="mt-1.5" />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <PrimaryButton
                    class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-xs font-bold"
                    :disabled="form.processing"
                >
                    {{ hasPassword ? 'Perbarui Kata Sandi' : 'Aktifkan Kata Sandi Lokal' }}
                </PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <span
                        v-if="form.recentlySuccessful || props.status === 'password-updated'"
                        class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-3 py-1.5 rounded-xl"
                    >
                        <CheckCircle2 class="w-3.5 h-3.5" />
                        <span>Kata sandi berhasil diperbarui</span>
                    </span>
                </Transition>
            </div>
        </form>
    </section>
</template>
