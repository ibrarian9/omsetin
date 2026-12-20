<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import {
    CheckCircle2,
    Edit3,
    ExternalLink,
    Plus,
    Power,
    Search,
    Trash2,
    Truck,
    X,
    XCircle,
} from 'lucide-vue-next';

interface CourierRow {
    id: number;
    code: string;
    name: string;
    tracking_url_template: string | null;
    default_return_shipping_multiplier: number;
    is_active: boolean;
    orders_count: number;
    created_at: string | null;
}

const props = defineProps<{
    couriers: CourierRow[];
    summary: {
        total: number;
        active: number;
        inactive: number;
    };
}>();

const searchQuery = ref('');
const statusFilter = ref<'all' | 'active' | 'inactive'>('all');

const filteredCouriers = computed<CourierRow[]>(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return (props.couriers || []).filter((c) => {
        if (statusFilter.value === 'active' && !c.is_active) return false;
        if (statusFilter.value === 'inactive' && c.is_active) return false;
        if (!q) return true;
        return c.name.toLowerCase().includes(q) || c.code.toLowerCase().includes(q);
    });
});

const isModalOpen = ref(false);
const editingCourier = ref<CourierRow | null>(null);
const codeTouched = ref(false);

const form = useForm({
    name: '',
    code: '',
    default_return_shipping_multiplier: 2,
    tracking_url_template: '',
    is_active: true,
});

function slugifyCourierCode(raw: string): string {
    return raw
        .toLowerCase()
        .replace(/&/g, 'n')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 30);
}

function handleNameInput() {
    if (!editingCourier.value && !codeTouched.value) {
        form.code = slugifyCourierCode(form.name);
    }
}

function openCreateModal() {
    editingCourier.value = null;
    codeTouched.value = false;
    form.reset();
    form.clearErrors();
    form.name = '';
    form.code = '';
    form.default_return_shipping_multiplier = 2;
    form.tracking_url_template = '';
    form.is_active = true;
    isModalOpen.value = true;
}

function openEditModal(courier: CourierRow) {
    editingCourier.value = courier;
    codeTouched.value = true;
    form.clearErrors();
    form.name = courier.name;
    form.code = courier.code;
    form.default_return_shipping_multiplier = Number(courier.default_return_shipping_multiplier ?? 2);
    form.tracking_url_template = courier.tracking_url_template ?? '';
    form.is_active = Boolean(courier.is_active);
    isModalOpen.value = true;
}

function closeModal() {
    if (form.processing) return;
    isModalOpen.value = false;
}

function submitForm() {
    if (editingCourier.value) {
        form.patch(route('admin.couriers.update', editingCourier.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        form.post(route('admin.couriers.store'), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    }
}

const busyCourierId = ref<number | null>(null);
function toggleCourier(courier: CourierRow) {
    if (busyCourierId.value !== null) return;
    busyCourierId.value = courier.id;
    router.patch(
        route('admin.couriers.toggle', courier.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busyCourierId.value = null;
            },
        }
    );
}

const courierToDelete = ref<CourierRow | null>(null);
const deletingBusy = ref(false);

function confirmDeleteCourier() {
    if (!courierToDelete.value || deletingBusy.value) return;
    deletingBusy.value = true;
    router.delete(route('admin.couriers.destroy', courierToDelete.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deletingBusy.value = false;
            courierToDelete.value = null;
        },
    });
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        if (isModalOpen.value) closeModal();
        else if (courierToDelete.value && !deletingBusy.value) courierToDelete.value = null;
    }
}

onMounted(() => document.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <Head title="Master Jasa Pengiriman" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">
                            Jasa Pengiriman
                        </h1>
                        <span class="px-2.5 py-0.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs font-bold text-indigo-700">
                            Super Admin
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">
                        Kelola daftar ekspedisi yang otomatis tampil di dropdown Input Order, Batch, AI Import, dan Edit Order.
                    </p>
                </div>

                <button
                    type="button"
                    @click="openCreateModal"
                    class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer shrink-0"
                >
                    <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Tambah Jasa Pengiriman</span>
                </button>
            </div>
        </template>

        <div class="space-y-5">
            <!-- 3 Summary KPI Cards -->
            <div class="grid grid-cols-3 gap-3 sm:gap-4">
                <div class="om-kpi-card border-t-indigo-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Ekspedisi</span>
                        <Truck class="w-4 h-4 text-indigo-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-slate-900 tabular-nums">
                        {{ summary.total }}
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Aktif di Dropdown</span>
                        <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-emerald-700 tabular-nums">
                        {{ summary.active }}
                    </div>
                </div>

                <div class="om-kpi-card border-t-slate-400">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Nonaktif</span>
                        <XCircle class="w-4 h-4 text-slate-500 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-slate-700 tabular-nums">
                        {{ summary.inactive }}
                    </div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="om-panel p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="relative flex-1 max-w-md">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Cari nama atau kode ekspedisi..."
                        class="w-full min-h-[44px] sm:min-h-[38px] pl-9 pr-3 rounded-xl border-slate-300 text-sm text-slate-800 focus:border-indigo-500 focus:ring-indigo-500"
                    />
                </div>

                <div class="inline-flex rounded-xl bg-slate-100 p-1 border border-slate-200 self-start sm:self-auto">
                    <button
                        v-for="tab in [
                            { key: 'all', label: 'Semua' },
                            { key: 'active', label: 'Aktif' },
                            { key: 'inactive', label: 'Nonaktif' },
                        ]"
                        :key="tab.key"
                        type="button"
                        @click="statusFilter = tab.key as any"
                        class="min-h-[36px] px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="statusFilter === tab.key
                            ? 'bg-white text-indigo-700 shadow-2xs'
                            : 'text-slate-600 hover:text-slate-900'"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </div>

            <!-- Main List Panel -->
            <div class="om-panel">
                <div class="om-panel-header">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900">
                            Daftar Jasa Pengiriman ({{ filteredCouriers.length }})
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Ekspedisi berstatus Aktif langsung tampil pada seluruh form input order dan parser AI/Excel.
                        </p>
                    </div>
                </div>

                <div v-if="filteredCouriers.length === 0" class="p-10 text-center space-y-2">
                    <div class="text-sm font-bold text-slate-800">Tidak ada ekspedisi yang cocok</div>
                    <p class="text-xs text-slate-600">Ubah kata kunci pencarian atau tambah ekspedisi baru.</p>
                </div>

                <!-- Mobile Card List -->
                <div v-else class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="courier in filteredCouriers"
                        :key="`m-${courier.id}`"
                        class="p-4 space-y-3 bg-white"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm font-extrabold text-slate-900 truncate">{{ courier.name }}</div>
                                <div class="text-xs font-mono text-slate-500 mt-0.5">{{ courier.code }}</div>
                            </div>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold shrink-0"
                                :class="courier.is_active
                                    ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                    : 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300'"
                            >
                                {{ courier.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2.5">
                                <div class="text-[10px] font-bold uppercase text-slate-500">Return Ongkir</div>
                                <div class="font-extrabold text-slate-900 tabular-nums mt-0.5">
                                    {{ courier.default_return_shipping_multiplier }}x ongkir
                                </div>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2.5">
                                <div class="text-[10px] font-bold uppercase text-slate-500">Order Historis</div>
                                <div class="font-extrabold text-slate-900 tabular-nums mt-0.5">
                                    {{ courier.orders_count.toLocaleString('id-ID') }} order
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-1">
                            <button
                                type="button"
                                @click="openEditModal(courier)"
                                class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-800 cursor-pointer"
                            >
                                <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Ubah</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleCourier(courier)"
                                :disabled="busyCourierId === courier.id"
                                class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border text-xs font-bold cursor-pointer disabled:opacity-50"
                                :class="courier.is_active
                                    ? 'border-amber-300 bg-amber-50 text-amber-900'
                                    : 'border-emerald-300 bg-emerald-50 text-emerald-800'"
                            >
                                <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>{{ courier.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                            </button>
                            <button
                                v-if="courier.orders_count === 0"
                                type="button"
                                @click="courierToDelete = courier"
                                aria-label="Hapus ekspedisi"
                                class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-700 cursor-pointer"
                            >
                                <Trash2 class="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div v-if="filteredCouriers.length > 0" class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3">Nama Ekspedisi</th>
                                <th class="px-3 py-3">Kode</th>
                                <th class="px-3 py-3 text-right">Pengali Return</th>
                                <th class="px-3 py-3">Template URL Tracking</th>
                                <th class="px-3 py-3 text-right">Order</th>
                                <th class="px-3 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="courier in filteredCouriers" :key="courier.id">
                                <td class="px-4 py-3 font-bold text-slate-900">{{ courier.name }}</td>
                                <td class="px-3 py-3 font-mono text-xs text-slate-700">{{ courier.code }}</td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-slate-800 tabular-nums">
                                    {{ courier.default_return_shipping_multiplier }}x
                                </td>
                                <td class="px-3 py-3 text-xs text-slate-600 max-w-xs truncate">
                                    <span v-if="courier.tracking_url_template" class="inline-flex items-center gap-1 font-mono text-[11px]" :title="courier.tracking_url_template">
                                        <ExternalLink class="w-3 h-3 text-slate-400 shrink-0" aria-hidden="true" />
                                        <span class="truncate">{{ courier.tracking_url_template }}</span>
                                    </span>
                                    <span v-else class="text-slate-400">-</span>
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums font-semibold text-slate-700">
                                    {{ courier.orders_count.toLocaleString('id-ID') }}
                                </td>
                                <td class="px-3 py-3 text-center">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="courier.is_active
                                            ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                            : 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300'"
                                    >
                                        {{ courier.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEditModal(courier)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-bold text-slate-700 transition cursor-pointer"
                                        >
                                            <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Ubah</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleCourier(courier)"
                                            :disabled="busyCourierId === courier.id"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                            :class="courier.is_active
                                                ? 'border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900'
                                                : 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800'"
                                        >
                                            <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>{{ courier.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                        </button>
                                        <button
                                            v-if="courier.orders_count === 0"
                                            type="button"
                                            @click="courierToDelete = courier"
                                            title="Hapus ekspedisi"
                                            class="inline-flex items-center justify-center p-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 transition cursor-pointer"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Add / Edit Courier Modal -->
        <div
            v-if="isModalOpen"
            role="dialog"
            aria-modal="true"
            aria-labelledby="courier-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
            @click.self="closeModal"
        >
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <h2 id="courier-modal-title" class="text-base font-extrabold text-slate-900">
                            {{ editingCourier ? `Ubah Ekspedisi: ${editingCourier.name}` : 'Tambah Jasa Pengiriman Baru' }}
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Nama ekspedisi langsung muncul di semua dropdown pengiriman order.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        aria-label="Tutup modal"
                        class="min-h-[40px] min-w-[40px] flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="p-5 space-y-4">
                    <div>
                        <label for="courier-name" class="block text-xs font-bold text-slate-700 mb-1">
                            Nama Jasa Pengiriman
                        </label>
                        <input
                            id="courier-name"
                            v-model="form.name"
                            @input="handleNameInput"
                            type="text"
                            required
                            maxlength="100"
                            placeholder="Contoh: POS Indonesia, AnterAja, ID Express"
                            class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-semibold text-slate-900"
                        />
                        <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1">{{ form.errors.name }}</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="courier-code" class="block text-xs font-bold text-slate-700 mb-1">
                                Kode Singkat (Unik)
                            </label>
                            <input
                                id="courier-code"
                                v-model="form.code"
                                @input="codeTouched = true"
                                type="text"
                                required
                                maxlength="30"
                                placeholder="pos / anteraja / idexpress"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                            />
                            <p v-if="form.errors.code" class="text-xs text-rose-600 mt-1">{{ form.errors.code }}</p>
                        </div>

                        <div>
                            <label for="courier-return-mult" class="block text-xs font-bold text-slate-700 mb-1">
                                Pengali Ongkir Return
                            </label>
                            <input
                                id="courier-return-mult"
                                v-model.number="form.default_return_shipping_multiplier"
                                type="number"
                                step="0.5"
                                min="0"
                                max="10"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-bold text-slate-900"
                            />
                            <p class="text-[11px] text-slate-500 mt-1">Default 2x ongkir untuk COD reguler.</p>
                            <p v-if="form.errors.default_return_shipping_multiplier" class="text-xs text-rose-600 mt-1">
                                {{ form.errors.default_return_shipping_multiplier }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <label for="courier-tracking" class="block text-xs font-bold text-slate-700 mb-1">
                            Template URL Lacak Resi (Opsional)
                        </label>
                        <input
                            id="courier-tracking"
                            v-model="form.tracking_url_template"
                            type="text"
                            maxlength="255"
                            placeholder="https://cekresi.com/?noresi={tracking_number}"
                            class="w-full min-h-[44px] rounded-xl border-slate-300 text-xs font-mono text-slate-800"
                        />
                        <p class="text-[11px] text-slate-500 mt-1">
                            Gunakan <code>{tracking_number}</code> sebagai posisi nomor resi.
                        </p>
                        <p v-if="form.errors.tracking_url_template" class="text-xs text-rose-600 mt-1">
                            {{ form.errors.tracking_url_template }}
                        </p>
                    </div>

                    <label class="flex items-center gap-2.5 rounded-xl bg-slate-50 border border-slate-200 p-3 cursor-pointer">
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        />
                        <span class="text-xs font-bold text-slate-800">Aktifkan di dropdown input order</span>
                    </label>
                    <p v-if="form.errors.is_active" class="text-xs text-rose-600">{{ form.errors.is_active }}</p>

                    <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeModal"
                            class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="min-h-[44px] sm:min-h-[38px] px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                        >
                            {{ form.processing ? 'Menyimpan...' : (editingCourier ? 'Simpan Perubahan' : 'Tambah Ekspedisi') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmModal
            :show="courierToDelete !== null"
            title="Hapus Jasa Pengiriman?"
            :message="courierToDelete ? `Ekspedisi ${courierToDelete.name} (${courierToDelete.code}) belum memiliki order dan akan dihapus permanen.` : ''"
            confirm-label="Ya, Hapus"
            tone="danger"
            :busy="deletingBusy"
            @confirm="confirmDeleteCourier"
            @cancel="courierToDelete = null"
        />
    </AuthenticatedLayout>
</template>

