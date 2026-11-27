<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Tanpa alur "Minta Cair", seluruh order JD yang berstatus diminta_cair langsung kembali ke siap_cair (jika terkirim) atau belum_sampai.
        DB::table('orders')
            ->where('jd_payout_status', 'diminta_cair')
            ->where('shipping_status', 'terkirim')
            ->where('cogs_tier', 'junior_dealer')
            ->update([
                'jd_payout_status' => 'siap_cair',
                'jd_payout_request_id' => null,
            ]);

        DB::table('orders')
            ->where('jd_payout_status', 'diminta_cair')
            ->update([
                'jd_payout_status' => 'belum_sampai',
                'jd_payout_request_id' => null,
            ]);

        DB::table('jd_payout_requests')
            ->where('status', '!=', 'transferred')
            ->delete();
    }

    public function down(): void
    {
        // Data migration; no destructive rollback required.
    }
};

