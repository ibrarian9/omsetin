<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import { formatBox, formatPv } from '@/utils/number';
import { primaryProductBrand } from '@/utils/badges';
import {
    Boxes,
    Calculator,
    CheckCircle2,
    Edit3,
    ExternalLink,
    Package,
    PackagePlus,
    Plus,
    Power,
    Search,
    Trash2,
    X,
    XCircle,
} from 'lucide-vue-next';

interface ProductRow {
    id: number;
    sku: string;
    name: string;
    type: 'main' | 'merchandise' | 'packaging';
    box_equivalent: number;
    pv: number;
    base_selling_price: number;
    base_cogs_price: number;
    junior_dealer_cogs: number;
    entry_dealer_cogs: number;
    current_stock: number;
    min_stock_alert: number;
    is_active: boolean;
    order_items_count: number;
    bundle_items_count: number;
}

interface BundleComponentRow {
    product_id: number;
    qty: number;
    sku?: string | null;
    name?: string | null;
}

interface BundleRow {
    id: number;
    code: string;
    name: string;
    selling_price: number;
    cogs_price: number;
    junior_dealer_cogs: number;
    entry_dealer_cogs: number;
    total_box: number;
    pv: number;
    effective_pv: number;
    default_promo_cost: number;
    eligible_bonus_product_id: number | null;
    bonus_product_name: string | null;
    is_active: boolean;
    order_items_count: number;
    items: BundleComponentRow[];
}

const props = defineProps<{
    bundles: BundleRow[];
    products: ProductRow[];
    merchandiseProducts: ProductRow[];
    summary: {
        total_bundles: number;
        active_bundles: number;
        inactive_bundles: number;
        total_products: number;
        active_products: number;
    };
}>();

const activeTab = ref<'bundles' | 'products'>('bundles');
const searchQuery = ref('');
const statusFilter = ref<'all' | 'active' | 'inactive'>('all');
const bundlePerPage = ref<number>(20);
const bundlePage = ref<number>(1);

const productsById = computed<Map<number, ProductRow>>(() => {
    const map = new Map<number, ProductRow>();
    for (const p of props.products || []) {
        map.set(p.id, p);
    }
    return map;
});

const selectableBaseProducts = computed<ProductRow[]>(() =>
    (props.products || []).filter((p) => p.is_active)
);

const filteredBundles = computed<BundleRow[]>(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return (props.bundles || []).filter((b) => {
        if (statusFilter.value === 'active' && !b.is_active) return false;
        if (statusFilter.value === 'inactive' && b.is_active) return false;
        if (!q) return true;
        const componentText = (b.items || []).map((i) => `${i.name || ''} ${i.sku || ''}`).join(' ').toLowerCase();
        return (
            b.name.toLowerCase().includes(q)
            || b.code.toLowerCase().includes(q)
            || componentText.includes(q)
        );
    });
});

const bundleTotalPages = computed(() => Math.max(1, Math.ceil(filteredBundles.value.length / bundlePerPage.value)));
const paginatedBundles = computed(() => {
    const start = (bundlePage.value - 1) * bundlePerPage.value;
    return filteredBundles.value.slice(start, start + bundlePerPage.value);
});
const bundleFrom = computed(() => (filteredBundles.value.length ? (bundlePage.value - 1) * bundlePerPage.value + 1 : 0));
const bundleTo = computed(() => Math.min(bundlePage.value * bundlePerPage.value, filteredBundles.value.length));

watch([searchQuery, statusFilter, bundlePerPage], () => {
    bundlePage.value = 1;
});

const filteredProducts = computed<ProductRow[]>(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return (props.products || []).filter((p) => {
        if (statusFilter.value === 'active' && !p.is_active) return false;
        if (statusFilter.value === 'inactive' && p.is_active) return false;
        if (!q) return true;
        return (
            p.name.toLowerCase().includes(q)
            || p.sku.toLowerCase().includes(q)
            || p.type.toLowerCase().includes(q)
        );
    });
});

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(val || 0));
}

function slugifyUpperCode(raw: string, maxLen = 50): string {
    return raw
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, maxLen);
}

// ===== Bundle Create / Edit Modal =====
const isBundleModalOpen = ref(false);
const editingBundle = ref<BundleRow | null>(null);
const bundleCodeTouched = ref(false);

const bundleForm = useForm({
    name: '',
    code: '',
    selling_price: 0,
    junior_dealer_cogs: 0,
    entry_dealer_cogs: 0,
    total_box: 1,
    pv: 0,
    default_promo_cost: 0,
    eligible_bonus_product_id: '' as number | '',
    is_active: true,
    items: [] as Array<{ product_id: number | ''; qty: number }>,
});

const bundleMarginJd = computed(() => Number(bundleForm.selling_price || 0) - Number(bundleForm.junior_dealer_cogs || 0));
const bundleMarginEd = computed(() => Number(bundleForm.selling_price || 0) - Number(bundleForm.entry_dealer_cogs || 0));

function handleBundleNameInput() {
    if (!editingBundle.value && !bundleCodeTouched.value) {
        bundleForm.code = slugifyUpperCode(bundleForm.name, 50);
    }
}

function addBundleComponentRow() {
    const firstMain = selectableBaseProducts.value.find((p) => p.type === 'main') ?? selectableBaseProducts.value[0];
    bundleForm.items.push({
        product_id: firstMain ? firstMain.id : '',
        qty: 1,
    });
}

function removeBundleComponentRow(index: number) {
    bundleForm.items.splice(index, 1);
}

function calculateBundleFromComponents() {
    let totalBox = 0;
    let totalPv = 0;
    let totalSelling = 0;
    let totalJd = 0;
    let totalEd = 0;
    const nameParts: string[] = [];

    for (const row of bundleForm.items) {
        const product = productsById.value.get(Number(row.product_id));
        const qty = Math.max(1, Math.round(Number(row.qty || 1)));
        if (!product) continue;

        totalBox += Number(product.box_equivalent || 0) * qty;
        totalPv += Number(product.pv || 0) * qty;
        totalSelling += Number(product.base_selling_price || 0) * qty;
        totalJd += Number(product.junior_dealer_cogs || product.base_cogs_price || 0) * qty;
        totalEd += Number(product.entry_dealer_cogs || product.base_cogs_price || 0) * qty;
        nameParts.push(`${qty} ${product.name}`);
    }

    if (nameParts.length === 0) return;

    bundleForm.total_box = Math.max(0.01, Math.round(totalBox * 100) / 100);
    bundleForm.pv = Math.max(0, Math.round(totalPv));
    bundleForm.selling_price = Math.round(totalSelling);
    bundleForm.junior_dealer_cogs = Math.round(totalJd);
    bundleForm.entry_dealer_cogs = Math.round(totalEd);

    if (!bundleForm.name.trim()) {
        bundleForm.name = nameParts.join(' + ');
        if (!bundleCodeTouched.value) {
            bundleForm.code = slugifyUpperCode(bundleForm.name, 50);
        }
    }

    if (bundleForm.total_box >= 2 && !bundleForm.eligible_bonus_product_id && props.merchandiseProducts.length > 0) {
        const tumbler = props.merchandiseProducts.find((m) => m.sku.includes('TUMBLER')) ?? props.merchandiseProducts[0];
        if (tumbler) {
            bundleForm.eligible_bonus_product_id = tumbler.id;
        }
    }
}

function openCreateBundleModal() {
    editingBundle.value = null;
    bundleCodeTouched.value = false;
    bundleForm.reset();
    bundleForm.clearErrors();
    bundleForm.name = '';
    bundleForm.code = '';
    bundleForm.selling_price = 0;
    bundleForm.junior_dealer_cogs = 0;
    bundleForm.entry_dealer_cogs = 0;
    bundleForm.total_box = 1;
    bundleForm.pv = 0;
    bundleForm.default_promo_cost = 0;
    bundleForm.eligible_bonus_product_id = '';
    bundleForm.is_active = true;
    bundleForm.items = [];
    addBundleComponentRow();
    isBundleModalOpen.value = true;
}

function openEditBundleModal(bundle: BundleRow) {
    editingBundle.value = bundle;
    bundleCodeTouched.value = true;
    bundleForm.clearErrors();
    bundleForm.name = bundle.name;
    bundleForm.code = bundle.code;
    bundleForm.selling_price = Number(bundle.selling_price || 0);
    bundleForm.junior_dealer_cogs = Number(bundle.junior_dealer_cogs || 0);
    bundleForm.entry_dealer_cogs = Number(bundle.entry_dealer_cogs || 0);
    bundleForm.total_box = Number(bundle.total_box || 1);
    bundleForm.pv = Number(bundle.pv || 0);
    bundleForm.default_promo_cost = Number(bundle.default_promo_cost || 0);
    bundleForm.eligible_bonus_product_id = bundle.eligible_bonus_product_id ?? '';
    bundleForm.is_active = Boolean(bundle.is_active);
    bundleForm.items = (bundle.items || []).map((i) => ({
        product_id: i.product_id,
        qty: i.qty,
    }));
    isBundleModalOpen.value = true;
}

function closeBundleModal() {
    if (bundleForm.processing) return;
    isBundleModalOpen.value = false;
}

function submitBundleForm() {
    const cleanItems = bundleForm.items
        .filter((r) => Number(r.product_id) > 0 && Number(r.qty) >= 1)
        .map((r) => ({ product_id: Number(r.product_id), qty: Math.round(Number(r.qty)) }));

    bundleForm
        .transform((data) => ({
            ...data,
            eligible_bonus_product_id: data.eligible_bonus_product_id === '' ? null : Number(data.eligible_bonus_product_id),
            items: cleanItems,
        }));

    if (editingBundle.value) {
        bundleForm.patch(route('admin.catalog.bundles.update', editingBundle.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                isBundleModalOpen.value = false;
            },
        });
    } else {
        bundleForm.post(route('admin.catalog.bundles.store'), {
            preserveScroll: true,
            onSuccess: () => {
                isBundleModalOpen.value = false;
            },
        });
    }
}

// ===== Base Product Create / Edit Modal =====
const isProductModalOpen = ref(false);
const editingProduct = ref<ProductRow | null>(null);
const productSkuTouched = ref(false);

const productForm = useForm({
    sku: '',
    name: '',
    type: 'main' as 'main' | 'merchandise' | 'packaging',
    box_equivalent: 1,
    pv: 0,
    base_selling_price: 0,
    junior_dealer_cogs: 0,
    entry_dealer_cogs: 0,
    current_stock: 0,
    min_stock_alert: 10,
    is_active: true,
});

function handleProductNameInput() {
    if (!editingProduct.value && !productSkuTouched.value) {
        productForm.sku = slugifyUpperCode(productForm.name, 50);
    }
}

function openCreateProductModal() {
    editingProduct.value = null;
    productSkuTouched.value = false;
    productForm.reset();
    productForm.clearErrors();
    productForm.sku = '';
    productForm.name = '';
    productForm.type = 'main';
    productForm.box_equivalent = 1;
    productForm.pv = 0;
    productForm.base_selling_price = 0;
    productForm.junior_dealer_cogs = 0;
    productForm.entry_dealer_cogs = 0;
    productForm.current_stock = 0;
    productForm.min_stock_alert = 10;
    productForm.is_active = true;
    isProductModalOpen.value = true;
}

function openEditProductModal(product: ProductRow) {
    editingProduct.value = product;
    productSkuTouched.value = true;
    productForm.clearErrors();
    productForm.sku = product.sku;
    productForm.name = product.name;
    productForm.type = product.type;
    productForm.box_equivalent = Number(product.box_equivalent || 0);
    productForm.pv = Number(product.pv || 0);
    productForm.base_selling_price = Number(product.base_selling_price || 0);
    productForm.junior_dealer_cogs = Number(product.junior_dealer_cogs || 0);
    productForm.entry_dealer_cogs = Number(product.entry_dealer_cogs || 0);
    productForm.current_stock = Number(product.current_stock || 0);
    productForm.min_stock_alert = Number(product.min_stock_alert || 10);
    productForm.is_active = Boolean(product.is_active);
    isProductModalOpen.value = true;
}

function closeProductModal() {
    if (productForm.processing) return;
    isProductModalOpen.value = false;
}

function submitProductForm() {
    if (editingProduct.value) {
        productForm.patch(route('admin.catalog.products.update', editingProduct.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                isProductModalOpen.value = false;
            },
        });
    } else {
        productForm.post(route('admin.catalog.products.store'), {
            preserveScroll: true,
            onSuccess: () => {
                isProductModalOpen.value = false;
            },
        });
    }
}

// ===== Toggle & Safe Delete =====
const busyActionKey = ref<string | null>(null);

function toggleBundle(bundle: BundleRow) {
    if (busyActionKey.value) return;
    busyActionKey.value = `bundle:${bundle.id}`;
    router.patch(route('admin.catalog.bundles.toggle', bundle.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            busyActionKey.value = null;
        },
    });
}

function toggleProduct(product: ProductRow) {
    if (busyActionKey.value) return;
    busyActionKey.value = `product:${product.id}`;
    router.patch(route('admin.catalog.products.toggle', product.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            busyActionKey.value = null;
        },
    });
}

const deleteTarget = ref<{ kind: 'bundle'; item: BundleRow } | { kind: 'product'; item: ProductRow } | null>(null);
const deletingBusy = ref(false);

function confirmDelete() {
    if (!deleteTarget.value || deletingBusy.value) return;
    deletingBusy.value = true;
    const url = deleteTarget.value.kind === 'bundle'
        ? route('admin.catalog.bundles.destroy', deleteTarget.value.item.id)
        : route('admin.catalog.products.destroy', deleteTarget.value.item.id);

    router.delete(url, {
        preserveScroll: true,
        onFinish: () => {
            deletingBusy.value = false;
            deleteTarget.value = null;
        },
    });
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        if (isBundleModalOpen.value) closeBundleModal();
        else if (isProductModalOpen.value) closeProductModal();
        else if (deleteTarget.value && !deletingBusy.value) deleteTarget.value = null;
    }
}

onMounted(() => document.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <Head title="Master Katalog Produk &amp; Paket Bundling" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">
                            Master Katalog Produk &amp; Paket Bundling
                        </h1>
                        <span class="px-2.5 py-0.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs font-bold text-indigo-700">
                            Super Admin
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">
                        Tambah, ubah harga/PV/HPP, atau nonaktifkan paket jual dan produk dasar. Perubahan langsung aktif di Input Order, AI Import, dan Excel.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <Link
                        :href="route('products.index')"
                        class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition"
                    >
                        <ExternalLink class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>Lihat Katalog Tim</span>
                    </Link>
                    <button
                        type="button"
                        @click="openCreateProductModal"
                        class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-xs font-bold text-amber-900 transition cursor-pointer"
                    >
                        <Boxes class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Tambah Base SKU</span>
                    </button>
                    <button
                        type="button"
                        @click="openCreateBundleModal"
                        class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer"
                    >
                        <PackagePlus class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Tambah Paket Bundling</span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- Summary KPIs -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div class="om-kpi-card border-t-indigo-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Paket Aktif</span>
                        <Package class="w-4 h-4 text-indigo-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-indigo-700 tabular-nums">
                        {{ summary.active_bundles }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5">dari {{ summary.total_bundles }} total paket</div>
                </div>

                <div class="om-kpi-card border-t-slate-400">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Paket Nonaktif</span>
                        <XCircle class="w-4 h-4 text-slate-500 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-slate-700 tabular-nums">
                        {{ summary.inactive_bundles }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5">disembunyikan dari dropdown</div>
                </div>

                <div class="om-kpi-card border-t-amber-500">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Base SKU Aktif</span>
                        <Boxes class="w-4 h-4 text-amber-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-xl sm:text-2xl font-extrabold text-amber-700 tabular-nums">
                        {{ summary.active_products }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5">dari {{ summary.total_products }} SKU gudang</div>
                </div>

                <div class="om-kpi-card border-t-emerald-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Sinkronisasi</span>
                        <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-1.5 text-sm sm:text-base font-extrabold text-emerald-700">
                        Langsung Aktif
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Order, AI Import &amp; Excel</div>
                </div>
            </div>

            <!-- Tab + Search & Status Filter Bar -->
            <div class="om-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="inline-flex rounded-xl bg-slate-100 p-1 border border-slate-200 self-start" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'bundles'"
                        @click="activeTab = 'bundles'"
                        class="min-h-[40px] sm:min-h-[36px] inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeTab === 'bundles'
                            ? 'bg-indigo-600 text-white shadow-2xs'
                            : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Package class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>Paket Bundling ({{ summary.total_bundles }})</span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'products'"
                        @click="activeTab = 'products'"
                        class="min-h-[40px] sm:min-h-[36px] inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeTab === 'products'
                            ? 'bg-indigo-600 text-white shadow-2xs'
                            : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Boxes class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>Base SKU Gudang ({{ summary.total_products }})</span>
                    </button>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 flex-1 lg:max-w-xl lg:justify-end">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                        <input
                            v-model="searchQuery"
                            type="search"
                            aria-label="Cari paket atau SKU"
                            :placeholder="activeTab === 'bundles' ? 'Cari nama paket, kode, atau komponen...' : 'Cari nama produk atau SKU...'"
                            class="w-full min-h-[44px] sm:min-h-[38px] pl-9 pr-3 rounded-xl border-slate-300 text-xs sm:text-sm text-slate-800 focus:border-indigo-500 focus:ring-indigo-500"
                        />
                    </div>

                    <div class="inline-flex rounded-xl bg-slate-100 p-1 border border-slate-200 self-start sm:self-auto">
                        <button
                            v-for="st in [
                                { key: 'all', label: 'Semua' },
                                { key: 'active', label: 'Aktif' },
                                { key: 'inactive', label: 'Nonaktif' },
                            ]"
                            :key="st.key"
                            type="button"
                            @click="statusFilter = st.key as any"
                            class="min-h-[36px] px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                            :class="statusFilter === st.key
                                ? 'bg-white text-indigo-700 shadow-2xs'
                                : 'text-slate-600 hover:text-slate-900'"
                        >
                            {{ st.label }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- TAB 1: Paket Bundling -->
            <div v-if="activeTab === 'bundles'" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900">
                            Daftar Paket Bundling ({{ filteredBundles.length }})
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Tagihan JD dipakai untuk Advertiser &amp; Junior Dealer; Entry Dealer untuk Ketua Tim / Upline.
                        </p>
                    </div>
                </div>

                <div v-if="paginatedBundles.length === 0" class="p-10 text-center space-y-2">
                    <div class="text-sm font-bold text-slate-800">Tidak ada paket yang cocok</div>
                    <p class="text-xs text-slate-600">Ubah kata kunci pencarian atau tambah paket bundling baru.</p>
                </div>

                <!-- Mobile Cards -->
                <div v-else class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="b in paginatedBundles"
                        :key="`m-b-${b.id}`"
                        class="p-4 space-y-3 bg-white border-l-4"
                        :class="primaryProductBrand(`${b.name} ${b.code}`).rowBorderClass"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <ProductBrandBadges :label="b.name" :code="b.code" display="full" size="xs" />
                                <div class="text-xs font-mono text-slate-500 mt-0.5">
                                    {{ b.code }} &middot; {{ formatBox(b.total_box) }} Box &middot; {{ formatPv(b.effective_pv) }} PV
                                </div>
                            </div>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold shrink-0"
                                :class="b.is_active
                                    ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                    : 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300'"
                            >
                                {{ b.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        <div v-if="b.items.length > 0" class="flex flex-wrap gap-1">
                            <span
                                v-for="comp in b.items"
                                :key="`${b.id}-c-${comp.product_id}`"
                                class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-mono font-semibold"
                            >
                                {{ comp.qty }}x {{ comp.sku || comp.name }}
                            </span>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-xs font-mono">
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                                <div class="text-[10px] font-sans font-bold text-slate-500">Harga Jual</div>
                                <div class="font-bold text-slate-900 mt-0.5 tabular-nums">{{ formatCurrency(b.selling_price) }}</div>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                                <div class="text-[10px] font-sans font-bold text-slate-500">Tagihan JD</div>
                                <div class="font-bold text-indigo-700 mt-0.5 tabular-nums">{{ formatCurrency(b.junior_dealer_cogs) }}</div>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                                <div class="text-[10px] font-sans font-bold text-slate-500">Entry Dealer</div>
                                <div class="font-bold text-amber-800 mt-0.5 tabular-nums">{{ formatCurrency(b.entry_dealer_cogs) }}</div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-1">
                            <button
                                type="button"
                                @click="openEditBundleModal(b)"
                                class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-800 cursor-pointer"
                            >
                                <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Ubah</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleBundle(b)"
                                :disabled="busyActionKey === `bundle:${b.id}`"
                                class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border text-xs font-bold cursor-pointer disabled:opacity-50"
                                :class="b.is_active
                                    ? 'border-amber-300 bg-amber-50 text-amber-900'
                                    : 'border-emerald-300 bg-emerald-50 text-emerald-800'"
                            >
                                <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>{{ b.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                            </button>
                            <button
                                v-if="b.order_items_count === 0"
                                type="button"
                                @click="deleteTarget = { kind: 'bundle', item: b }"
                                aria-label="Hapus paket"
                                class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-700 cursor-pointer"
                            >
                                <Trash2 class="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div v-if="paginatedBundles.length > 0" class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3">Paket &amp; Komponen</th>
                                <th class="px-3 py-3 text-center">Box / PV</th>
                                <th class="px-3 py-3 text-right">Harga Jual</th>
                                <th class="px-3 py-3 text-right">Tagihan JD</th>
                                <th class="px-3 py-3 text-right">Entry Dealer</th>
                                <th class="px-3 py-3 text-right">Order</th>
                                <th class="px-3 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="b in paginatedBundles"
                                :key="b.id"
                                class="border-l-4"
                                :class="primaryProductBrand(`${b.name} ${b.code}`).rowBorderClass"
                            >
                                <td class="px-4 py-3">
                                    <ProductBrandBadges :label="b.name" :code="b.code" display="full" size="xs" />
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="text-[11px] font-mono text-slate-500">{{ b.code }}</span>
                                        <span
                                            v-for="comp in b.items"
                                            :key="`${b.id}-d-${comp.product_id}`"
                                            class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-mono font-semibold"
                                        >
                                            {{ comp.qty }}x {{ comp.sku || comp.name }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-center whitespace-nowrap">
                                    <div class="font-bold text-indigo-700 tabular-nums">{{ formatBox(b.total_box) }} Box</div>
                                    <div class="text-[11px] font-mono font-bold text-violet-700 tabular-nums">{{ formatPv(b.effective_pv) }} PV</div>
                                </td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-slate-900 whitespace-nowrap tabular-nums">
                                    {{ formatCurrency(b.selling_price) }}
                                </td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-indigo-700 whitespace-nowrap tabular-nums">
                                    {{ formatCurrency(b.junior_dealer_cogs) }}
                                </td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-amber-800 whitespace-nowrap tabular-nums">
                                    {{ formatCurrency(b.entry_dealer_cogs) }}
                                </td>
                                <td class="px-3 py-3 text-right font-semibold text-slate-700 tabular-nums">
                                    {{ b.order_items_count.toLocaleString('id-ID') }}
                                </td>
                                <td class="px-3 py-3 text-center">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="b.is_active
                                            ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                            : 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300'"
                                    >
                                        {{ b.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEditBundleModal(b)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-bold text-slate-700 transition cursor-pointer"
                                        >
                                            <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Ubah</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleBundle(b)"
                                            :disabled="busyActionKey === `bundle:${b.id}`"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                            :class="b.is_active
                                                ? 'border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900'
                                                : 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800'"
                                        >
                                            <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>{{ b.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                        </button>
                                        <button
                                            v-if="b.order_items_count === 0"
                                            type="button"
                                            @click="deleteTarget = { kind: 'bundle', item: b }"
                                            title="Hapus paket"
                                            aria-label="Hapus paket"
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

            <!-- TAB 2: Base SKU Gudang -->
            <div v-else class="om-panel">
                <div class="om-panel-header border-l-4 border-l-amber-500">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900">
                            Base SKU Satuan Gudang ({{ filteredProducts.length }})
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Dipakai sebagai komponen penyusun Paket Bundling, stok gudang, dan merchandise bonus.
                        </p>
                    </div>
                </div>

                <div v-if="filteredProducts.length === 0" class="p-10 text-center space-y-2">
                    <div class="text-sm font-bold text-slate-800">Tidak ada produk dasar yang cocok</div>
                    <p class="text-xs text-slate-600">Ubah kata kunci pencarian atau tambah produk dasar baru.</p>
                </div>

                <!-- Mobile Cards -->
                <div v-else class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="p in filteredProducts"
                        :key="`m-p-${p.id}`"
                        class="p-4 space-y-3 bg-white border-l-4"
                        :class="primaryProductBrand(`${p.name} ${p.sku}`).rowBorderClass"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-extrabold text-sm text-slate-900">{{ p.name }}</div>
                                <div class="text-xs font-mono text-slate-500 mt-0.5">
                                    {{ p.sku }} &middot; {{ p.type.toUpperCase() }} &middot; {{ p.box_equivalent }} Box &middot; {{ formatPv(p.pv) }} PV
                                </div>
                            </div>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold shrink-0"
                                :class="p.is_active
                                    ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                    : 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300'"
                            >
                                {{ p.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-xs font-mono">
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                                <div class="text-[10px] font-sans font-bold text-slate-500">Harga Jual</div>
                                <div class="font-bold text-slate-900 mt-0.5">{{ formatCurrency(p.base_selling_price) }}</div>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                                <div class="text-[10px] font-sans font-bold text-slate-500">Tagihan JD</div>
                                <div class="font-bold text-indigo-700 mt-0.5">{{ formatCurrency(p.junior_dealer_cogs) }}</div>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                                <div class="text-[10px] font-sans font-bold text-slate-500">Stok</div>
                                <div class="font-bold text-slate-900 mt-0.5">{{ p.current_stock }} unit</div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-1">
                            <button
                                type="button"
                                @click="openEditProductModal(p)"
                                class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-800 cursor-pointer"
                            >
                                <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Ubah</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleProduct(p)"
                                :disabled="busyActionKey === `product:${p.id}`"
                                class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border text-xs font-bold cursor-pointer disabled:opacity-50"
                                :class="p.is_active
                                    ? 'border-amber-300 bg-amber-50 text-amber-900'
                                    : 'border-emerald-300 bg-emerald-50 text-emerald-800'"
                            >
                                <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>{{ p.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                            </button>
                            <button
                                v-if="p.order_items_count === 0 && p.bundle_items_count === 0"
                                type="button"
                                @click="deleteTarget = { kind: 'product', item: p }"
                                aria-label="Hapus produk dasar"
                                class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-700 cursor-pointer"
                            >
                                <Trash2 class="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div v-if="filteredProducts.length > 0" class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3">SKU &amp; Nama Produk</th>
                                <th class="px-3 py-3 text-center">Tipe</th>
                                <th class="px-3 py-3 text-center">Box / PV</th>
                                <th class="px-3 py-3 text-right">Harga Jual</th>
                                <th class="px-3 py-3 text-right">Tagihan JD</th>
                                <th class="px-3 py-3 text-right">Entry Dealer</th>
                                <th class="px-3 py-3 text-center">Stok</th>
                                <th class="px-3 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in filteredProducts"
                                :key="p.id"
                                class="border-l-4"
                                :class="primaryProductBrand(`${p.name} ${p.sku}`).rowBorderClass"
                            >
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-900">{{ p.name }}</div>
                                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">
                                        {{ p.sku }} &middot; {{ p.bundle_items_count }} paket
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-center uppercase text-[11px] font-bold text-slate-600">{{ p.type }}</td>
                                <td class="px-3 py-3 text-center whitespace-nowrap">
                                    <div class="font-bold text-indigo-700 tabular-nums">{{ p.box_equivalent }} Box</div>
                                    <div class="text-[11px] font-mono font-bold text-violet-700 tabular-nums">{{ formatPv(p.pv) }} PV</div>
                                </td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-slate-900 tabular-nums">{{ formatCurrency(p.base_selling_price) }}</td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-indigo-700 tabular-nums">{{ formatCurrency(p.junior_dealer_cogs) }}</td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-amber-800 tabular-nums">{{ formatCurrency(p.entry_dealer_cogs) }}</td>
                                <td class="px-3 py-3 text-center font-bold text-slate-800 tabular-nums">{{ p.current_stock }}</td>
                                <td class="px-3 py-3 text-center">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="p.is_active
                                            ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/25'
                                            : 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300'"
                                    >
                                        {{ p.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEditProductModal(p)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-bold text-slate-700 transition cursor-pointer"
                                        >
                                            <Edit3 class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Ubah</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleProduct(p)"
                                            :disabled="busyActionKey === `product:${p.id}`"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                            :class="p.is_active
                                                ? 'border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900'
                                                : 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800'"
                                        >
                                            <Power class="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>{{ p.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                        </button>
                                        <button
                                            v-if="p.order_items_count === 0 && p.bundle_items_count === 0"
                                            type="button"
                                            @click="deleteTarget = { kind: 'product', item: p }"
                                            title="Hapus produk dasar"
                                            aria-label="Hapus produk dasar"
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

        <!-- Modal: Create / Edit Paket Bundling -->
        <div
            v-if="isBundleModalOpen"
            role="dialog"
            aria-modal="true"
            aria-labelledby="bundle-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/50 backdrop-blur-xs overflow-y-auto"
            @click.self="closeBundleModal"
        >
            <div class="w-full max-w-2xl my-auto rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3 shrink-0">
                    <div>
                        <h2 id="bundle-modal-title" class="text-base font-extrabold text-slate-900">
                            {{ editingBundle ? `Ubah Paket: ${editingBundle.name}` : 'Tambah Paket Bundling Baru' }}
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Susun komponen SKU lalu tekan Hitung Otomatis, atau isi harga &amp; PV secara manual untuk paket promo.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeBundleModal"
                        aria-label="Tutup modal paket"
                        class="min-h-[40px] min-w-[40px] flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitBundleForm" class="p-5 space-y-4 overflow-y-auto">
                    <!-- Komponen SKU Penyusun -->
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-extrabold text-slate-800">Komponen Base SKU (Opsional tapi Disarankan)</span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="addBundleComponentRow"
                                    class="min-h-[36px] inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-xs font-bold text-slate-700 cursor-pointer"
                                >
                                    <Plus class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span>Tambah Item</span>
                                </button>
                                <button
                                    type="button"
                                    @click="calculateBundleFromComponents"
                                    :disabled="bundleForm.items.length === 0"
                                    class="min-h-[36px] inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white cursor-pointer disabled:opacity-40"
                                >
                                    <Calculator class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span>Hitung Otomatis</span>
                                </button>
                            </div>
                        </div>

                        <div v-if="bundleForm.items.length === 0" class="text-xs text-slate-500">
                            Belum ada komponen dipilih. Tambahkan SKU dasar agar stok dan kalkulator otomatis tersinkron.
                        </div>

                        <div v-for="(row, idx) in bundleForm.items" :key="`comp-${idx}`" class="flex items-center gap-2">
                            <select
                                v-model="row.product_id"
                                aria-label="Pilih produk komponen"
                                class="flex-1 min-h-[42px] rounded-xl border-slate-300 text-xs font-semibold text-slate-800 bg-white"
                            >
                                <option value="">Pilih Base SKU...</option>
                                <option v-for="p in products" :key="p.id" :value="p.id">
                                    {{ p.name }} ({{ p.sku }} &middot; {{ p.box_equivalent }} Box &middot; {{ p.pv }} PV)
                                </option>
                            </select>
                            <input
                                v-model.number="row.qty"
                                type="number"
                                min="1"
                                max="999"
                                aria-label="Jumlah qty komponen"
                                class="w-20 min-h-[42px] rounded-xl border-slate-300 text-xs font-mono font-bold text-center bg-white"
                            />
                            <button
                                type="button"
                                @click="removeBundleComponentRow(idx)"
                                aria-label="Hapus komponen"
                                class="min-h-[42px] min-w-[42px] flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 cursor-pointer"
                            >
                                <Trash2 class="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="bundle-name" class="block text-xs font-bold text-slate-700 mb-1">
                                Nama Paket Katalog
                            </label>
                            <input
                                id="bundle-name"
                                v-model="bundleForm.name"
                                @input="handleBundleNameInput"
                                type="text"
                                required
                                maxlength="150"
                                placeholder="Contoh: 1 Box DVN + 1 Box Biolingzhi"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-semibold text-slate-900"
                            />
                            <p v-if="bundleForm.errors.name" class="text-xs text-rose-600 mt-1">{{ bundleForm.errors.name }}</p>
                        </div>

                        <div>
                            <label for="bundle-code" class="block text-xs font-bold text-slate-700 mb-1">
                                Kode Paket (Unik)
                            </label>
                            <input
                                id="bundle-code"
                                v-model="bundleForm.code"
                                @input="bundleCodeTouched = true"
                                type="text"
                                required
                                maxlength="50"
                                placeholder="1-BOX-DVN-1-BOX-BIOLINGZHI"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-xs font-mono font-bold text-slate-900 uppercase"
                            />
                            <p v-if="bundleForm.errors.code" class="text-xs text-rose-600 mt-1">{{ bundleForm.errors.code }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label for="bundle-selling" class="block text-xs font-bold text-slate-700 mb-1">
                                Harga Jual / Omset (Rp)
                            </label>
                            <input
                                id="bundle-selling"
                                v-model.number="bundleForm.selling_price"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                            />
                            <p v-if="bundleForm.errors.selling_price" class="text-xs text-rose-600 mt-1">{{ bundleForm.errors.selling_price }}</p>
                        </div>

                        <div>
                            <label for="bundle-jd-cogs" class="block text-xs font-bold text-slate-700 mb-1">
                                Tagihan JD / Adv (Rp)
                            </label>
                            <input
                                id="bundle-jd-cogs"
                                v-model.number="bundleForm.junior_dealer_cogs"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-indigo-700"
                            />
                            <p v-if="bundleForm.errors.junior_dealer_cogs" class="text-xs text-rose-600 mt-1">{{ bundleForm.errors.junior_dealer_cogs }}</p>
                        </div>

                        <div>
                            <label for="bundle-ed-cogs" class="block text-xs font-bold text-slate-700 mb-1">
                                Entry Dealer / Ketua (Rp)
                            </label>
                            <input
                                id="bundle-ed-cogs"
                                v-model.number="bundleForm.entry_dealer_cogs"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-amber-800"
                            />
                            <p v-if="bundleForm.errors.entry_dealer_cogs" class="text-xs text-rose-600 mt-1">{{ bundleForm.errors.entry_dealer_cogs }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div>
                            <label for="bundle-box" class="block text-xs font-bold text-slate-700 mb-1">Total Box</label>
                            <input
                                id="bundle-box"
                                v-model.number="bundleForm.total_box"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                            />
                        </div>
                        <div>
                            <label for="bundle-pv" class="block text-xs font-bold text-slate-700 mb-1">Point Value (PV)</label>
                            <input
                                id="bundle-pv"
                                v-model.number="bundleForm.pv"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-violet-700"
                            />
                        </div>
                        <div>
                            <label for="bundle-promo" class="block text-xs font-bold text-slate-700 mb-1">Biaya Promo Default</label>
                            <input
                                id="bundle-promo"
                                v-model.number="bundleForm.default_promo_cost"
                                type="number"
                                min="0"
                                step="1"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-800"
                            />
                        </div>
                        <div>
                            <label for="bundle-bonus" class="block text-xs font-bold text-slate-700 mb-1">Bonus Merch</label>
                            <select
                                id="bundle-bonus"
                                v-model="bundleForm.eligible_bonus_product_id"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-xs font-semibold text-slate-800"
                            >
                                <option value="">Tanpa Bonus</option>
                                <option v-for="m in merchandiseProducts" :key="m.id" :value="m.id">
                                    {{ m.name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Live Margin Preview -->
                    <div class="rounded-xl bg-emerald-50/70 border border-emerald-200 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-slate-700">Estimasi Margin Kotor:</span>
                        <div class="flex flex-wrap items-center gap-3 font-mono font-bold">
                            <span :class="bundleMarginJd >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                Adv/JD: {{ formatCurrency(bundleMarginJd) }}
                            </span>
                            <span :class="bundleMarginEd >= 0 ? 'text-emerald-800' : 'text-rose-700'">
                                Ketua: {{ formatCurrency(bundleMarginEd) }}
                            </span>
                        </div>
                    </div>

                    <label class="flex items-center gap-2.5 rounded-xl bg-slate-50 border border-slate-200 p-3 cursor-pointer">
                        <input
                            v-model="bundleForm.is_active"
                            type="checkbox"
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        />
                        <span class="text-xs font-bold text-slate-800">Aktifkan paket di seluruh dropdown Input Order &amp; Katalog</span>
                    </label>
                    <p v-if="bundleForm.errors.is_active" class="text-xs text-rose-600">{{ bundleForm.errors.is_active }}</p>

                    <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeBundleModal"
                            class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="bundleForm.processing"
                            class="min-h-[44px] sm:min-h-[38px] px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                        >
                            {{ bundleForm.processing ? 'Menyimpan...' : (editingBundle ? 'Simpan Perubahan Paket' : 'Tambah Paket ke Katalog') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Create / Edit Base SKU Product -->
        <div
            v-if="isProductModalOpen"
            role="dialog"
            aria-modal="true"
            aria-labelledby="product-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/50 backdrop-blur-xs overflow-y-auto"
            @click.self="closeProductModal"
        >
            <div class="w-full max-w-xl my-auto rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3 shrink-0">
                    <div>
                        <h2 id="product-modal-title" class="text-base font-extrabold text-slate-900">
                            {{ editingProduct ? `Ubah Produk Dasar: ${editingProduct.name}` : 'Tambah Produk Dasar (Base SKU)' }}
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Produk dasar digunakan sebagai penyusun paket bundling, perhitungan PV, dan stok gudang.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeProductModal"
                        aria-label="Tutup modal produk dasar"
                        class="min-h-[40px] min-w-[40px] flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitProductForm" class="p-5 space-y-4 overflow-y-auto">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="prod-name" class="block text-xs font-bold text-slate-700 mb-1">Nama Produk</label>
                            <input
                                id="prod-name"
                                v-model="productForm.name"
                                @input="handleProductNameInput"
                                type="text"
                                required
                                maxlength="150"
                                placeholder="Contoh: Biolingzhi Pro Botol"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-semibold text-slate-900"
                            />
                            <p v-if="productForm.errors.name" class="text-xs text-rose-600 mt-1">{{ productForm.errors.name }}</p>
                        </div>

                        <div>
                            <label for="prod-sku" class="block text-xs font-bold text-slate-700 mb-1">SKU Gudang (Unik)</label>
                            <input
                                id="prod-sku"
                                v-model="productForm.sku"
                                @input="productSkuTouched = true"
                                type="text"
                                required
                                maxlength="50"
                                placeholder="BLZ-PRO-BTL"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-xs font-mono font-bold text-slate-900 uppercase"
                            />
                            <p v-if="productForm.errors.sku" class="text-xs text-rose-600 mt-1">{{ productForm.errors.sku }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label for="prod-type" class="block text-xs font-bold text-slate-700 mb-1">Tipe Produk</label>
                            <select
                                id="prod-type"
                                v-model="productForm.type"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-xs font-bold text-slate-800"
                            >
                                <option value="main">Produk Utama (main)</option>
                                <option value="merchandise">Bonus / Merchandise</option>
                                <option value="packaging">Kemasan / Packaging</option>
                            </select>
                        </div>

                        <div>
                            <label for="prod-box" class="block text-xs font-bold text-slate-700 mb-1">Box Equivalent</label>
                            <input
                                id="prod-box"
                                v-model.number="productForm.box_equivalent"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                            />
                        </div>

                        <div>
                            <label for="prod-pv" class="block text-xs font-bold text-slate-700 mb-1">PV Satuan</label>
                            <input
                                id="prod-pv"
                                v-model.number="productForm.pv"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-violet-700"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label for="prod-selling" class="block text-xs font-bold text-slate-700 mb-1">Harga Jual Dasar</label>
                            <input
                                id="prod-selling"
                                v-model.number="productForm.base_selling_price"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                            />
                        </div>

                        <div>
                            <label for="prod-jd" class="block text-xs font-bold text-slate-700 mb-1">Tagihan JD / Adv</label>
                            <input
                                id="prod-jd"
                                v-model.number="productForm.junior_dealer_cogs"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-indigo-700"
                            />
                        </div>

                        <div>
                            <label for="prod-ed" class="block text-xs font-bold text-slate-700 mb-1">Entry Dealer / Ketua</label>
                            <input
                                id="prod-ed"
                                v-model.number="productForm.entry_dealer_cogs"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-amber-800"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3.5">
                        <div>
                            <label for="prod-stock" class="block text-xs font-bold text-slate-700 mb-1">Stok Gudang Saat Ini</label>
                            <input
                                id="prod-stock"
                                v-model.number="productForm.current_stock"
                                type="number"
                                min="0"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-900"
                            />
                        </div>

                        <div>
                            <label for="prod-min-stock" class="block text-xs font-bold text-slate-700 mb-1">Batas Alert Stok</label>
                            <input
                                id="prod-min-stock"
                                v-model.number="productForm.min_stock_alert"
                                type="number"
                                min="0"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-mono font-bold text-slate-800"
                            />
                        </div>
                    </div>

                    <label class="flex items-center gap-2.5 rounded-xl bg-slate-50 border border-slate-200 p-3 cursor-pointer">
                        <input
                            v-model="productForm.is_active"
                            type="checkbox"
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        />
                        <span class="text-xs font-bold text-slate-800">Aktifkan produk dasar ini</span>
                    </label>
                    <p v-if="productForm.errors.is_active" class="text-xs text-rose-600">{{ productForm.errors.is_active }}</p>

                    <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeProductModal"
                            class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="productForm.processing"
                            class="min-h-[44px] sm:min-h-[38px] px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                        >
                            {{ productForm.processing ? 'Menyimpan...' : (editingProduct ? 'Simpan Perubahan SKU' : 'Tambah Base SKU') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmModal
            :show="deleteTarget !== null"
            :title="deleteTarget?.kind === 'bundle' ? 'Hapus Paket Bundling?' : 'Hapus Produk Dasar?'"
            :message="deleteTarget
                ? (deleteTarget.kind === 'bundle'
                    ? `Paket ${deleteTarget.item.name} (${deleteTarget.item.code}) belum memiliki histori order dan akan dihapus permanen.`
                    : `Produk ${deleteTarget.item.name} (${deleteTarget.item.sku}) belum dipakai pada paket maupun order dan akan dihapus permanen.`)
                : ''"
            confirm-label="Ya, Hapus"
            tone="danger"
            :busy="deletingBusy"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </AuthenticatedLayout>
</template>

