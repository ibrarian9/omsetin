<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { Search, Package, BarChart3, Pencil, Check, X } from 'lucide-vue-next';
import { formatBox, formatPv } from '@/utils/number';
import { primaryProductBrand } from '@/utils/badges';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';

const props = defineProps<{
    products: any[];
    bundles: any[];
    canManagePv?: boolean;
}>();

const editingPvKey = ref<string | null>(null);
const editingPvValue = ref<number>(0);
const savingPv = ref(false);

function startEditPv(type: 'product' | 'bundle', item: any) {
    editingPvKey.value = `${type}:${item.id}`;
    editingPvValue.value = Number(type === 'bundle' ? (item.effective_pv ?? item.pv ?? 0) : (item.pv ?? 0));
}

function cancelEditPv() {
    editingPvKey.value = null;
}

function saveEditPv(type: 'product' | 'bundle', id: number) {
    if (savingPv.value) return;
    savingPv.value = true;
    const url = type === 'bundle'
        ? route('product-bundles.update-pv', id)
        : route('products.update-pv', id);

    router.patch(url, { pv: Math.max(0, Math.round(Number(editingPvValue.value || 0))) }, {
        preserveScroll: true,
        onSuccess: () => {
            editingPvKey.value = null;
        },
        onFinish: () => {
            savingPv.value = false;
        },
    });
}

const searchQuery = ref('');
const bundlePerPage = ref<number>(20);
const bundlePage = ref<number>(1);

const filteredBundles = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.bundles;
    return props.bundles.filter((b: any) =>
        (b.name || '').toLowerCase().includes(q) ||
        (b.code || '').toLowerCase().includes(q)
    );
});

const bundleTotalPages = computed(() => Math.max(1, Math.ceil(filteredBundles.value.length / bundlePerPage.value)));
const paginatedBundles = computed(() => {
    const start = (bundlePage.value - 1) * bundlePerPage.value;
    return filteredBundles.value.slice(start, start + bundlePerPage.value);
});
const bundleFrom = computed(() => (filteredBundles.value.length ? (bundlePage.value - 1) * bundlePerPage.value + 1 : 0));
const bundleTo = computed(() => Math.min(bundlePage.value * bundlePerPage.value, filteredBundles.value.length));

watch([searchQuery, bundlePerPage], () => {
    bundlePage.value = 1;
});

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val);
}

function juniorPrice(b: any): number {
    return Number(b.junior_dealer_cogs || b.cogs_price || 0);
}

function entryPrice(b: any): number {
    return Number(b.entry_dealer_cogs || b.cogs_price || 0);
}
</script>

<template>
    <Head title="Katalog Produk &amp; Paket Bundling" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Master Katalog Produk &amp; Paket Bundling
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Daftar {{ bundles.length }} paket aktif dengan tarif Tagihan Junior Dealer untuk JD Modal Sendiri &amp; Entry Dealer untuk Dealer dan Advertiser Modal Tim
                    </p>
                </div>
                <Link
                    :href="route('analytics.products-regions')"
                    class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition"
                >
                    <BarChart3 class="w-3.5 h-3.5" />
                    <span>Analisa Terjual, Repeat &amp; Return</span>
                </Link>
            </div>
        </template>

        <div class="space-y-8">
            <!-- Katalog Paket Bundling -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 bg-indigo-100/80 text-indigo-700 rounded-xl">
                            <Package class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Daftar Paket Produk &bull; {{ filteredBundles.length }} dari {{ bundles.length }} Paket
                            </h3>
                            <p class="text-xs text-slate-500">
                                Tagihan <strong>Junior Dealer</strong> khusus order JD modal sendiri; <strong>Entry Dealer</strong> berlaku untuk Dealer &amp; Advertiser modal tim
                            </p>
                        </div>
                    </div>

                    <div class="relative w-full sm:w-72">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama paket atau SKU..."
                            class="w-full pl-9 pr-3 py-2 text-xs rounded-xl border-slate-300 bg-white focus:ring-indigo-500 focus:border-indigo-500"
                        />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Nama Paket &amp; SKU</th>
                                <th class="px-4 py-3.5 text-center">Box &amp; PV</th>
                                <th class="px-4 py-3.5 text-right">Harga Jual / Omset</th>
                                <th class="px-4 py-3.5 text-right">Junior Dealer</th>
                                <th class="px-4 py-3.5 text-right">Entry Dealer</th>
                                <th class="px-4 py-3.5 text-right">Margin Kotor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="b in paginatedBundles"
                                :key="b.id"
                                class="border-l-4"
                                :class="primaryProductBrand(`${b.name} ${b.code}`).rowBorderClass"
                            >
                                <td class="px-4 py-3.5">
                                    <ProductBrandBadges :label="b.name" :code="b.code" display="full" size="xs" />
                                    <div class="text-xs font-mono text-slate-400 mt-1">{{ b.code }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-indigo-600">{{ formatBox(b.total_box) }} Box</div>
                                    <div v-if="editingPvKey === `bundle:${b.id}`" class="mt-1 inline-flex items-center gap-1">
                                        <input
                                            v-model.number="editingPvValue"
                                            type="number"
                                            min="0"
                                            class="w-20 px-2 py-0.5 text-xs font-mono rounded-lg border-indigo-300 text-center"
                                            @keyup.enter="saveEditPv('bundle', b.id)"
                                        />
                                        <button type="button" @click="saveEditPv('bundle', b.id)" :disabled="savingPv" class="p-1 rounded bg-emerald-600 text-white hover:bg-emerald-700 cursor-pointer" title="Simpan PV">
                                            <Check class="w-3 h-3" />
                                        </button>
                                        <button type="button" @click="cancelEditPv" class="p-1 rounded bg-slate-200 text-slate-600 hover:bg-slate-300 cursor-pointer" title="Batal">
                                            <X class="w-3 h-3" />
                                        </button>
                                    </div>
                                    <div v-else class="mt-1 inline-flex items-center gap-1">
                                        <span class="px-2 py-0.5 rounded-full bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-200 text-[11px] font-bold font-mono">
                                            {{ formatPv(b.effective_pv ?? b.pv ?? 0) }} PV
                                        </span>
                                        <button
                                            v-if="canManagePv"
                                            type="button"
                                            @click="startEditPv('bundle', b)"
                                            class="p-1 rounded text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 cursor-pointer"
                                            title="Ubah PV paket"
                                        >
                                            <Pencil class="w-3 h-3" />
                                        </button>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono font-bold text-slate-900 whitespace-nowrap">{{ formatCurrency(b.selling_price) }}</td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <span class="font-bold text-indigo-700">{{ formatCurrency(juniorPrice(b)) }}</span>
                                    <div class="text-[11px] text-slate-400 font-sans">Tarif JD &bull; Modal Sendiri</div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <span class="font-bold text-amber-700">{{ formatCurrency(entryPrice(b)) }}</span>
                                    <div class="text-[11px] text-slate-400 font-sans">Tarif Ketua &amp; Adv Tim</div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-emerald-600">
                                        JD: {{ formatCurrency(Number(b.selling_price) - juniorPrice(b)) }}
                                    </div>
                                    <div class="text-xs font-semibold text-emerald-700">
                                        Tim: {{ formatCurrency(Number(b.selling_price) - entryPrice(b)) }}
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="paginatedBundles.length === 0">
                                <td colspan="6" class="px-4 py-10 text-center text-slate-400">
                                    Tidak ditemukan paket dengan kata kunci "{{ searchQuery }}".
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="client"
                    :from="bundleFrom"
                    :to="bundleTo"
                    :total="filteredBundles.length"
                    :per-page="bundlePerPage"
                    :current-page="bundlePage"
                    :total-pages="bundleTotalPages"
                    item-label="paket"
                    @update:current-page="bundlePage = $event"
                    @update:per-page="bundlePerPage = $event"
                />
            </div>

            <!-- Base SKUs -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-amber-500">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Base SKU Satuan Gudang</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Referensi stok unit dan harga dasar masing-masing produk</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">SKU</th>
                                <th class="px-4 py-3.5">Nama Produk</th>
                                <th class="px-4 py-3.5 text-center">Tipe</th>
                                <th class="px-4 py-3.5 text-center">Box Eq</th>
                                <th class="px-4 py-3.5 text-center">PV Satuan</th>
                                <th class="px-4 py-3.5 text-right">Harga Jual</th>
                                <th class="px-4 py-3.5 text-right">Tagihan Junior Dealer</th>
                                <th class="px-4 py-3.5 text-right">Tagihan Entry Dealer</th>
                                <th class="px-4 py-3.5 text-center">Stok Gudang</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in products"
                                :key="p.id"
                                class="border-l-4"
                                :class="primaryProductBrand(`${p.name} ${p.sku}`).rowBorderClass"
                            >
                                <td class="px-4 py-3.5 font-mono font-bold text-slate-900">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <ProductBrandBadges :label="p.name" :code="p.sku" size="xs" />
                                        <span>{{ p.sku }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 font-medium">{{ p.name }}</td>
                                <td class="px-4 py-3.5 text-center uppercase font-bold text-[11px] text-slate-500">{{ p.type }}</td>
                                <td class="px-4 py-3.5 text-center font-bold text-indigo-600">{{ p.box_equivalent }}</td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div v-if="editingPvKey === `product:${p.id}`" class="inline-flex items-center gap-1">
                                        <input
                                            v-model.number="editingPvValue"
                                            type="number"
                                            min="0"
                                            class="w-20 px-2 py-0.5 text-xs font-mono rounded-lg border-indigo-300 text-center"
                                            @keyup.enter="saveEditPv('product', p.id)"
                                        />
                                        <button type="button" @click="saveEditPv('product', p.id)" :disabled="savingPv" class="p-1 rounded bg-emerald-600 text-white hover:bg-emerald-700 cursor-pointer" title="Simpan PV">
                                            <Check class="w-3 h-3" />
                                        </button>
                                        <button type="button" @click="cancelEditPv" class="p-1 rounded bg-slate-200 text-slate-600 hover:bg-slate-300 cursor-pointer" title="Batal">
                                            <X class="w-3 h-3" />
                                        </button>
                                    </div>
                                    <div v-else class="inline-flex items-center gap-1">
                                        <span class="px-2 py-0.5 rounded-full bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-200 text-[11px] font-bold font-mono">
                                            {{ formatPv(p.pv ?? 0) }} PV
                                        </span>
                                        <button
                                            v-if="canManagePv"
                                            type="button"
                                            @click="startEditPv('product', p)"
                                            class="p-1 rounded text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 cursor-pointer"
                                            title="Ubah PV produk"
                                        >
                                            <Pencil class="w-3 h-3" />
                                        </button>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono font-medium text-slate-900">{{ formatCurrency(p.base_selling_price) }}</td>
                                <td class="px-4 py-3.5 text-right font-mono text-indigo-700 font-semibold">{{ formatCurrency(p.junior_dealer_cogs || p.base_cogs_price) }}</td>
                                <td class="px-4 py-3.5 text-right font-mono text-amber-700 font-semibold">{{ formatCurrency(p.entry_dealer_cogs || p.base_cogs_price) }}</td>
                                <td class="px-4 py-3.5 text-center font-bold text-slate-800">{{ p.current_stock }} unit</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
