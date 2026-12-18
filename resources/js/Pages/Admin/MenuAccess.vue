<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import {
    ShieldCheck,
    Users,
    UserCog,
    Search,
    RotateCcw,
    CheckSquare,
    Lock,
    X,
    Check,
} from 'lucide-vue-next';

interface MenuDef {
    key: string;
    label: string;
    group: string;
    route_name: string;
    description: string;
}

interface RoleDef {
    key: string;
    label: string;
    description: string;
}

interface TeamSummary {
    team_id: number;
    name: string;
    code: string;
    team_role: string;
}

interface UserRow {
    id: number;
    name: string;
    email: string;
    global_role: string;
    cs_code: string | null;
    is_active: boolean;
    effective_role_key: string;
    effective_role_label: string;
    teams: TeamSummary[];
    has_custom_override: boolean;
    custom_allowed_menus: string[] | null;
    effective_allowed_menus: string[];
}

const props = defineProps<{
    menus: MenuDef[];
    roles: RoleDef[];
    roleMenus: Record<string, string[]>;
    users: UserRow[];
    initialTab?: 'roles' | 'users';
    initialSearch?: string;
}>();

const activeTab = ref<'roles' | 'users'>(props.initialTab === 'users' ? 'users' : 'roles');

// Menu definitions grouped cleanly
const groupedMenus = computed(() => {
    const groups = new Map<string, MenuDef[]>();
    for (const item of props.menus || []) {
        if (!groups.has(item.group)) {
            groups.set(item.group, []);
        }
        groups.get(item.group)!.push(item);
    }
    return Array.from(groups.entries()).map(([group, items]) => ({ group, items }));
});

const csDefaultMenus = ['dashboard', 'orders_list', 'orders_input', 'cs_activity', 'cs_wa_ai', 'guide_tutorial', 'profile'];

// Tab 1: Role-level management
const selectedRoleKey = ref<string>(props.roles?.[0]?.key || 'cs');
const roleDraftMenus = ref<string[]>([...(props.roleMenus?.[selectedRoleKey.value] || [])]);
const savingRole = ref<boolean>(false);

watch(selectedRoleKey, (nextKey) => {
    roleDraftMenus.value = [...(props.roleMenus?.[nextKey] || [])];
});

watch(
    () => props.roleMenus,
    (next) => {
        if (next?.[selectedRoleKey.value]) {
            roleDraftMenus.value = [...next[selectedRoleKey.value]];
        }
    },
    { deep: true }
);

const selectedRoleMeta = computed(() => {
    return props.roles.find((r) => r.key === selectedRoleKey.value) || props.roles[0];
});

const roleMemberCount = computed<Record<string, number>>(() => {
    const counts: Record<string, number> = {};
    for (const u of props.users || []) {
        counts[u.effective_role_key] = (counts[u.effective_role_key] || 0) + 1;
    }
    return counts;
});

function toggleRoleMenu(menuKey: string) {
    if (roleDraftMenus.value.includes(menuKey)) {
        roleDraftMenus.value = roleDraftMenus.value.filter((k) => k !== menuKey);
    } else {
        roleDraftMenus.value = [...roleDraftMenus.value, menuKey];
    }
}

function selectAllRoleMenus() {
    roleDraftMenus.value = props.menus.map((m) => m.key);
}

function applyCsMinimalPresetToRole() {
    roleDraftMenus.value = props.menus.map((m) => m.key).filter((k) => csDefaultMenus.includes(k));
}

function clearRoleMenus() {
    roleDraftMenus.value = [];
}

function saveRoleMenus() {
    if (savingRole.value) return;
    savingRole.value = true;
    router.patch(
        route('admin.menu-access.roles.update', selectedRoleKey.value),
        { allowed_menus: roleDraftMenus.value },
        {
            preserveScroll: true,
            onFinish: () => {
                savingRole.value = false;
            },
        }
    );
}

// Tab 2: Individual user override management
const userSearch = ref<string>(props.initialSearch || '');
const userRoleFilter = ref<string>('all');

const filteredUsers = computed(() => {
    const q = userSearch.value.trim().toLowerCase();
    return (props.users || []).filter((u) => {
        if (userRoleFilter.value !== 'all' && u.effective_role_key !== userRoleFilter.value) {
            return false;
        }
        if (!q) return true;
        return (
            u.name.toLowerCase().includes(q)
            || u.email.toLowerCase().includes(q)
            || (u.cs_code || '').toLowerCase().includes(q)
            || u.teams.some((t) => t.name.toLowerCase().includes(q) || t.code.toLowerCase().includes(q))
        );
    });
});

const editingUser = ref<UserRow | null>(null);
const editingMode = ref<'inherit' | 'custom'>('inherit');
const editingUserMenus = ref<string[]>([]);
const savingUser = ref<boolean>(false);

function openEditUser(user: UserRow) {
    editingUser.value = user;
    editingMode.value = user.has_custom_override ? 'custom' : 'inherit';
    editingUserMenus.value = [...(user.custom_allowed_menus ?? user.effective_allowed_menus ?? [])];
}

function closeEditUser() {
    if (savingUser.value) return;
    editingUser.value = null;
}

function toggleUserMenu(menuKey: string) {
    if (editingMode.value !== 'custom') {
        editingMode.value = 'custom';
    }
    if (editingUserMenus.value.includes(menuKey)) {
        editingUserMenus.value = editingUserMenus.value.filter((k) => k !== menuKey);
    } else {
        editingUserMenus.value = [...editingUserMenus.value, menuKey];
    }
}

function saveUserMenus() {
    if (!editingUser.value || savingUser.value) return;
    savingUser.value = true;
    router.patch(
        route('admin.menu-access.users.update', editingUser.value.id),
        {
            mode: editingMode.value,
            allowed_menus: editingMode.value === 'custom' ? editingUserMenus.value : null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                editingUser.value = null;
            },
            onFinish: () => {
                savingUser.value = false;
            },
        }
    );
}
</script>

<template>
    <Head title="Hak Akses & Pembatasan Menu" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900 flex items-center gap-2">
                        <ShieldCheck class="w-5 h-5 text-indigo-600" />
                        <span>Hak Akses &amp; Pembatasan Menu (Super Admin)</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Atur menu apa saja yang boleh dibuka oleh setiap peran (Ketua Tim, Adv, JD, CS, Finance, Akuntansi) maupun pembatasan khusus per akun user.
                    </p>
                </div>
                <span class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-50 border border-dashed border-indigo-300 text-indigo-800 text-xs font-bold select-none">
                    <Lock class="w-3.5 h-3.5" /> Khusus Super Admin (Owner)
                </span>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Submenu Switcher -->
            <div class="inline-flex flex-wrap items-center gap-1 rounded-2xl bg-white p-1.5 border border-slate-200 shadow-2xs" role="tablist">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'roles'"
                    @click="activeTab = 'roles'"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer"
                    :class="activeTab === 'roles' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                >
                    <Users class="w-4 h-4" aria-hidden="true" />
                    <span>Per Peran</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'users'"
                    @click="activeTab = 'users'"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer"
                    :class="activeTab === 'users' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                >
                    <UserCog class="w-4 h-4" aria-hidden="true" />
                    <span>Per User ({{ users.length }})</span>
                </button>
            </div>

            <!-- TAB 1: ROLE ACCESS MATRIX -->
            <div v-if="activeTab === 'roles'" class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <!-- Left Role List -->
                <div class="om-panel lg:col-span-4">
                    <div class="om-panel-header border-l-4 border-l-indigo-600">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                1. Pilih Peran Sistem
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Berlaku otomatis bagi semua user dengan peran tersebut (kecuali user yang diatur khusus).
                            </p>
                        </div>
                    </div>

                    <div class="p-3 space-y-1.5">
                        <button
                            v-for="role in roles"
                            :key="role.key"
                            type="button"
                            @click="selectedRoleKey = role.key"
                            class="w-full text-left rounded-xl p-3 border transition cursor-pointer flex items-start justify-between gap-2"
                            :class="selectedRoleKey === role.key
                                ? 'bg-indigo-50 border-indigo-400 shadow-2xs'
                                : 'bg-white border-slate-200 hover:bg-slate-50'"
                        >
                            <div class="min-w-0">
                                <div class="text-xs font-extrabold text-slate-900">{{ role.label }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ role.description }}</div>
                                <div class="text-[10px] font-semibold text-slate-400 mt-1">
                                    {{ roleMemberCount[role.key] || 0 }} user aktif/terdaftar
                                </div>
                            </div>
                            <span
                                class="shrink-0 px-2 py-0.5 rounded-md font-mono text-[11px] font-bold"
                                :class="selectedRoleKey === role.key
                                    ? 'bg-indigo-600 text-white'
                                    : 'bg-slate-100 text-slate-700'"
                            >
                                {{ (roleMenus[role.key] || []).length }}/{{ menus.length }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Right Menu Checkboxes for Selected Role -->
                <div class="om-panel lg:col-span-8">
                    <div class="om-panel-header border-l-4 border-l-emerald-600">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                2. Daftar Menu untuk Peran: {{ selectedRoleMeta?.label }}
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Centang menu yang diizinkan. Menu yang tidak dicentang akan disembunyikan dari sidebar &amp; diblokir akses URL-nya (403).
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                @click="selectAllRoleMenus"
                                class="px-2.5 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer"
                            >
                                Centang Semua
                            </button>
                            <button
                                type="button"
                                @click="applyCsMinimalPresetToRole"
                                class="px-2.5 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer"
                            >
                                Preset CS
                            </button>
                            <button
                                type="button"
                                @click="clearRoleMenus"
                                class="px-2.5 py-1.5 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 text-[11px] font-bold cursor-pointer"
                            >
                                Kosongkan
                            </button>
                        </div>
                    </div>

                    <div class="p-5 space-y-5">
                        <div
                            v-for="section in groupedMenus"
                            :key="section.group"
                            class="space-y-2.5"
                        >
                            <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 border-b border-slate-200 pb-1">
                                {{ section.group }}
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <label
                                    v-for="item in section.items"
                                    :key="item.key"
                                    class="flex items-start gap-3 rounded-xl border p-3 transition cursor-pointer"
                                    :class="roleDraftMenus.includes(item.key)
                                        ? 'bg-indigo-50/70 border-indigo-300'
                                        : 'bg-slate-50/60 border-slate-200 hover:bg-white'"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="roleDraftMenus.includes(item.key)"
                                        @change="toggleRoleMenu(item.key)"
                                        class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    />
                                    <div class="min-w-0">
                                        <div class="text-xs font-extrabold text-slate-900">{{ item.label }}</div>
                                        <div class="text-[11px] text-slate-500 mt-0.5 leading-snug">{{ item.description }}</div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-200">
                            <span class="text-xs text-slate-600">
                                Terpilih: <strong class="font-mono text-indigo-700">{{ roleDraftMenus.length }}</strong> dari {{ menus.length }} menu
                            </span>
                            <button
                                type="button"
                                :disabled="savingRole"
                                @click="saveRoleMenus"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-extrabold shadow-xs transition cursor-pointer"
                            >
                                <CheckSquare class="w-4 h-4" />
                                {{ savingRole ? 'Menyimpan...' : `Simpan Akses Peran ${selectedRoleMeta?.label}` }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: PER-USER OVERRIDES -->
            <div v-else class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Pembatasan Akses Khusus Per User
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Jika suatu akun diberi pembatasan khusus, pengaturannya mengesampingkan aturan default perannya. Super Admin (Owner) selalu punya akses penuh.
                        </p>
                    </div>
                </div>

                <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="userSearch"
                                type="text"
                                placeholder="Cari nama, email, kode, atau tim..."
                                class="pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-300 w-64 bg-white"
                            />
                        </div>

                        <select
                            v-model="userRoleFilter"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                        >
                            <option value="all">Semua Peran</option>
                            <option v-for="r in roles" :key="r.key" :value="r.key">{{ r.label }}</option>
                            <option value="unassigned">Belum Tergabung Tim</option>
                        </select>
                    </div>
                </div>

                <!-- Kartu Mobile Daftar User -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="u in filteredUsers"
                        :key="`m-u-${u.id}`"
                        class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-2.5 shadow-2xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-sm text-slate-900 truncate">
                                    {{ u.name }}
                                    <span v-if="!u.is_active" class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold">Nonaktif</span>
                                </div>
                                <div class="text-xs text-slate-600 truncate">{{ u.email }}</div>
                            </div>
                            <span
                                class="px-2 py-0.5 rounded-md text-[11px] font-bold shrink-0 border border-dashed"
                                :class="u.has_custom_override ? 'bg-amber-50 border-amber-300 text-amber-800' : 'bg-slate-50 border-slate-300 text-slate-600'"
                            >
                                {{ u.has_custom_override ? 'Khusus' : 'Ikuti Peran' }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold">{{ u.effective_role_label }}</span>
                            <span class="font-mono font-bold text-indigo-700">{{ u.effective_allowed_menus.length }} / {{ menus.length }} menu</span>
                        </div>
                        <button
                            type="button"
                            @click="openEditUser(u)"
                            class="w-full min-h-[44px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-indigo-300 hover:bg-indigo-50 text-indigo-700 text-xs font-bold transition cursor-pointer"
                        >
                            <UserCog class="w-4 h-4" aria-hidden="true" />
                            <span>Atur Akses User</span>
                        </button>
                    </div>
                    <div v-if="!filteredUsers.length" class="text-center py-8 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                        Tidak ada user yang sesuai dengan pencarian Anda.
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Nama &amp; Email</th>
                                <th class="px-4 py-3.5">Peran &amp; Tim</th>
                                <th class="px-4 py-3.5 text-center">Mode Pembatasan</th>
                                <th class="px-4 py-3.5 text-center">Menu Aktif</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="u in filteredUsers" :key="u.id">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">
                                        {{ u.name }}
                                        <span v-if="!u.is_active" class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold">Nonaktif</span>
                                    </div>
                                    <div class="text-xs text-slate-500">{{ u.email }}</div>
                                </td>

                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-slate-700 text-[11px] font-bold">
                                        {{ u.effective_role_label }}
                                    </span>
                                    <div v-if="u.teams.length" class="text-[11px] text-slate-500 mt-1">
                                        {{ u.teams.map((t) => `${t.name} (${t.code})`).join(', ') }}
                                    </div>
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span
                                        v-if="u.has_custom_override"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-amber-50 border border-dashed border-amber-300 text-amber-800 text-[11px] font-bold"
                                    >
                                        Diatur Khusus
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-slate-50 border border-dashed border-slate-300 text-slate-600 text-[11px] font-semibold"
                                    >
                                        Ikuti Peran
                                    </span>
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap font-mono text-xs font-bold text-indigo-700">
                                    {{ u.effective_allowed_menus.length }} / {{ menus.length }} menu
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="openEditUser(u)"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-indigo-300 hover:bg-indigo-50 text-indigo-700 text-xs font-bold shadow-2xs transition cursor-pointer"
                                    >
                                        <UserCog class="w-3.5 h-3.5" />
                                        Atur Akses User
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="!filteredUsers.length">
                                <td colspan="5" class="text-center py-10 text-xs text-slate-400">
                                    Tidak ada user yang sesuai dengan pencarian Anda.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal Atur Akses Khusus User -->
        <div
            v-if="editingUser"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4"
        >
            <div class="w-full max-w-3xl max-h-[90vh] flex flex-col rounded-2xl bg-white border border-slate-300 shadow-2xl overflow-hidden">
                <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Atur Akses Menu: {{ editingUser.name }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ editingUser.email }} &bull; Peran aktif: <strong>{{ editingUser.effective_role_label }}</strong>
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeEditUser"
                        class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-200 cursor-pointer"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <div class="p-5 overflow-y-auto space-y-4">
                    <!-- Mode Choice -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label
                            class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer transition"
                            :class="editingMode === 'inherit' ? 'bg-indigo-50 border-indigo-400' : 'bg-white border-slate-200 hover:bg-slate-50'"
                        >
                            <input
                                type="radio"
                                value="inherit"
                                v-model="editingMode"
                                class="mt-0.5 text-indigo-600 focus:ring-indigo-500"
                            />
                            <div>
                                <div class="text-xs font-extrabold text-slate-900">Ikuti Pengaturan Peran</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    Otomatis memakai aturan peran <strong>{{ editingUser.effective_role_label }}</strong>.
                                </div>
                            </div>
                        </label>

                        <label
                            class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer transition"
                            :class="editingMode === 'custom' ? 'bg-indigo-50 border-indigo-400' : 'bg-white border-slate-200 hover:bg-slate-50'"
                        >
                            <input
                                type="radio"
                                value="custom"
                                v-model="editingMode"
                                class="mt-0.5 text-indigo-600 focus:ring-indigo-500"
                            />
                            <div>
                                <div class="text-xs font-extrabold text-slate-900">Batasi / Atur Khusus Akun Ini</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    Tentukan persis menu apa saja yang boleh dibuka oleh user ini.
                                </div>
                            </div>
                        </label>
                    </div>

                    <!-- Checklist -->
                    <div v-if="editingMode === 'custom'" class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-700">
                                Pilih Menu Diizinkan ({{ editingUserMenus.length }}/{{ menus.length }}):
                            </span>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="editingUserMenus = [...(roleMenus[editingUser.effective_role_key] || [])]"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer"
                                >
                                    <RotateCcw class="w-3 h-3" /> Salin dari Peran
                                </button>
                                <button
                                    type="button"
                                    @click="editingUserMenus = ['cs_wa_ai']"
                                    class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-bold cursor-pointer"
                                >
                                    Hanya WA &amp; ID Chat AI
                                </button>
                                <button
                                    type="button"
                                    @click="editingUserMenus = menus.map((m) => m.key)"
                                    class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer"
                                >
                                    Centang Semua
                                </button>
                                <button
                                    type="button"
                                    @click="editingUserMenus = []"
                                    class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer"
                                >
                                    Kosongkan
                                </button>
                            </div>
                        </div>

                        <div v-for="section in groupedMenus" :key="section.group" class="space-y-2">
                            <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
                                {{ section.group }}
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <label
                                    v-for="item in section.items"
                                    :key="item.key"
                                    class="flex items-start gap-2.5 rounded-xl border p-2.5 cursor-pointer transition"
                                    :class="editingUserMenus.includes(item.key)
                                        ? 'bg-indigo-50/70 border-indigo-300'
                                        : 'bg-white border-slate-200 hover:bg-slate-50'"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="editingUserMenus.includes(item.key)"
                                        @change="toggleUserMenu(item.key)"
                                        class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    />
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-slate-900">{{ item.label }}</div>
                                        <div class="text-[11px] text-slate-500 leading-snug">{{ item.description }}</div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2.5">
                    <button
                        type="button"
                        @click="closeEditUser"
                        class="px-4 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        :disabled="savingUser"
                        @click="saveUserMenus"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs cursor-pointer"
                    >
                        <Check class="w-3.5 h-3.5" />
                        {{ savingUser ? 'Menyimpan...' : 'Simpan Akses User' }}
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

