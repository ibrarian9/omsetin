<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_user', function (Blueprint $table) {
            if (!Schema::hasColumn('team_user', 'is_junior_dealer')) {
                $table->boolean('is_junior_dealer')->default(false)->after('is_advertiser');
            }
        });

        // Tandai anggota Self CS contoh (Raka & Bagas) sebagai JD jika sudah ada di DB; Advertiser biasa tetap false.
        $jdEmails = ['raka.ads@example.com', 'bagas.ads@example.com'];
        $jdUserIds = DB::table('users')->whereIn('email', $jdEmails)->pluck('id')->all();

        if (!empty($jdUserIds)) {
            DB::table('team_user')
                ->whereIn('user_id', $jdUserIds)
                ->where('team_role', '!=', 'leader')
                ->update(['is_junior_dealer' => true]);
        }

        // Pastikan order milik non-JD yang belum sudah_tf kembali ke belum_sampai (hanya JD yang punya pencairan).
        $nonJdOrderIds = DB::table('orders')
            ->leftJoin('team_user', function ($join) {
                $join->on('orders.team_id', '=', 'team_user.team_id')
                    ->on('orders.advertiser_user_id', '=', 'team_user.user_id');
            })
            ->where('orders.jd_payout_status', 'siap_cair')
            ->where(function ($q) {
                $q->whereNull('team_user.id')
                    ->orWhere('team_user.is_junior_dealer', false)
                    ->orWhere('team_user.team_role', 'leader');
            })
            ->pluck('orders.id')
            ->all();

        if (!empty($nonJdOrderIds)) {
            DB::table('orders')
                ->whereIn('id', $nonJdOrderIds)
                ->update([
                    'jd_payout_status' => 'belum_sampai',
                    'jd_eligible_at' => null,
                    'jd_eligible_by_user_id' => null,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('team_user', function (Blueprint $table) {
            if (Schema::hasColumn('team_user', 'is_junior_dealer')) {
                $table->dropColumn('is_junior_dealer');
            }
        });
    }
};

