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
    <div class="flex items-center space-x-2">
        <div class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500">
            <Globe v-if="teamContext.activeTeamId === 'all'" class="w-3.5 h-3.5 text-indigo-500" />
            <Users v-else class="w-3.5 h-3.5 text-indigo-500" />
            <span>Tim:</span>
        </div>
        <select
            :value="teamContext.activeTeamId"
            @change="switchTeam"
            class="rounded-lg border-slate-300 py-1.5 pl-3 pr-8 text-xs font-semibold text-slate-800 shadow-xs focus:border-indigo-500 focus:ring-indigo-500 bg-white hover:border-slate-400 transition"
        >
            <option v-if="teamContext.canAccessAll" value="all">
                Semua Tim (Konsolidasi)
            </option>
            <option
                v-for="team in teamContext.availableTeams"
                :key="team.id"
                :value="team.id.toString()"
            >
                {{ team.name }} ({{ team.code }})
            </option>
        </select>
    </div>
</template>

