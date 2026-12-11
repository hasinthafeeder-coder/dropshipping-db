<?php

namespace Database\Seeders;

use Feeder\Core\Services\MonthlyOrderTarget\ResellerMonthlyOrderTargetSettingsService;
use Illuminate\Database\Seeder;

class MonthlyOrderTargetDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        app(ResellerMonthlyOrderTargetSettingsService::class)->seedApprovedDefaults();
    }
};
