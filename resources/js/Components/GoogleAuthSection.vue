<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { AlertCircle, Loader2 } from 'lucide-vue-next';
import { isFirebaseAuthEnabled, signInWithFirebaseGoogle } from '@/firebase';

const props = defineProps<{
    mode: 'login' | 'register';
    googleEnabled?: boolean;
    firebaseEnabled?: boolean;
}>();

const page = usePage();
const loading = ref(false);
const localError = ref('');

const oauthError = computed(() => {
    if (localError.value) return localError.value;
    const errors = (page.props as any)?.errors || {};
    return errors.oauth as string | undefined;
});

const usesFirebaseAuth = computed(
    () => !props.googleEnabled && (Boolean(props.firebaseEnabled) || isFirebaseAuthEnabled)
);

const isAnyGoogleConfigured = computed(
    () => Boolean(props.googleEnabled) || usesFirebaseAuth.value
);

const buttonLabel = computed(() =>
    props.mode === 'register' ? 'Daftar dengan Google' : 'Masuk dengan Google'
);

async function handleFirebaseGoogleClick() {
    if (loading.value) return;
    localError.value = '';
    loading.value = true;

    try {
        const idToken = await signInWithFirebaseGoogle();
        router.post(
            route('auth.firebase.google'),
            {
                id_token: idToken,
                mode: props.mode,
            },
            {
                onFinish: () => {
                    loading.value = false;
                },
                onError: () => {
                    loading.value = false;
                },
            }
        );
    } catch (err: any) {
        localError.value = err?.message || 'Gagal terhubung ke autentikasi Google Firebase.';
        loading.value = false;
    }
}
</script>

<template>
    <div class="space-y-4">
        <!-- OAuth / Google Error Feedback -->
        <div
            v-if="oauthError"
            role="alert"
            class="flex items-start gap-2.5 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"
        >
            <AlertCircle class="w-4 h-4 shrink-0 mt-0.5 text-rose-700" aria-hidden="true" />
            <span>{{ oauthError }}</span>
        </div>

        <!-- Primary Google Auth Button -->
        <div>
            <a
                v-if="googleEnabled"
                :href="route('auth.google.redirect', { mode })"
                class="w-full min-h-[44px] inline-flex items-center justify-center gap-3 rounded-xl border border-slate-500 bg-white px-4 py-2.5 text-sm font-bold text-slate-900 shadow-2xs hover:bg-slate-50 active:bg-slate-100 transition-colors"
            >
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
                    <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
                    <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
                </svg>
                <span>{{ buttonLabel }}</span>
            </a>

            <button
                v-else-if="usesFirebaseAuth"
                type="button"
                @click="handleFirebaseGoogleClick"
                :disabled="loading"
                class="w-full min-h-[44px] inline-flex items-center justify-center gap-3 rounded-xl border border-slate-500 bg-white px-4 py-2.5 text-sm font-bold text-slate-900 shadow-2xs hover:bg-slate-50 active:bg-slate-100 transition-colors cursor-pointer disabled:opacity-60"
            >
                <Loader2 v-if="loading" class="h-5 w-5 animate-spin text-indigo-600 shrink-0" aria-hidden="true" />
                <svg v-else class="h-5 w-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
                    <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
                    <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
                </svg>
                <span>{{ loading ? 'Menghubungkan Google...' : buttonLabel }}</span>
            </button>

            <a
                v-else
                :href="route('auth.google.redirect', { mode })"
                class="w-full min-h-[44px] inline-flex items-center justify-center gap-3 rounded-xl border border-slate-500 bg-white px-4 py-2.5 text-sm font-bold text-slate-900 shadow-2xs hover:bg-slate-50 active:bg-slate-100 transition-colors"
            >
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
                    <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
                    <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
                </svg>
                <span>{{ buttonLabel }}</span>
            </a>

            <p v-if="!isAnyGoogleConfigured" class="mt-2 text-center text-xs text-slate-600">
                Konfigurasi <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded text-slate-800">FIREBASE_PROJECT_ID</code> atau OAuth Google di <code class="font-mono text-slate-800">.env</code> untuk mengaktifkan Login Google.
            </p>
        </div>

        <!-- Divider to Email Form -->
        <div class="relative flex items-center py-1">
            <div class="grow border-t border-slate-200"></div>
            <span class="mx-3 shrink text-xs font-semibold text-slate-600">
                atau lanjutkan dengan email
            </span>
            <div class="grow border-t border-slate-200"></div>
        </div>
    </div>
</template>
