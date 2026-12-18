<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { formatBox } from '@/utils/number';

defineProps<{
    teams: any[];
}>();

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val);
}
</script>

<template>
    <Head title="Manajemen Tim Operasional" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h2 class="text-xl font-bold leading-tight text-slate-900">
                    Daftar Tim Operasional
                </h2>
                <p class="text-xs text-slate-500 mt-1">
                    Isolasi hak akses, penanggung jawab Dealer, target omset, dan spend iklan harian
                </p>
            </div>
        </template>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div v-for="team in teams" :key="team.id" class="om-card">
                <div class="h-1.5 w-full" :class="team.is_active ? 'bg-indigo-600' : 'bg-slate-300'"></div>

                <div class="om-card-header">
                    <div>
                        <h3 class="font-extrabold text-slate-900 text-base">{{ team.name }}</h3>
                        <span class="inline-block mt-1 text-xs font-mono font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/70 px-2 py-0.5 rounded-md">{{ team.code }}</span>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-0.5 rounded-full ring-1 ring-inset" :class="team.is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-500/30' : 'bg-slate-100 text-slate-500 ring-slate-300'">
                        {{ team.is_active ? 'Aktif' : 'Non-Aktif' }}
                    </span>
                </div>

                <div class="om-card-body">
                    <div class="grid grid-cols-2 gap-2.5 text-xs">
                        <div class="om-card-tile">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Dealer</div>
                            <div class="font-bold text-slate-900 mt-1">{{ team.leader?.name || '-' }}</div>
                        </div>
                        <div class="om-card-tile">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Anggota</div>
                            <div class="font-bold text-indigo-700 mt-1">{{ team.active_members?.length || 0 }} / {{ team.max_members }} Orang</div>
                        </div>
                        <div class="om-card-tile">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Target Bulanan</div>
                            <div class="font-mono font-bold text-slate-900 mt-1">{{ formatCurrency(team.monthly_revenue_target) }}</div>
                        </div>
                        <div class="om-card-tile">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Volume Aktif</div>
                            <div class="font-bold text-indigo-700 mt-1">{{ formatBox(team.active_box_total || 0) }} Box <span class="font-normal text-slate-600">({{ team.orders_count }} ord)</span></div>
                        </div>
                    </div>
                </div>

                <div class="om-card-footer">
                    <Link
                        :href="route('teams.show', team.id)"
                        class="block text-center w-full bg-white hover:bg-indigo-600 hover:text-white text-indigo-700 text-xs font-bold py-2 rounded-xl transition border border-indigo-200 shadow-2xs"
                    >
                        Lihat Anggota &amp; Detail Tim &rarr;
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

