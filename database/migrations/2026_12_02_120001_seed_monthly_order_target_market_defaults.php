<?php

use Database\Seeders\MonthlyOrderTargetDefaultsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Seeds LKR (lk) monthly order-target defaults into settings.
 * Other markets remain unconfigured until explicitly set in Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new MonthlyOrderTargetDefaultsSeeder())->run();
    }

    public function down(): void
    {
        // Settings rows are retained; clearing them would erase admin customisation.
    }
};
