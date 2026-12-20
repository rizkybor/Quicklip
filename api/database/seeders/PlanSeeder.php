<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/** PRD § Pricing & credit system. */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['code' => 'free', 'name' => 'Free', 'price_idr' => 0, 'monthly_credits' => 30, 'max_video_minutes' => 30, 'max_channels' => 0, 'sort' => 1,
                'features' => ['watermark' => true, 'max_height' => 720, 'publish' => false, 'schedule' => false, 'brand_kit' => false, 'prompt_clipping' => false]],
            ['code' => 'creator', 'name' => 'Creator', 'price_idr' => 99000, 'monthly_credits' => 200, 'max_video_minutes' => 120, 'max_channels' => 1, 'sort' => 2,
                'features' => ['watermark' => false, 'max_height' => 1920, 'publish' => true, 'schedule' => false, 'brand_kit' => true, 'prompt_clipping' => false]],
            ['code' => 'pro', 'name' => 'Pro', 'price_idr' => 249000, 'monthly_credits' => 600, 'max_video_minutes' => 180, 'max_channels' => 3, 'sort' => 3,
                'features' => ['watermark' => false, 'max_height' => 1920, 'publish' => true, 'schedule' => true, 'brand_kit' => true, 'prompt_clipping' => true, 'batch' => true]],
            ['code' => 'agency', 'name' => 'Agency', 'price_idr' => 749000, 'monthly_credits' => 2000, 'max_video_minutes' => 180, 'max_channels' => 100, 'sort' => 4,
                'features' => ['watermark' => false, 'max_height' => 1920, 'publish' => true, 'schedule' => true, 'brand_kit' => true, 'prompt_clipping' => true, 'batch' => true, 'members' => true, 'priority_queue' => true]],
        ];

        foreach ($plans as $p) {
            Plan::updateOrCreate(['code' => $p['code']], $p);
        }
    }
}
