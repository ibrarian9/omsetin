<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')
            ->where('shipping_status', 'terkirim')
            ->where('cogs_tier', 'junior_dealer')
            ->whereNotNull('advertiser_user_id')
            ->where('jd_payout_status', 'belum_sampai')
            ->update([
                'jd_payout_status' => 'siap_cair',
                'jd_eligible_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Non-destructive backfill
    }
};

