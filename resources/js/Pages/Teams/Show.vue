<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Wallet, ShieldCheck } from 'lucide-vue-next';

const props = defineProps<{
    team: any;
    canManageMembers?: boolean;
}>();

function isAdvertiserMember(member: any): boolean {
    return (member.pivot?.is_advertiser || member.pivot?.team_role === 'advertiser')
        && member.pivot?.team_role !== 'leader';
}

function memberTypeBadge(member: any) {
    if (member.pivot?.team_role === 'leader') {
        return { label: 'Ketua Tim', sub: 'Entry Dealer', cls: 'bg-amber-100 text-amber-800' };
    }
    if (member.pivot?.is_finance || member.pivot?.team_role === 'finance') {
        return { label: 'Finance', sub: 'Pengelola Tim', cls: 'bg-cyan-100 text-cyan-800 ring-1 ring-inset ring-cyan-500/30' };
    }
    if (isAdvertiserMember(member)) {
        if (member.pivot?.is_junior_dealer) {
            return { label: 'JD Aktif', sub: 'Tagihan JD · Bisa Cair', cls: 'bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-500/30' };
        }
        return { label: 'Advertiser', sub: 'Tagihan JD', cls: 'bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-500/20' };
    }
    return { label: 'CS', sub: 'Customer Service', cls: 'bg-slate-100 text-slate-700' };
}

function toggleJuniorDealer(member: any) {
    if (!props.canManageMembers || !isAdvertiserMember(member)) return;
    router.patch(route('teams.members.toggle-jd', { team: props.team.id, user: member.id }), {
        is_junior_dealer: !member.pivot?.is_junior_dealer,
    }, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`Detail Tim - ${team.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        {{ team.name }} • {{ team.code }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Dealer: {{ team.leader?.name || '-' }} | Anggota Aktif: {{ team.active_members?.length || 0 }} / {{ team.max_members }} Orang
                    </p>
                </div>
                <Link :href="route('teams.index')" class="text-xs font-semibold text-slate-600 hover:text-slate-900">
                    &larr; Kembali ke Daftar Tim
                </Link>
            </div>
        </template>

        <div class="space-y-6">
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Daftar Anggota Tim &amp; Pengaturan JD</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Seluruh Advertiser non-leader menggunakan tarif Tagihan JD, dan hanya anggota berstatus <strong>JD Aktif</strong> yang dapat mencairkan profit dari paket Terkirim.
                        </p>
                    </div>
                </div>
                <!-- Kartu Mobile Anggota Tim -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="member in team.active_members"
                        :key="`m-mem-${member.id}`"
                        class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-2.5 shadow-2xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-sm text-slate-900 truncate">{{ member.name }}</div>
                                <div class="text-xs text-slate-600 truncate">{{ member.email }}</div>
                                <div v-if="member.cs_code" class="text-xs font-mono font-semibold text-indigo-700 mt-0.5">{{ member.cs_code }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold" :class="memberTypeBadge(member).cls">
                                    {{ memberTypeBadge(member).label }}
                                </span>
                                <div class="text-[11px] text-slate-600 mt-0.5">{{ memberTypeBadge(member).sub }}</div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-xs pt-2 border-t border-slate-100">
                            <span class="text-slate-600">Target: <strong class="text-indigo-700">{{ member.pivot.daily_box_target }} Box</strong> ({{ member.pivot.daily_order_target }} ord)/hari</span>
                        </div>

                        <div v-if="(canManageMembers && isAdvertiserMember(member)) || ($page.props as any).auth?.user?.global_role === 'owner'" class="flex flex-wrap items-center gap-2 pt-1">
                            <button
                                v-if="canManageMembers && isAdvertiserMember(member)"
                                type="button"
                                @click="toggleJuniorDealer(member)"
                                class="min-h-[44px] flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                                :class="member.pivot.is_junior_dealer
                                    ? 'bg-emerald-600 text-white border-emerald-600 hover:bg-emerald-700'
                                    : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'"
                            >
                                <Wallet v-if="member.pivot.is_junior_dealer" class="w-3.5 h-3.5" aria-hidden="true" />
                                <ShieldCheck v-else class="w-3.5 h-3.5 text-slate-500" aria-hidden="true" />
                                <span>{{ member.pivot.is_junior_dealer ? 'JD Aktif (Ubah ke Adv)' : 'Jadikan JD (Bisa Cair)' }}</span>
                            </button>
                            <Link
                                v-if="($page.props as any).auth?.user?.global_role === 'owner'"
                                :href="route('admin.menu-access.index', { tab: 'users', search: member.email })"
                                class="min-h-[44px] inline-flex items-center justify-center px-3 py-2 rounded-xl text-xs font-bold border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition"
                            >
                                Akses Menu
                            </Link>
                        </div>
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Nama Anggota</th>
                                <th class="px-4 py-3.5">Email</th>
                                <th class="px-4 py-3.5">Inisial / CS Code</th>
                                <th class="px-4 py-3.5 text-center">Peran &amp; Tipe Pencairan</th>
                                <th class="px-4 py-3.5 text-center">Target Closing/Hari</th>
                                <th class="px-4 py-3.5 text-center">Target Box/Hari</th>
                                <th class="px-4 py-3.5 text-center">Atur Status JD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in team.active_members" :key="member.id">
                                <td class="px-4 py-3 font-bold text-slate-900">{{ member.name }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ member.email }}</td>
                                <td class="px-4 py-3 font-mono font-semibold text-indigo-600">{{ member.cs_code }}</td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="memberTypeBadge(member).cls"
                                    >
                                        {{ memberTypeBadge(member).label }}
                                    </span>
                                    <div class="text-[11px] text-slate-600 mt-0.5">{{ memberTypeBadge(member).sub }}</div>
                                </td>
                                <td class="px-4 py-3 text-center font-bold text-slate-900">{{ member.pivot.daily_order_target }} Paket</td>
                                <td class="px-4 py-3 text-center font-bold text-indigo-600">{{ member.pivot.daily_box_target }} Box</td>
                                <td class="px-4 py-3 text-center">
                                    <div class="inline-flex flex-wrap items-center justify-center gap-1.5">
                                        <button
                                            v-if="canManageMembers && isAdvertiserMember(member)"
                                            type="button"
                                            @click="toggleJuniorDealer(member)"
                                            class="inline-flex items-center gap-1 px-3 py-1 rounded-xl text-[10px] font-bold border transition cursor-pointer"
                                            :class="member.pivot.is_junior_dealer
                                                ? 'bg-emerald-600 text-white border-emerald-600 hover:bg-emerald-700'
                                                : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'"
                                        >
                                            <Wallet v-if="member.pivot.is_junior_dealer" class="w-3 h-3" />
                                            <ShieldCheck v-else class="w-3 h-3 text-slate-400" />
                                            <span>{{ member.pivot.is_junior_dealer ? 'JD Aktif • Ubah ke Adv' : 'Jadikan JD • Bisa Cair' }}</span>
                                        </button>
                                        <Link
                                            v-if="($page.props as any).auth?.user?.global_role === 'owner'"
                                            :href="route('admin.menu-access.index', { tab: 'users', search: member.email })"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-bold border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition"
                                        >
                                            Akses Menu
                                        </Link>
                                        <span v-else-if="!(canManageMembers && isAdvertiserMember(member))" class="text-[10px] text-slate-400">-</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
