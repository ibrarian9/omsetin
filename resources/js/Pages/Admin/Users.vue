<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { notifyInfo, notifySuccess } from '@/utils/notifications';
import {
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Copy,
    Edit3,
    KeyRound,
    Megaphone,
    MessageSquareCheck,
    Power,
    RefreshCw,
    Search,
    ShieldCheck,
    UserPlus,
    Users,
    X,
} from 'lucide-vue-next';

interface TeamSummary {
    team_id: number;
    name: string;
    code: string;
    team_role: string;
}

interface PrimaryMembership {
    team_id: number;
    team_name: string;
    team_code: string;
    team_role: string;
    is_advertiser: boolean;
    is_junior_dealer: boolean;
    is_cs: boolean;
    is_finance: boolean;
    handling_mode: string | null;
    daily_box_target: number;
}

interface AdminUserRow {
    id: number;
    name: string;
    email: string;
    global_role: 'owner' | 'accounting' | 'member';
    cs_code: string | null;
    aliases: string[];
    is_active: boolean;
    has_google: boolean;
    has_password: boolean;
    effective_role_key: string;
    effective_role_label: string;
    role_preset: string;
    primary_membership: PrimaryMembership | null;
    teams_summary: TeamSummary[];
    created_at: string | null;
}

interface RolePresetOption {
    key: string;
    label: string;
    description: string;
    requires_team: boolean;
}

const props = defineProps<{
    users: AdminUserRow[];
    teams: Array<{ id: number; code: string; name: string }>;
    rolePresets: RolePresetOption[];
    summary: {
        total: number;
        active: number;
        inactive: number;
        advertisers: number;
        cs: number;
    };
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any)?.auth?.user?.id || 0));

const searchQuery = ref('');
const roleFilter = ref<string>('all');
const teamFilter = ref<string>('all');
const statusFilter = ref<'all' | 'active' | 'inactive'>('all');

const filteredUsers = computed<AdminUserRow[]>(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return (props.users || []).filter((u) => {
        if (statusFilter.value === 'active' && !u.is_active) return false;
        if (statusFilter.value === 'inactive' && u.is_active) return false;
        if (roleFilter.value !== 'all' && u.effective_role_key !== roleFilter.value) return false;
        if (teamFilter.value !== 'all') {
            const targetId = Number(teamFilter.value);
            const inTeam = u.teams_summary.some((t) => Number(t.team_id) === targetId);
            if (!inTeam) return false;
        }
        if (!q) return true;
        return (
            u.name.toLowerCase().includes(q)
            || u.email.toLowerCase().includes(q)
            || (u.cs_code || '').toLowerCase().includes(q)
        );
    });
});

// Create / Edit User Modal
const isFormModalOpen = ref(false);
const editingUser = ref<AdminUserRow | null>(null);
const showAdvancedFlags = ref(false);

const userForm = useForm({
    name: '',
    email: '',
    password: '',
    role_preset: 'advertiser',
    team_id: '' as string | number,
    cs_code: '',
    aliases: '',
    use_advanced_flags: false,
    is_advertiser: true,
    is_junior_dealer: false,
    is_cs: false,
    is_finance: false,
    handling_mode: 'shared_cs' as string,
    daily_box_target: 0,
    is_active: true,
});

const selectedPresetMeta = computed<RolePresetOption | null>(
    () => props.rolePresets.find((p) => p.key === userForm.role_preset) || null
);

function syncFlagsFromPreset(preset: string) {
    if (preset === 'advertiser') {
        userForm.is_advertiser = true;
        userForm.is_junior_dealer = false;
        userForm.is_cs = false;
        userForm.is_finance = false;
        userForm.handling_mode = 'shared_cs';
    } else if (preset === 'advertiser_cs') {
        userForm.is_advertiser = true;
        userForm.is_junior_dealer = false;
        userForm.is_cs = true;
        userForm.is_finance = false;
        userForm.handling_mode = 'self_cs';
    } else if (preset === 'junior_dealer') {
        userForm.is_advertiser = true;
        userForm.is_junior_dealer = true;
        userForm.is_cs = false;
        userForm.is_finance = false;
        userForm.handling_mode = 'shared_cs';
    } else if (preset === 'cs') {
        userForm.is_advertiser = false;
        userForm.is_junior_dealer = false;
        userForm.is_cs = true;
        userForm.is_finance = false;
        userForm.handling_mode = 'shared_cs';
    } else if (preset === 'finance') {
        userForm.is_advertiser = false;
        userForm.is_junior_dealer = false;
        userForm.is_cs = false;
        userForm.is_finance = true;
        userForm.handling_mode = 'shared_cs';
    } else if (preset === 'leader') {
        userForm.is_advertiser = true;
        userForm.is_junior_dealer = false;
        userForm.is_cs = false;
        userForm.is_finance = false;
        userForm.handling_mode = 'shared_cs';
    } else {
        userForm.is_advertiser = false;
        userForm.is_junior_dealer = false;
        userForm.is_cs = false;
        userForm.is_finance = false;
    }

    if (selectedPresetMeta.value?.requires_team && !userForm.team_id && props.teams.length > 0) {
        userForm.team_id = props.teams[0].id;
    }
}

function generateRandomPassword(length = 12): string {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$';
    let out = '';
    for (let i = 0; i < length; i++) {
        out += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return out;
}

async function copyText(text: string, label: string) {
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
        notifySuccess(`${label} berhasil disalin.`, 'Tersalin');
    } catch {
        notifyInfo(text, label);
    }
}

function openCreateModal() {
    editingUser.value = null;
    showAdvancedFlags.value = false;
    userForm.reset();
    userForm.clearErrors();
    userForm.name = '';
    userForm.email = '';
    userForm.password = generateRandomPassword(10);
    userForm.role_preset = 'advertiser';
    userForm.team_id = props.teams[0]?.id ?? '';
    userForm.cs_code = '';
    userForm.aliases = '';
    userForm.use_advanced_flags = false;
    userForm.daily_box_target = 0;
    userForm.is_active = true;
    syncFlagsFromPreset('advertiser');
    isFormModalOpen.value = true;
}

function openEditModal(user: AdminUserRow) {
    editingUser.value = user;
    showAdvancedFlags.value = false;
    userForm.clearErrors();
    userForm.name = user.name;
    userForm.email = user.email;
    userForm.password = '';
    userForm.role_preset = user.role_preset;
    userForm.team_id = user.primary_membership?.team_id ?? '';
    userForm.cs_code = user.cs_code ?? '';
    userForm.aliases = (user.aliases || []).join(', ');
    userForm.use_advanced_flags = false;
    userForm.is_advertiser = Boolean(user.primary_membership?.is_advertiser ?? false);
    userForm.is_junior_dealer = Boolean(user.primary_membership?.is_junior_dealer ?? false);
    userForm.is_cs = Boolean(user.primary_membership?.is_cs ?? false);
    userForm.is_finance = Boolean(user.primary_membership?.is_finance ?? false);
    userForm.handling_mode = user.primary_membership?.handling_mode || 'shared_cs';
    userForm.daily_box_target = Number(user.primary_membership?.daily_box_target ?? 0);
    userForm.is_active = Boolean(user.is_active);
    isFormModalOpen.value = true;
}

function closeFormModal() {
    if (userForm.processing) return;
    isFormModalOpen.value = false;
}

function submitUserForm() {
    if (editingUser.value) {
        userForm.patch(route('admin.users.update', editingUser.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                isFormModalOpen.value = false;
            },
        });
    } else {
        userForm.post(route('admin.users.store'), {
            preserveScroll: true,
            onSuccess: () => {
                isFormModalOpen.value = false;
            },
        });
    }
}

// Reset Password Modal
const passwordModalUser = ref<AdminUserRow | null>(null);
const passwordForm = useForm({
    password: '',
    password_confirmation: '',
});

function openPasswordModal(user: AdminUserRow) {
    passwordModalUser.value = user;
    passwordForm.reset();
    passwordForm.clearErrors();
    const generated = generateRandomPassword(10);
    passwordForm.password = generated;
    passwordForm.password_confirmation = generated;
}

function closePasswordModal() {
    if (passwordForm.processing) return;
    passwordModalUser.value = null;
}

function regenerateModalPassword() {
    const generated = generateRandomPassword(10);
    passwordForm.password = generated;
    passwordForm.password_confirmation = generated;
}

function submitPasswordReset() {
    if (!passwordModalUser.value) return;
    passwordForm.patch(route('admin.users.password.update', passwordModalUser.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            passwordModalUser.value = null;
            passwordForm.reset();
        },
    });
}

// Toggle Active Status
const togglingUserId = ref<number | null>(null);
function toggleUserActive(user: AdminUserRow) {
    if (togglingUserId.value !== null || user.id === currentUserId.value) return;
    togglingUserId.value = user.id;
    router.patch(
        route('admin.users.toggle-active', user.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                togglingUserId.value = null;
            },
        }
    );
}

function roleBadgeClass(roleKey: string): string {
    switch (roleKey) {
        case 'owner':
            return 'bg-indigo-100 text-indigo-800 border-indigo-200';
        case 'accounting':
            return 'bg-sky-100 text-sky-800 border-sky-200';
        case 'leader':
            return 'bg-violet-100 text-violet-800 border-violet-200';
        case 'finance':
            return 'bg-emerald-100 text-emerald-800 border-emerald-200';
        case 'junior_dealer':
            return 'bg-amber-100 text-amber-900 border-amber-200';
        case 'advertiser':
            return 'bg-orange-100 text-orange-900 border-orange-200';
        case 'cs':
            return 'bg-teal-100 text-teal-800 border-teal-200';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200';
    }
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        if (isFormModalOpen.value) closeFormModal();
        else if (passwordModalUser.value) closePasswordModal();
    }
}

onMounted(() => document.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <Head title="Kelola Akun & Peran" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">
                            Kelola Akun
                        </h1>
                        <span class="px-2.5 py-0.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs font-bold text-indigo-700">
                            Super Admin
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">
                        Buat akun Advertiser, Junior Dealer, CS, Finance, Ketua Tim, atau Akuntansi, lalu atur tim dan status aktifnya.
                    </p>
                </div>

                <button
                    type="button"
                    @click="openCreateModal"
                    class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer shrink-0"
                >
                    <UserPlus class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Buat Akun Baru</span>
                </button>
            </div>
        </template>

        <div class="space-y-5">
            <!-- 4 KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div class="om-kpi-card border-t-indigo-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Akun</span>
                        <Users class="w-4 h-4 text-indigo-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-slate-900 tabular-nums">
                        {{ summary.total }}
                    </div>
                    <div class="mt-0.5 text-xs text-slate-600">{{ summary.inactive }} nonaktif</div>
                </div>

                <div class="om-kpi-card border-t-emerald-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Akun Aktif</span>
                        <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-emerald-700 tabular-nums">
                        {{ summary.active }}
                    </div>
                    <div class="mt-0.5 text-xs text-slate-600">Siap login &amp; operasional</div>
                </div>

                <div class="om-kpi-card border-t-amber-500">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Advertiser &amp; JD</span>
                        <Megaphone class="w-4 h-4 text-amber-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-slate-900 tabular-nums">
                        {{ summary.advertisers }}
                    </div>
                    <div class="mt-0.5 text-xs text-slate-600">Pengiklan &amp; Junior Dealer</div>
                </div>

                <div class="om-kpi-card border-t-teal-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Customer Service</span>
                        <MessageSquareCheck class="w-4 h-4 text-teal-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-slate-900 tabular-nums">
                        {{ summary.cs }}
                    </div>
                    <div class="mt-0.5 text-xs text-slate-600">Termasuk Adv + CS Mandiri</div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="om-panel p-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
                    <div class="lg:col-span-5 relative">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                        <input
                            v-model="searchQuery"
                            type="search"
                            placeholder="Cari nama, email, atau kode CS..."
                            class="w-full min-h-[44px] sm:min-h-[38px] pl-9 pr-3 rounded-xl border-slate-300 text-sm text-slate-800 focus:border-indigo-500 focus:ring-indigo-500"
                        />
                    </div>

                    <div class="lg:col-span-3">
                        <select
                            v-model="roleFilter"
                            class="w-full min-h-[44px] sm:min-h-[38px] rounded-xl border-slate-300 text-sm font-semibold text-slate-700"
                        >
                            <option value="all">Semua Peran</option>
                            <option value="owner">Super Admin (Owner)</option>
                            <option value="accounting">Akuntansi</option>
                            <option value="leader">Ketua Tim / Dealer</option>
                            <option value="finance">Finance Tim</option>
                            <option value="junior_dealer">Junior Dealer (JD)</option>
                            <option value="advertiser">Advertiser (Adv)</option>
                            <option value="cs">Customer Service (CS)</option>
                            <option value="unassigned">Belum Tergabung Tim</option>
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <select
                            v-model="teamFilter"
                            class="w-full min-h-[44px] sm:min-h-[38px] rounded-xl border-slate-300 text-sm font-semibold text-slate-700"
                        >
                            <option value="all">Semua Tim</option>
                            <option v-for="team in teams" :key="team.id" :value="String(team.id)">
                                {{ team.name }}
                            </option>
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <select
                            v-model="statusFilter"
                            class="w-full min-h-[44px] sm:min-h-[38px] rounded-xl border-slate-300 text-sm font-semibold text-slate-700"
                        >
                            <option value="all">Semua Status</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Main User List -->
            <div class="om-panel">
                <div class="om-panel-header">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900">
                            Daftar Akun Pengguna ({{ filteredUsers.length }})
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Akun baru langsung terverifikasi dan dapat login dengan email serta kata sandi yang ditetapkan.
                        </p>
                    </div>
                </div>

                <div v-if="filteredUsers.length === 0" class="p-10 text-center space-y-2">
                    <div class="text-sm font-bold text-slate-800">Tidak ada akun yang cocok</div>
                    <p class="text-xs text-slate-600">Coba ubah filter pencarian atau buat akun baru.</p>
                </div>

                <!-- Mobile Card List -->
                <div v-else class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="u in filteredUsers"
                        :key="`m-${u.id}`"
                        class="p-4 space-y-3 bg-white"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-extrabold text-slate-900 truncate">{{ u.name }}</span>
                                    <span v-if="u.id === currentUserId" class="px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-bold text-slate-600">
                                        Anda
                                    </span>
                                </div>
                                <div class="text-xs text-slate-600 truncate">{{ u.email }}</div>
                                <div v-if="u.cs_code" class="text-[11px] font-mono text-slate-500 mt-0.5">
                                    Kode: {{ u.cs_code }}
                                </div>
                            </div>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                                :class="u.is_active
                                    ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                    : 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/25'"
                            >
                                {{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-bold" :class="roleBadgeClass(u.effective_role_key)">
                                {{ u.effective_role_label }}
                            </span>
                            <span
                                v-for="t in u.teams_summary"
                                :key="t.team_id"
                                class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-semibold"
                            >
                                {{ t.name }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <button
                                type="button"
                                @click="openEditModal(u)"
                                class="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-800 cursor-pointer"
                            >
                                <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Ubah</span>
                            </button>
                            <button
                                type="button"
                                @click="openPasswordModal(u)"
                                class="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-800 cursor-pointer"
                            >
                                <KeyRound class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Reset Sandi</span>
                            </button>
                            <Link
                                v-if="u.global_role !== 'owner'"
                                :href="route('admin.menu-access.index', { tab: 'users', search: u.email })"
                                class="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 text-xs font-bold text-indigo-700"
                            >
                                <ShieldCheck class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Akses Menu</span>
                            </Link>
                            <button
                                v-if="u.id !== currentUserId"
                                type="button"
                                @click="toggleUserActive(u)"
                                :disabled="togglingUserId === u.id"
                                class="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border text-xs font-bold cursor-pointer disabled:opacity-50"
                                :class="u.is_active
                                    ? 'border-amber-200 bg-amber-50 text-amber-900'
                                    : 'border-emerald-200 bg-emerald-50 text-emerald-800'"
                            >
                                <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div v-if="filteredUsers.length > 0" class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3">Nama &amp; Email</th>
                                <th class="px-3 py-3">Peran</th>
                                <th class="px-3 py-3">Tim</th>
                                <th class="px-3 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="u in filteredUsers" :key="u.id">
                                <td class="px-4 py-3 align-top">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-slate-900">{{ u.name }}</span>
                                        <span v-if="u.id === currentUserId" class="px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-bold text-slate-600">
                                            Anda
                                        </span>
                                        <span v-if="u.cs_code" class="px-1.5 py-0.5 rounded bg-slate-100 font-mono text-[10px] font-bold text-slate-700">
                                            {{ u.cs_code }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-slate-600 mt-0.5">{{ u.email }}</div>
                                </td>

                                <td class="px-3 py-3 align-top">
                                    <span class="inline-flex px-2.5 py-0.5 rounded-md border text-[11px] font-bold" :class="roleBadgeClass(u.effective_role_key)">
                                        {{ u.effective_role_label }}
                                    </span>
                                    <div v-if="u.primary_membership && u.primary_membership.is_advertiser && u.primary_membership.is_cs" class="text-[11px] text-slate-500 mt-1">
                                        Hybrid Adv + CS Mandiri
                                    </div>
                                </td>

                                <td class="px-3 py-3 align-top text-xs">
                                    <div v-if="u.teams_summary.length > 0" class="flex flex-wrap gap-1">
                                        <span
                                            v-for="t in u.teams_summary"
                                            :key="t.team_id"
                                            class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold"
                                        >
                                            {{ t.name }}
                                        </span>
                                    </div>
                                    <span v-else class="text-slate-400">
                                        {{ u.global_role === 'owner' || u.global_role === 'accounting' ? 'Lintas Semua Tim' : 'Belum masuk tim' }}
                                    </span>
                                </td>

                                <td class="px-3 py-3 text-center align-top">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="u.is_active
                                            ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                            : 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/25'"
                                    >
                                        {{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>

                                <td class="px-4 py-3 text-right align-top">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEditModal(u)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-bold text-slate-700 transition cursor-pointer"
                                        >
                                            <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Ubah</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openPasswordModal(u)"
                                            title="Reset kata sandi"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-xs font-bold text-slate-700 transition cursor-pointer"
                                        >
                                            <KeyRound class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Sandi</span>
                                        </button>
                                        <Link
                                            v-if="u.global_role !== 'owner'"
                                            :href="route('admin.menu-access.index', { tab: 'users', search: u.email })"
                                            title="Atur pembatasan menu khusus user ini"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-xs font-bold text-indigo-700 transition"
                                        >
                                            <ShieldCheck class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Menu</span>
                                        </Link>
                                        <button
                                            v-if="u.id !== currentUserId"
                                            type="button"
                                            @click="toggleUserActive(u)"
                                            :disabled="togglingUserId === u.id"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                            :class="u.is_active
                                                ? 'border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900'
                                                : 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800'"
                                        >
                                            <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Create / Edit User Modal -->
        <div
            v-if="isFormModalOpen"
            role="dialog"
            aria-modal="true"
            aria-labelledby="user-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
            @click.self="closeFormModal"
        >
            <div class="w-full max-w-xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-2xl">
                <div class="sticky top-0 z-10 bg-white border-b border-slate-200 px-5 py-4 flex items-center justify-between gap-3">
                    <div>
                        <h2 id="user-modal-title" class="text-base font-extrabold text-slate-900">
                            {{ editingUser ? `Ubah Akun: ${editingUser.name}` : 'Buat Akun Baru' }}
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Pilih peran preset dan tim, lalu simpan. Akun langsung aktif tanpa perlu registrasi manual.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeFormModal"
                        aria-label="Tutup modal"
                        class="min-h-[40px] min-w-[40px] flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitUserForm" class="p-5 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="user-name" class="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap</label>
                            <input
                                id="user-name"
                                v-model="userForm.name"
                                type="text"
                                required
                                maxlength="120"
                                placeholder="Contoh: Raka Advertiser"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-semibold text-slate-900"
                            />
                            <p v-if="userForm.errors.name" class="text-xs text-rose-600 mt-1">{{ userForm.errors.name }}</p>
                        </div>

                        <div>
                            <label for="user-email" class="block text-xs font-bold text-slate-700 mb-1">Email Login</label>
                            <input
                                id="user-email"
                                v-model="userForm.email"
                                type="email"
                                required
                                maxlength="150"
                                placeholder="nama@gmail.com"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm text-slate-900"
                            />
                            <p v-if="userForm.errors.email" class="text-xs text-rose-600 mt-1">{{ userForm.errors.email }}</p>
                        </div>
                    </div>

                    <!-- Initial Password (Create Only) -->
                    <div v-if="!editingUser" class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <label for="user-password" class="text-xs font-bold text-slate-800">
                                Kata Sandi Awal (Min. 8 Karakter)
                            </label>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="userForm.password = generateRandomPassword(10)"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-[11px] font-bold text-slate-700 cursor-pointer"
                                >
                                    <RefreshCw class="w-3 h-3" aria-hidden="true" />
                                    <span>Acak</span>
                                </button>
                                <button
                                    type="button"
                                    @click="copyText(userForm.password, 'Kata sandi')"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-[11px] font-bold text-indigo-700 cursor-pointer"
                                >
                                    <Copy class="w-3 h-3" aria-hidden="true" />
                                    <span>Salin</span>
                                </button>
                            </div>
                        </div>
                        <input
                            id="user-password"
                            v-model="userForm.password"
                            type="text"
                            required
                            minlength="8"
                            class="w-full min-h-[42px] rounded-xl border-slate-300 bg-white text-sm font-mono font-bold text-slate-900"
                        />
                        <p v-if="userForm.errors.password" class="text-xs text-rose-600">{{ userForm.errors.password }}</p>
                    </div>

                    <!-- Role Preset & Team -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="user-role-preset" class="block text-xs font-bold text-slate-700 mb-1">
                                Peran Akun
                            </label>
                            <select
                                id="user-role-preset"
                                v-model="userForm.role_preset"
                                @change="syncFlagsFromPreset(userForm.role_preset)"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-bold text-slate-900"
                            >
                                <option v-for="preset in rolePresets" :key="preset.key" :value="preset.key">
                                    {{ preset.label }}
                                </option>
                            </select>
                            <p v-if="selectedPresetMeta" class="text-[11px] text-slate-600 mt-1">
                                {{ selectedPresetMeta.description }}
                            </p>
                            <p v-if="userForm.errors.role_preset" class="text-xs text-rose-600 mt-1">
                                {{ userForm.errors.role_preset }}
                            </p>
                        </div>

                        <div>
                            <label for="user-team" class="block text-xs font-bold text-slate-700 mb-1">
                                Tim Operasional {{ selectedPresetMeta?.requires_team ? '(Wajib)' : '(Opsional)' }}
                            </label>
                            <select
                                id="user-team"
                                v-model="userForm.team_id"
                                :required="Boolean(selectedPresetMeta?.requires_team)"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-semibold text-slate-900"
                            >
                                <option v-if="!selectedPresetMeta?.requires_team" value="">Lintas Semua Tim</option>
                                <option v-else value="" disabled>Pilih Tim...</option>
                                <option v-for="team in teams" :key="team.id" :value="team.id">
                                    {{ team.name }} ({{ team.code }})
                                </option>
                            </select>
                            <p v-if="userForm.errors.team_id" class="text-xs text-rose-600 mt-1">{{ userForm.errors.team_id }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="user-cs-code" class="block text-xs font-bold text-slate-700 mb-1">
                                Kode Singkat / Nama Panggilan (Opsional)
                            </label>
                            <input
                                id="user-cs-code"
                                v-model="userForm.cs_code"
                                type="text"
                                maxlength="30"
                                placeholder="Mis. RAKA atau VIONA"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono text-slate-900"
                            />
                        </div>

                        <label class="flex items-center gap-2.5 rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 sm:mt-5 cursor-pointer min-h-[44px]">
                            <input
                                v-model="userForm.is_active"
                                type="checkbox"
                                :disabled="editingUser?.id === currentUserId"
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <span class="text-xs font-bold text-slate-800">Akun aktif (boleh login)</span>
                        </label>
                    </div>

                    <!-- Collapsible Advanced Options -->
                    <div class="border border-slate-200 rounded-xl overflow-hidden">
                        <button
                            type="button"
                            @click="showAdvancedFlags = !showAdvancedFlags"
                            class="w-full px-4 py-3 bg-slate-50 hover:bg-slate-100 flex items-center justify-between text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            <span>Opsi Lanjutan (Multi-Peran, Mode CS, Alias AI/Excel)</span>
                            <ChevronUp v-if="showAdvancedFlags" class="w-4 h-4" aria-hidden="true" />
                            <ChevronDown v-else class="w-4 h-4" aria-hidden="true" />
                        </button>

                        <div v-if="showAdvancedFlags" class="p-4 space-y-3 bg-white border-t border-slate-200 text-xs">
                            <div v-if="selectedPresetMeta?.requires_team" class="space-y-2.5">
                                <label class="flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                                    <input
                                        v-model="userForm.use_advanced_flags"
                                        type="checkbox"
                                        class="rounded border-slate-300 text-indigo-600"
                                    />
                                    <span>Gunakan flag peran kustom (mis. JD yang juga merangkap CS Mandiri)</span>
                                </label>

                                <div v-if="userForm.use_advanced_flags" class="grid grid-cols-2 gap-2 pl-6">
                                    <label class="flex items-center gap-2 text-slate-700 cursor-pointer">
                                        <input v-model="userForm.is_advertiser" type="checkbox" class="rounded border-slate-300 text-indigo-600" />
                                        <span>Advertiser</span>
                                    </label>
                                    <label class="flex items-center gap-2 text-slate-700 cursor-pointer">
                                        <input v-model="userForm.is_junior_dealer" type="checkbox" class="rounded border-slate-300 text-indigo-600" />
                                        <span>Junior Dealer (JD)</span>
                                    </label>
                                    <label class="flex items-center gap-2 text-slate-700 cursor-pointer">
                                        <input v-model="userForm.is_cs" type="checkbox" class="rounded border-slate-300 text-indigo-600" />
                                        <span>Customer Service (CS)</span>
                                    </label>
                                    <label class="flex items-center gap-2 text-slate-700 cursor-pointer">
                                        <input v-model="userForm.is_finance" type="checkbox" class="rounded border-slate-300 text-indigo-600" />
                                        <span>Finance Tim</span>
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                    <div>
                                        <label for="user-handling-mode" class="block text-xs font-bold text-slate-700 mb-1">
                                            Mode Penanganan CS
                                        </label>
                                        <select
                                            id="user-handling-mode"
                                            v-model="userForm.handling_mode"
                                            class="w-full min-h-[40px] rounded-xl border-slate-300 text-xs font-semibold text-slate-800"
                                        >
                                            <option value="shared_cs">CS Pool Tim (Shared)</option>
                                            <option value="dedicated_cs">CS Khusus Advertiser</option>
                                            <option value="self_cs">CS Mandiri (Handle Sendiri)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="user-box-target" class="block text-xs font-bold text-slate-700 mb-1">
                                            Target Box Harian (Opsional)
                                        </label>
                                        <input
                                            id="user-box-target"
                                            v-model.number="userForm.daily_box_target"
                                            type="number"
                                            min="0"
                                            step="1"
                                            class="w-full min-h-[40px] rounded-xl border-slate-300 text-xs font-bold text-slate-900"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label for="user-aliases" class="block text-xs font-bold text-slate-700 mb-1">
                                    Alias Pencocokan Excel / AI (Pisahkan dengan koma)
                                </label>
                                <input
                                    id="user-aliases"
                                    v-model="userForm.aliases"
                                    type="text"
                                    placeholder="Contoh: Raka, Adv Raka, RK"
                                    class="w-full min-h-[40px] rounded-xl border-slate-300 text-xs text-slate-800"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeFormModal"
                            class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="userForm.processing"
                            class="min-h-[44px] sm:min-h-[38px] px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                        >
                            {{ userForm.processing ? 'Menyimpan...' : (editingUser ? 'Simpan Perubahan' : 'Buat Akun') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Reset Password Modal -->
        <div
            v-if="passwordModalUser"
            role="dialog"
            aria-modal="true"
            aria-labelledby="reset-pw-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
            @click.self="closePasswordModal"
        >
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <h2 id="reset-pw-title" class="text-base font-extrabold text-slate-900">
                            Reset Kata Sandi
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            {{ passwordModalUser.name }} ({{ passwordModalUser.email }})
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closePasswordModal"
                        aria-label="Tutup modal"
                        class="min-h-[40px] min-w-[40px] flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitPasswordReset" class="p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-700">Kata Sandi Baru</span>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="regenerateModalPassword"
                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-[11px] font-bold text-slate-700 cursor-pointer"
                            >
                                <RefreshCw class="w-3 h-3" aria-hidden="true" />
                                <span>Acak</span>
                            </button>
                            <button
                                type="button"
                                @click="copyText(passwordForm.password, 'Kata sandi baru')"
                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-[11px] font-bold text-indigo-700 cursor-pointer"
                            >
                                <Copy class="w-3 h-3" aria-hidden="true" />
                                <span>Salin</span>
                            </button>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <input
                            v-model="passwordForm.password"
                            type="text"
                            required
                            minlength="8"
                            placeholder="Minimal 8 karakter"
                            class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                        />
                        <div>
                            <label for="reset-pw-confirm" class="block text-xs font-bold text-slate-700 mb-1">
                                Ulangi Kata Sandi Baru
                            </label>
                            <input
                                id="reset-pw-confirm"
                                v-model="passwordForm.password_confirmation"
                                type="text"
                                required
                                minlength="8"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                            />
                        </div>
                        <p v-if="passwordForm.errors.password" class="text-xs text-rose-600">
                            {{ passwordForm.errors.password }}
                        </p>
                    </div>

                    <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closePasswordModal"
                            class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="passwordForm.processing"
                            class="min-h-[44px] sm:min-h-[38px] px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                        >
                            {{ passwordForm.processing ? 'Menyimpan...' : 'Simpan Kata Sandi' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

