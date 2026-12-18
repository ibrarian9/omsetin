<script setup lang="ts">
import { ref } from 'vue';
import { BookOpen, ChevronDown, ChevronUp } from 'lucide-vue-next';

defineProps<{
    canSyncReport?: boolean;
}>();

const showMiniGuide = ref<boolean>(false);
</script>

<template>
    <div class="om-panel">
        <div class="om-panel-header border-l-4 border-l-indigo-600">
            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                <BookOpen class="w-4 h-4 text-indigo-600" />
                <span>Alur Kerja 3 Langkah</span>
            </h3>

            <button
                type="button"
                @click="showMiniGuide = !showMiniGuide"
                class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold shadow-2xs transition cursor-pointer shrink-0"
            >
                <ChevronUp v-if="showMiniGuide" class="w-3.5 h-3.5 text-indigo-600" />
                <ChevronDown v-else class="w-3.5 h-3.5 text-indigo-600" />
                {{ showMiniGuide ? 'Tutup' : 'Cara Pakai' }}
            </button>
        </div>

        <div v-if="showMiniGuide" class="p-4 bg-white">
            <ol class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs text-slate-700">
                <li class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 p-3">
                    <span class="shrink-0 w-6 h-6 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">1</span>
                    <span>Klik <strong class="text-slate-900">Hubungkan WA Business</strong> lalu scan QR dari HP CS.</span>
                </li>
                <li class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 p-3">
                    <span class="shrink-0 w-6 h-6 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">2</span>
                    <span>Pilih tanggal chat lalu klik <strong class="text-slate-900">Ambil &amp; Analisis ID Chat</strong>.</span>
                </li>
                <li class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 p-3">
                    <span class="shrink-0 w-6 h-6 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">3</span>
                    <span>Klik <strong class="text-slate-900">Simpan ke Google Contacts</strong> agar nomor baru tersimpan otomatis ke HP CS.</span>
                </li>
            </ol>
        </div>
    </div>
</template>
