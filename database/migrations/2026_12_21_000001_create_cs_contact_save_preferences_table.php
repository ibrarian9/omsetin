<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cs_contact_save_preferences')) {
            Schema::create('cs_contact_save_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->constrained()->cascadeOnDelete();
                $table->foreignId('cs_user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->boolean('auto_sync_enabled')->default(false);
                $table->unsignedSmallInteger('auto_sync_interval_minutes')->default(1440);
                $table->boolean('only_promo_leads')->default(true);
                $table->boolean('reset_per_day')->default(true);
                $table->string('name_prefix', 16)->default('A');
                $table->string('name_template', 100)->default('{PREFIX}{NO}-{D}{MMM}{YY}');
                $table->unsignedInteger('start_counter')->default(1);
                $table->json('ignore_phones_json')->nullable();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['team_id', 'cs_user_id'], 'cs_contact_save_prefs_team_cs_idx');
            });
        }

        // Backfill preferences from existing connected Google Contacts accounts (idempotent)
        if (Schema::hasTable('cs_google_contact_accounts')) {
            $hasTemplateCol = Schema::hasColumn('cs_google_contact_accounts', 'name_template');
            $columns = [
                'team_id',
                'cs_user_id',
                'connected_by_user_id',
                'auto_sync_enabled',
                'auto_sync_interval_minutes',
                'only_promo_leads',
                'reset_per_day',
                'name_prefix',
                'start_counter',
                'ignore_phones_json',
                'created_at',
                'updated_at',
            ];
            if ($hasTemplateCol) {
                $columns[] = 'name_template';
            }

            $existingAccounts = DB::table('cs_google_contact_accounts')->get($columns);
            foreach ($existingAccounts as $acct) {
                $now = now();
                DB::table('cs_contact_save_preferences')->insertOrIgnore([
                    'team_id' => $acct->team_id,
                    'cs_user_id' => $acct->cs_user_id,
                    'auto_sync_enabled' => (bool) $acct->auto_sync_enabled,
                    'auto_sync_interval_minutes' => (int) ($acct->auto_sync_interval_minutes ?: 1440),
                    'only_promo_leads' => (bool) $acct->only_promo_leads,
                    'reset_per_day' => (bool) $acct->reset_per_day,
                    'name_prefix' => $acct->name_prefix ?: 'A',
                    'name_template' => ($hasTemplateCol && ! empty($acct->name_template))
                        ? $acct->name_template
                        : '{PREFIX}{NO}-{D}{MMM}{YY}',
                    'start_counter' => max(1, (int) ($acct->start_counter ?: 1)),
                    'ignore_phones_json' => $acct->ignore_phones_json,
                    'updated_by_user_id' => $acct->connected_by_user_id,
                    'created_at' => $acct->created_at ?? $now,
                    'updated_at' => $acct->updated_at ?? $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_contact_save_preferences');
    }
};

