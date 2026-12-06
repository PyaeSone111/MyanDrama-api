<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'key' => 'subscription.contact_button_label',
                'group' => 'subscription',
                'value' => ['en' => 'Contact Admin', 'my' => 'အက်ဒမင်ကို ဆက်သွယ်ရန်'],
                'description' => 'Label for the user-facing subscription contact button',
            ],
            [
                'key' => 'subscription.contact_url',
                'group' => 'subscription',
                'value' => ['url' => 'https://t.me/MyanDramaSupportTeamBot'],
                'description' => 'Contact destination for subscription requests',
            ],
            [
                'key' => 'playback.completion_threshold',
                'group' => 'playback',
                'value' => ['percent' => 90],
                'description' => 'Percentage at which an episode is marked completed',
            ],
            [
                'key' => 'analytics.qualified_view_seconds',
                'group' => 'analytics',
                'value' => ['seconds' => 10],
                'description' => 'Minimum watched seconds for a qualified view',
            ],
            [
                'key' => 'analytics.retention_days',
                'group' => 'analytics',
                'value' => ['days' => 90],
                'description' => 'Days to retain raw view events and daily aggregates',
            ],
        ];

        foreach ($settings as $setting) {
            SystemSetting::query()->updateOrCreate(
                ['key' => $setting['key']],
                $setting,
            );
        }
    }
}
