<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_checklists', function (Blueprint $table) {
            if (!Schema::hasColumn('order_checklists', 'crm_order_at')) {
                $table->dateTime('crm_order_at')->nullable()->after('delivered_in_app_at');
            }
            if (!Schema::hasColumn('order_checklists', 'crm_repeat_at')) {
                $table->dateTime('crm_repeat_at')->nullable()->after('crm_order_at');
            }
            if (!Schema::hasColumn('order_checklists', 'crm_fu_at')) {
                $table->dateTime('crm_fu_at')->nullable()->after('crm_repeat_at');
            }
            if (!Schema::hasColumn('order_checklists', 'crm_fu_db_at')) {
                $table->dateTime('crm_fu_db_at')->nullable()->after('crm_fu_at');
            }
        });

        // Backfill existing checklists based on each order's closing_type
        DB::statement("
            UPDATE order_checklists oc
            JOIN orders o ON o.id = oc.order_id
            SET
                oc.crm_order_at = CASE WHEN o.closing_type = 'O' THEN COALESCE(oc.crm_order_at, oc.resi_sent_at, o.created_at) ELSE oc.crm_order_at END,
                oc.crm_repeat_at = CASE WHEN o.closing_type IN ('R', 'R_DB') THEN COALESCE(oc.crm_repeat_at, oc.resi_sent_at, o.created_at) ELSE oc.crm_repeat_at END,
                oc.crm_fu_at = CASE WHEN o.closing_type = 'F' THEN COALESCE(oc.crm_fu_at, oc.resi_sent_at, o.created_at) ELSE oc.crm_fu_at END,
                oc.crm_fu_db_at = CASE WHEN o.closing_type IN ('F_DB', 'R_DB') THEN COALESCE(oc.crm_fu_db_at, oc.resi_sent_at, o.created_at) ELSE oc.crm_fu_db_at END
        ");
    }

    public function down(): void
    {
        Schema::table('order_checklists', function (Blueprint $table) {
            $dropCols = array_values(array_filter([
                Schema::hasColumn('order_checklists', 'crm_order_at') ? 'crm_order_at' : null,
                Schema::hasColumn('order_checklists', 'crm_repeat_at') ? 'crm_repeat_at' : null,
                Schema::hasColumn('order_checklists', 'crm_fu_at') ? 'crm_fu_at' : null,
                Schema::hasColumn('order_checklists', 'crm_fu_db_at') ? 'crm_fu_db_at' : null,
            ]));
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};

