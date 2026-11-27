<script setup lang="ts">
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link } from '@inertiajs/vue3';
import { ShieldCheck } from 'lucide-vue-next';
</script>

<template>
    <div
        class="flex min-h-screen flex-col items-center justify-center bg-gradient-to-br from-slate-50 via-white to-indigo-50/50 px-4 py-8"
    >
        <div>
            <Link href="/" class="flex items-center gap-3">
                <ApplicationLogo class="h-12 w-12" />
                <div>
                    <div class="text-xl font-black text-slate-900 tracking-tight leading-none">Omsetin</div>
                    <div class="text-xs font-medium text-indigo-600 mt-0.5">omsetin.my.id</div>
                </div>
            </Link>
        </div>

        <div
            class="mt-6 w-full overflow-hidden bg-white px-6 py-6 shadow-md border border-slate-200/90 rounded-2xl sm:max-w-[440px]"
        >
            <slot />
        </div>

        <div class="mt-5 flex items-center gap-1.5 text-[11px] font-medium text-slate-400">
            <ShieldCheck class="w-3.5 h-3.5 text-emerald-500" />
            <span>Akses terenkripsi • Ekosistem Autentikasi Omsetin</span>
        </div>
    </div>
</template>
