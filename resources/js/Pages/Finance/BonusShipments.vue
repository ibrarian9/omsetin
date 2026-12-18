<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { Gift, PackageCheck, Truck, CheckCircle2, Clock, Wallet } from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';

const props = defineProps<{
    shipments: any;
    permissions?: {
        can_manage_all_data?: boolean;
    };
}>();

const page = usePage();
const canManage = computed(() =>
    Boolean(props.permissions?.can_manage_all_data ?? (page.props as any).auth?.permissions?.can_manage_all_data)
);

const editingTrackingId = ref<number | null>(null);
const trackingDraft = ref('');

function updateStatus(shipment: any, status: string) {
    if (!canManage.value) return;
    router.patch(route('finance.bonus-shipments.status', shipment.id), {
        status,
        tracking_number: shipment.tracking_number || undefined,
    }, {
        preserveScroll: true,
    });
}

function saveTracking(shipment: any) {
    if (!canManage.value) return;
    router.patch(route('finance.bonus-shipments.status', shipment.id), {
        status: shipment.status,
        tracking_number: trackingDraft.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            editingTrackingId.value = null;
        },
    });
}

function statusBadge(status: string) {
    switch (status) {
        case 'delivered': return { label: 'Diterima', cls: 'bg-emerald-50 text-emerald-700 ring-emerald-200', icon: CheckCircle2 };
        case 'shipped': return { label: 'Dikirim', cls: 'bg-sky-50 text-sky-700 ring-sky-200', icon: Truck };
        case 'packed': return { label: 'Dikemas', cls: 'bg-indigo-50 text-indigo-700 ring-indigo-200', icon: PackageCheck };
        default: return { label: 'Pending', cls: 'bg-amber-50 text-amber-700 ring-amber-200', icon: Clock };
    }
}
</script>

<template>
    <Head title="Pengiriman Bonus Merchandise" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h2 class="text-xl font-bold leading-tight text-slate-900 flex items-center gap-2">
                    <Gift class="w-5 h-5 text-indigo-600" />
                    <span>Pengiriman Bonus Merchandise</span>
                </h2>
                <p class="text-xs text-slate-500 mt-1">
                    Daftar bonus tumbler / scarf yang berhak dikirimkan sesuai pembelian paket bundling customer
                </p>
            </div>
        </template>

        <div class="space-y-5">
            <!-- Tab Navigasi Keuangan: Rekon COD | Pengiriman Bonus -->
            <div class="inline-flex items-center gap-1 rounded-2xl bg-white p-1.5 border border-slate-200 shadow-2xs">
                <Link
                    :href="route('finance.cod-reconciliation')"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition"
                >
                    <Wallet class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Rekonsiliasi COD</span>
                </Link>
                <Link
                    :href="route('finance.bonus-shipments')"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white shadow-xs"
                >
                    <Gift class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Pengiriman Bonus</span>
                </Link>
            </div>

        <div class="om-panel">
            <div class="om-panel-header border-l-4 border-l-indigo-600">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">
                        Daftar Antrian Bonus ({{ shipments?.total || 0 }})
                    </h3>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Finance dan Ketua Tim dapat memperbarui status kemasan, nomor resi, dan pengiriman bonus.
                    </p>
                </div>
            </div>

            <!-- Kartu Mobile Bonus -->
            <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                <div v-for="s in (shipments?.data || [])" :key="`m-${s.id}`" class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-3 shadow-2xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-sm text-slate-900 truncate">{{ s.customer?.name || '-' }}</div>
                            <div class="text-xs text-slate-600 mt-0.5">{{ formatDate(s.order?.order_date || s.created_at) }}</div>
                        </div>
                        <select
                            v-if="canManage"
                            :value="s.status"
                            aria-label="Status kirim bonus"
                            @change="updateStatus(s, ($event.target as HTMLSelectElement).value)"
                            class="min-h-[40px] text-xs rounded-xl border-0 py-1.5 px-2.5 font-bold ring-1 ring-inset cursor-pointer shrink-0"
                            :class="statusBadge(s.status).cls"
                        >
                            <option value="pending">Pending</option>
                            <option value="packed">Dikemas</option>
                            <option value="shipped">Dikirim</option>
                            <option value="delivered">Diterima</option>
                        </select>
                        <span
                            v-else
                            class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold ring-1 ring-inset shrink-0"
                            :class="statusBadge(s.status).cls"
                        >
                            {{ statusBadge(s.status).label }}
                        </span>
                    </div>

                    <div class="text-xs text-slate-600 line-clamp-2">
                        {{ s.shipping_address || s.customer?.address_detail || '-' }}
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                        <div>
                            <ProductBrandBadges :label="s.product?.name || 'Merchandise'" :code="s.product?.sku" display="full" size="xs" />
                            <div class="text-[11px] text-slate-600 mt-0.5">Qty: {{ s.quantity }} unit</div>
                        </div>
                        <div v-if="editingTrackingId === s.id" class="flex items-center gap-1.5">
                            <input v-model="trackingDraft" type="text" placeholder="No. Resi" class="min-h-[40px] text-xs rounded-lg border-slate-300 py-1 px-2 w-32 font-mono" />
                            <button type="button" @click="saveTracking(s)" class="min-h-[40px] px-2.5 py-1 rounded-lg bg-indigo-600 text-white text-xs font-bold cursor-pointer">Simpan</button>
                            <button type="button" @click="editingTrackingId = null" class="min-h-[40px] px-2 py-1 text-xs text-slate-600 cursor-pointer">Batal</button>
                        </div>
                        <div v-else class="flex items-center gap-2 text-xs">
                            <span class="font-mono text-slate-700">{{ s.tracking_number || '-' }}</span>
                            <button
                                v-if="canManage"
                                type="button"
                                @click="editingTrackingId = s.id; trackingDraft = s.tracking_number || ''"
                                class="min-h-[40px] px-2 text-indigo-700 font-bold hover:underline cursor-pointer"
                            >
                                Ubah
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="!(shipments?.data?.length)" class="text-center py-10 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                    Belum ada catatan pengiriman bonus merchandise.
                </div>
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="om-table">
                    <thead>
                        <tr>
                            <th class="px-4 py-3.5">Hari &amp; Tanggal Order</th>
                            <th class="px-4 py-3.5">Customer &amp; Alamat</th>
                            <th class="px-4 py-3.5">Item Bonus &amp; Qty</th>
                            <th class="px-4 py-3.5">Resi Bonus</th>
                            <th class="px-4 py-3.5 text-center">Status Kirim</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in (shipments?.data || [])" :key="s.id">
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="font-bold text-slate-900 capitalize">{{ formatDayName(s.order?.order_date || s.created_at) }}</div>
                                <div class="text-xs text-slate-500">{{ formatDate(s.order?.order_date || s.created_at) }}</div>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-semibold text-slate-900">{{ s.customer?.name || '-' }}</div>
                                <div class="text-xs text-slate-500 line-clamp-2 max-w-xs">{{ s.shipping_address || s.customer?.address_detail || '-' }}</div>
                            </td>
                            <td class="px-4 py-3.5">
                                <ProductBrandBadges
                                    :label="s.product?.name || 'Merchandise'"
                                    :code="s.product?.sku"
                                    display="full"
                                    size="xs"
                                />
                                <div class="text-xs text-slate-500 mt-1">Qty: {{ s.quantity }} unit</div>
                            </td>
                            <td class="px-4 py-3.5">
                                <div v-if="editingTrackingId === s.id" class="flex items-center gap-1.5">
                                    <input v-model="trackingDraft" type="text" placeholder="No. Resi" class="text-xs rounded-lg border-slate-300 py-1 px-2 w-36 font-mono" />
                                    <button type="button" @click="saveTracking(s)" class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white text-[11px] font-bold">Simpan</button>
                                    <button type="button" @click="editingTrackingId = null" class="px-2 py-1 text-[11px] text-slate-500">Batal</button>
                                </div>
                                <div v-else class="flex items-center gap-2">
                                    <span class="font-mono text-xs text-slate-700">{{ s.tracking_number || '-' }}</span>
                                    <button
                                        v-if="canManage"
                                        type="button"
                                        @click="editingTrackingId = s.id; trackingDraft = s.tracking_number || ''"
                                        class="text-[11px] text-indigo-600 hover:underline font-semibold"
                                    >
                                        Ubah
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                <select
                                    v-if="canManage"
                                    :value="s.status"
                                    @change="updateStatus(s, ($event.target as HTMLSelectElement).value)"
                                    class="text-xs rounded-xl border-0 py-1 px-2.5 font-bold ring-1 ring-inset cursor-pointer"
                                    :class="statusBadge(s.status).cls"
                                >
                                    <option value="pending">Pending</option>
                                    <option value="packed">Dikemas</option>
                                    <option value="shipped">Dikirim</option>
                                    <option value="delivered">Diterima</option>
                                </select>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold ring-1 ring-inset"
                                    :class="statusBadge(s.status).cls"
                                >
                                    {{ statusBadge(s.status).label }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!(shipments?.data?.length)">
                            <td colspan="5" class="text-center py-12 text-slate-400">
                                Belum ada catatan pengiriman bonus merchandise.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <TablePaginationBar
                mode="server"
                :from="shipments?.from"
                :to="shipments?.to"
                :total="shipments?.total || 0"
                :per-page="shipments?.per_page || 20"
                :links="shipments?.links || []"
                item-label="bonus"
            />
        </div>
        </div>
    </AuthenticatedLayout>
</template>

