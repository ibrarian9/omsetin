<?php

use App\Actions\Orders\RecalculateAdvertiserJdCogsAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('orders')
            || ! Schema::hasTable('team_user')
            || ! Schema::hasTable('product_bundles')
        ) {
            return;
        }

        app(RecalculateAdvertiserJdCogsAction::class)->execute();
    }

    public function down(): void
    {
        // Penyesuaian tarif historis ke Tagihan JD tidak dibalik otomatis
        // agar histori pencairan dan snapshot harian tetap konsisten.
    }
};

