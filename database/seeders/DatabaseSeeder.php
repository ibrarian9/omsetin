<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            MasterDataSeeder::class,
            UserAndTeamSeeder::class,
            RealNovember2026Seeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(IlhamAccountSeeder::class);
        }
    }
}
