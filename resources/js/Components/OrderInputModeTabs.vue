<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ClipboardPaste, Layers, Plus, FileSpreadsheet } from 'lucide-vue-next';

const tabs = [
    {
        key: 'ai',
        label: 'Paste Chat WA',
        hint: 'Otomatis & AI',
        href: route('orders.ai-import'),
        active: () => route().current('orders.ai-import*'),
        icon: ClipboardPaste,
    },
    {
        key: 'excel',
        label: 'Upload Excel (.xlsx)',
        hint: 'Order + Iklan + Produk',
        href: route('orders.excel-import'),
        active: () => route().current('orders.excel-import*'),
        icon: FileSpreadsheet,
    },
    {
        key: 'batch',
        label: 'Tabel Banyak',
        hint: 'Multi-baris',
        href: route('orders.batch-create'),
        active: () => route().current('orders.batch-create'),
        icon: Layers,
    },
    {
        key: 'single',
        label: 'Form Satuan',
        hint: '1 Order',
        href: route('orders.create'),
        active: () => route().current('orders.create'),
        icon: Plus,
    },
];
</script>

<template>
    <div class="grid grid-cols-2 sm:inline-flex items-center gap-1 rounded-xl bg-slate-100 p-1 border border-slate-200 w-full sm:w-auto">
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            class="min-h-[42px] sm:min-h-0 inline-flex items-center justify-center sm:justify-start gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
            :class="tab.active()
                ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80'
                : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'"
        >
            <component :is="tab.icon" class="w-3.5 h-3.5 shrink-0" />
            <span class="truncate">{{ tab.label }}</span>
        </Link>
    </div>
</template>

