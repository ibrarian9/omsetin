<script setup lang="ts">
import { ref } from 'vue';
import { BookOpen, ChevronDown, ChevronUp, MousePointerClick } from 'lucide-vue-next';

defineProps<{
    canSyncReport?: boolean;
}>();

const showMiniGuide = ref<boolean>(false);
</script>

<template>
    <div class="om-panel">
        <div class="om-panel-header border-l-4 border-l-indigo-600">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                    <BookOpen class="w-4 h-4 text-indigo-600" />
                    <span>Panduan Singkat</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    3 langkah scan QR WA Business dan aturan pengambilan 1 ID terbaru per hari per nomor customer.
                </p>
            </div>

            <button
                type="button"
                @click="showMiniGuide = !showMiniGuide"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold shadow-xs transition cursor-pointer shrink-0"
            >
                <ChevronUp v-if="showMiniGuide" class="w-3.5 h-3.5 text-indigo-600" />
                <ChevronDown v-else class="w-3.5 h-3.5 text-indigo-600" />
                {{ showMiniGuide ? 'Tutup' : 'Buka Panduan' }}
            </button>
        </div>

        <div v-if="showMiniGuide" class="p-5 grid grid-cols-1 lg:grid-cols-12 gap-4 bg-white">
            <div class="lg:col-span-5 rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
                <div class="text-xs font-extrabold text-indigo-700 uppercase tracking-wide">
                    1. Alur 3 Langkah CS
                </div>
                <ol class="space-y-2 text-xs text-slate-700">
                    <li class="flex items-start gap-2.5 rounded-lg bg-white border border-slate-200 p-2.5">
                        <span class="shrink-0 w-5 h-5 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">1</span>
                        <span>Klik tombol <strong class="text-slate-900">Hubungkan WA Business</strong> lalu scan QR lewat WA Business di HP.</span>
                    </li>
                    <li class="flex items-start gap-2.5 rounded-lg bg-white border border-slate-200 p-2.5">
                        <span class="shrink-0 w-5 h-5 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">2</span>
                        <span>Pilih <strong>Tanggal Chat</strong>, lalu klik tombol <strong class="text-slate-900">Ambil &amp; Analisis ID Chat</strong>.</span>
                    </li>
                    <li class="flex items-start gap-2.5 rounded-lg bg-white border border-slate-200 p-2.5">
                        <span class="shrink-0 w-5 h-5 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">3</span>
                        <span>
                            Unduh hasil lewat tombol <strong class="text-slate-900">Download .txt</strong>
                            <template v-if="canSyncReport !== false">
                                atau klik <strong class="text-slate-900">Sync ke Report Chat</strong>.
                            </template>
                            <template v-else>
                                atau ekspor <strong class="text-slate-900">Excel / CSV</strong> di tabel bawah.
                            </template>
                        </span>
                    </li>
                </ol>
            </div>

            <div class="lg:col-span-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
                <div class="text-xs font-extrabold text-indigo-700 uppercase tracking-wide flex items-center gap-1.5">
                    <MousePointerClick class="w-3.5 h-3.5" />
                    2. Mana Tombol vs Bukan Tombol?
                </div>

                <div class="space-y-2 text-xs">
                    <div class="rounded-lg bg-white border border-slate-200 p-2.5 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-1.5 select-none pointer-events-none" aria-hidden="true">
                            <span class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white text-[11px] font-bold shadow-xs">Contoh Tombol</span>
                            <span class="px-2.5 py-1 rounded-lg bg-white border-2 border-slate-300 text-slate-700 text-[11px] font-bold shadow-xs">Tombol Outlined</span>
                        </div>
                        <p class="text-[11px] text-slate-600 leading-relaxed">
                            <strong class="text-slate-900">Bisa Diklik (Tombol):</strong> Berwarna penuh atau berbingkai tebal tegas + punya bayangan halus.
                        </p>
                    </div>

                    <div class="rounded-lg bg-white border border-slate-200 p-2.5 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-1.5 select-none pointer-events-none" aria-hidden="true">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-slate-100 border border-dashed border-slate-300 text-slate-700 text-[11px] font-semibold">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Terhubung
                            </span>
                            <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-dashed border-indigo-300 font-mono text-[11px] font-bold text-indigo-800">8900</span>
                        </div>
                        <p class="text-[11px] text-slate-600 leading-relaxed">
                            <strong class="text-slate-900">Bukan Tombol (Hanya Info):</strong> Label berbingkai putus-putus / angka biasa. Hanya penanda status &amp; kode ID.
                        </p>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-3 rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
                <div class="text-xs font-extrabold text-indigo-700 uppercase tracking-wide">
                    3. Tips Aturan ID Terbaru Harian
                </div>
                <ul class="rounded-lg bg-white border border-slate-200 p-3 space-y-1.5 text-[11px] text-slate-600 leading-relaxed list-disc pl-6">
                    <li>ID <strong class="text-slate-900">4&ndash;10 digit</strong> (cth: <strong class="font-mono text-slate-900">8900</strong>, <strong class="font-mono text-slate-900">9900110</strong>) diambil dari pesan Customer di hari tersebut.</li>
                    <li>Jika dalam <strong class="text-slate-900">1 hari ada 2, 3, atau lebih ID</strong> pada customer yang sama, sistem otomatis mengambil <strong class="text-slate-900">1 ID paling terbaru</strong> untuk masuk ke file <span class="font-mono">.txt</span>.</li>
                    <li>Angka <strong class="text-slate-900">Nomor HP</strong> (<span class="font-mono">08... / +62...</span>), harga, rekening, &amp; kode pos otomatis diabaikan.</li>
                    <li>Foto/video/stiker otomatis dilewati.</li>
                </ul>
            </div>
        </div>
    </div>
</template>

