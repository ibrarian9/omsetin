<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Building2, Crown, ArrowRight } from 'lucide-vue-next';

export interface ProfileMembership {
    team_id: number;
    team_name: string;
    team_code: string;
    team_active: boolean;
    member_active: boolean;
    role_label: string;
    billing_tier: string | null;
    is_leader: boolean;
    is_junior_dealer: boolean;
}

defineProps<{
    memberships: ProfileMembership[];
    globalRole?: string;
}>();
</script>

<template>
    <section class="om-panel">
        <div class="om-panel-header border-l-4 border-l-violet-600">
            <div class="flex items-center gap-2.5">
                <div class="p-2 rounded-xl bg-violet-100/80 text-violet-700 shrink-0">
                    <Building2 class="w-4 h-4" />
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                        Keanggotaan &amp; Peran Tim Operasional
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Daftar tim beserta status peran Dealer, Advertiser, Junior Dealer, atau CS Anda
                    </p>
                </div>
            </div>
        </div>

        <div class="p-5 sm:p-6">
            <div v-if="memberships && memberships.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div
                    v-for="m in memberships"
                    :key="m.team_id"
                    class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 flex flex-col justify-between gap-3"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-extrabold text-sm text-slate-900">{{ m.team_name }}</span>
                                <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-600">
                                    {{ m.team_code }}
                                </span>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <span
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] font-bold"
                                    :class="m.is_leader
                                        ? 'bg-amber-100 text-amber-800'
                                        : (m.is_junior_dealer ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800')"
                                >
                                    <Crown v-if="m.is_leader" class="w-3 h-3" />
                                    <span>{{ m.role_label }}</span>
                                </span>

                                <span
                                    v-if="m.billing_tier"
                                    class="px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-white border border-slate-200 text-slate-700"
                                >
                                    Tarif: {{ m.billing_tier }}
                                </span>
                            </div>
                        </div>

                        <span
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                            :class="m.member_active && m.team_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'"
                        >
                            {{ m.member_active && m.team_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="pt-2 border-t border-slate-200/80 flex items-center justify-between text-xs">
                        <span class="text-slate-500">
                            {{ m.is_junior_dealer ? 'Berhak pencairan profit order Terkirim' : (m.is_leader ? 'Tarif Entry Dealer (Ketua Tim / Upline)' : (m.billing_tier ? 'Tarif Tagihan JD (Tanpa pencairan terpisah)' : 'Penanganan order closing')) }}
                        </span>
                        <Link
                            :href="route('teams.show', m.team_id)"
                            class="inline-flex items-center gap-1 font-bold text-indigo-600 hover:text-indigo-800"
                        >
                            <span>Detail Tim</span>
                            <ArrowRight class="w-3.5 h-3.5" />
                        </Link>
                    </div>
                </div>
            </div>

            <div
                v-else
                class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600"
            >
                <span v-if="globalRole === 'owner' || globalRole === 'accounting'">
                    Akun <strong>{{ globalRole === 'owner' ? 'Owner' : 'Akuntansi' }}</strong> memiliki akses pemantauan dan pengelolaan penuh ke seluruh tim aktif melalui menu Kelola Tim.
                </span>
                <span v-else>
                    Akun Anda belum terhubung sebagai anggota aktif pada tim operasional mana pun. Hubungi Owner atau Dealer tim Anda untuk dimasukkan ke daftar anggota.
                </span>
            </div>
        </div>
    </section>
</template>

