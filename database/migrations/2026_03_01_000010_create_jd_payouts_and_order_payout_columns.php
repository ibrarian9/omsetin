<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jd_payout_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_code', 40)->unique();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('advertiser_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->decimal('gross_profit_amount', 15, 2)->default(0.00);
            $table->decimal('ad_spend_reference', 15, 2)->default(0.00);
            $table->decimal('requested_amount', 15, 2)->default(0.00);
            $table->string('bank_info', 255)->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['requested', 'ready_to_payout', 'transferred', 'rejected'])->default('requested')->index();
            $table->foreignId('approved_ready_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_ready_at')->nullable();
            $table->foreignId('transferred_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('transferred_at')->nullable();
            $table->string('transfer_reference', 120)->nullable();
            $table->timestamps();

            $table->index(['team_id', 'advertiser_user_id', 'status'], 'jd_payout_team_adv_status_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->enum('jd_payout_status', ['belum_sampai', 'siap_cair', 'diminta_cair', 'sudah_tf'])
                ->default('belum_sampai')
                ->after('verified_by_accounting_at')
                ->index();
            $table->foreignId('jd_payout_request_id')
                ->nullable()
                ->after('jd_payout_status')
                ->constrained('jd_payout_requests')
                ->nullOnDelete();
            $table->dateTime('jd_eligible_at')->nullable()->after('jd_payout_request_id');
            $table->foreignId('jd_eligible_by_user_id')->nullable()->after('jd_eligible_at')->constrained('users')->nullOnDelete();
            $table->dateTime('jd_transferred_at')->nullable()->after('jd_eligible_by_user_id');
            $table->foreignId('jd_transferred_by_user_id')->nullable()->after('jd_transferred_at')->constrained('users')->nullOnDelete();
            $table->string('jd_transfer_reference', 120)->nullable()->after('jd_transferred_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('jd_transferred_by_user_id');
            $table->dropConstrainedForeignId('jd_eligible_by_user_id');
            $table->dropConstrainedForeignId('jd_payout_request_id');
            $table->dropColumn([
                'jd_payout_status',
                'jd_eligible_at',
                'jd_transferred_at',
                'jd_transfer_reference',
            ]);
        });

        Schema::dropIfExists('jd_payout_requests');
    }
};

