<script setup lang="ts">
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import { Trash2, AlertTriangle } from 'lucide-vue-next';

const page = usePage();
const user = computed(() => page.props.auth.user);
const hasPassword = computed(() => page.props.auth.has_password !== false);

const confirmingUserDeletion = ref(false);
const passwordInput = ref<InstanceType<typeof PasswordInput> | null>(null);
const emailInput = ref<InstanceType<typeof TextInput> | null>(null);

const form = useForm({
    password: '',
    confirm_email: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    nextTick(() => {
        if (hasPassword.value) {
            passwordInput.value?.focus();
        } else {
            emailInput.value?.focus();
        }
    });
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => {
            if (hasPassword.value) {
                passwordInput.value?.focus();
            } else {
                emailInput.value?.focus();
            }
        },
        onFinish: () => {
            form.reset();
        },
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;
    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="om-panel border-rose-200/80">
        <div class="om-panel-header border-l-4 border-l-rose-600 bg-rose-50/40">
            <div class="flex items-center gap-2.5">
                <div class="p-2 rounded-xl bg-rose-100 text-rose-700 shrink-0">
                    <AlertTriangle class="w-4 h-4" />
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                        Zona Berbahaya — Hapus Akun
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Menonaktifkan dan menghapus akun Anda secara permanen dari akses aplikasi
                    </p>
                </div>
            </div>
        </div>

        <div class="p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <p class="text-xs text-slate-600 max-w-2xl leading-relaxed">
                Pastikan seluruh tugas operasional dan rekap tim sudah tersimpan sebelum menghapus akun. Untuk keamanan organisasi, akun berstatus Dealer tim aktif perlu dialihkan kepemilikannya terlebih dahulu.
            </p>

            <DangerButton
                @click="confirmUserDeletion"
                class="shrink-0 rounded-xl px-4 py-2.5 text-xs font-bold inline-flex items-center gap-1.5"
            >
                <Trash2 class="w-3.5 h-3.5" />
                <span>Hapus Akun Saya</span>
            </DangerButton>
        </div>

        <Modal :show="confirmingUserDeletion" @close="closeModal">
            <div class="p-6 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900">
                    Konfirmasi Penghapusan Akun
                </h2>

                <p class="text-xs text-slate-600 leading-relaxed">
                    <span v-if="hasPassword">
                        Apakah Anda yakin ingin menghapus akun <strong>{{ user.email }}</strong>? Masukkan kata sandi Anda untuk mengonfirmasi.
                    </span>
                    <span v-else>
                        Apakah Anda yakin ingin menghapus akun <strong>{{ user.email }}</strong>? Ketik alamat email Anda secara persis di bawah untuk mengonfirmasi.
                    </span>
                </p>

                <div v-if="hasPassword">
                    <InputLabel for="delete-password" value="Kata Sandi" class="sr-only" />
                    <PasswordInput
                        id="delete-password"
                        ref="passwordInput"
                        v-model="form.password"
                        class="mt-1"
                        placeholder="Masukkan kata sandi saat ini"
                        @keyup.enter="deleteUser"
                    />
                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div v-else>
                    <InputLabel for="delete-confirm-email" value="Ketik Email Konfirmasi" />
                    <TextInput
                        id="delete-confirm-email"
                        ref="emailInput"
                        v-model="form.confirm_email"
                        type="email"
                        class="mt-1 block w-full rounded-xl"
                        :placeholder="user.email"
                        @keyup.enter="deleteUser"
                    />
                    <InputError :message="form.errors.confirm_email" class="mt-2" />
                </div>

                <div class="pt-2 flex justify-end gap-2.5">
                    <SecondaryButton @click="closeModal">
                        Batal
                    </SecondaryButton>

                    <DangerButton
                        class="rounded-xl px-4 py-2 text-xs font-bold"
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="deleteUser"
                    >
                        Ya, Hapus Akun
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
