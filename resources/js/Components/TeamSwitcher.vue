<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Users, Globe } from 'lucide-vue-next';

const page = usePage();
const teamContext = computed(() => (page.props as any).teamContext || { activeTeamId: 'all', canAccessAll: false, availableTeams: [] });

function switchTeam(e: Event) {
    const target = e.target as HTMLSelectElement;
    router.post(route('team-context.switch'), {
        team_id: target.value,
    }, {
        preserveScroll: true,
        preserveState: false,
    });
}
</script>

<template>
    <div class="flex items-center gap-1.5 sm:gap-2 min-w-0">
        <div class="hidden sm:flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500 shrink-0">
            <Globe v-if="teamContext.activeTeamId === 'all'" class="w-3.5 h-3.5 text-indigo-500" />
            <Users v-else class="w-3.5 h-3.5 text-indigo-500" />
            <span>Tim:</span>
        </div>
        <select
            v-if="teamContext.canAccessAll || (teamContext.availableTeams?.length || 0) > 1"
            :value="teamContext.activeTeamId"
            @change="switchTeam"
            aria-label="Pilih tim aktif"
            class="min-h-[40px] sm:min-h-0 max-w-[148px] sm:max-w-none truncate rounded-lg border-slate-300 py-1.5 pl-2.5 sm:pl-3 pr-7 sm:pr-8 text-xs font-semibold text-slate-800 shadow-xs focus:border-indigo-500 focus:ring-indigo-500 bg-white hover:border-slate-400 transition"
        >
            <option v-if="teamContext.canAccessAll" value="all">
                Semua Tim • Konsolidasi
            </option>
            <option
                v-for="team in teamContext.availableTeams"
                :key="team.id"
                :value="team.id.toString()"
            >
                {{ team.name }} ({{ team.code }})
            </option>
        </select>
        <span
            v-else
            class="inline-flex items-center max-w-[156px] sm:max-w-none truncate rounded-lg border border-dashed border-slate-300 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 select-none"
            title="Tim terkunci ke akun Anda (bukan tombol)"
        >
            {{ teamContext.availableTeams?.[0] ? `${teamContext.availableTeams[0].name} (${teamContext.availableTeams[0].code})` : 'Belum Ada Tim' }}
        </span>
    </div>
</template>

