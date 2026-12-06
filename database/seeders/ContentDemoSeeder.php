<?php

namespace Database\Seeders;

use App\Enums\EpisodeAccessType;
use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Category;
use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use Illuminate\Database\Seeder;

class ContentDemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@myandrama.local')->first()
            ?? User::query()->role('admin')->first();

        $romance = Category::query()->where('slug', 'romance')->first();
        $ceo = Category::query()->where('slug', 'ceo')->first();

        $series = Series::query()->updateOrCreate(
            ['slug' => 'broken-crown-ceo'],
            [
                'title' => 'Broken Crown CEO',
                'title_my' => 'ကျိုးပဲ့သော သရဖူ စီအီးအို',
                'original_title' => 'Broken Crown CEO',
                'short_description' => 'A revenge romance short drama.',
                'description' => 'Demo series for MyanDrama development and QA.',
                'original_language' => 'my',
                'subtitle_languages' => ['my', 'en'],
                'country' => 'Myanmar',
                'release_year' => 2026,
                'expected_total_episodes' => 10,
                'free_episode_count' => 3,
                'publication_status' => PublicationStatus::Published,
                'release_status' => ReleaseStatus::Ongoing,
                'is_featured' => true,
                'is_recommended' => true,
                'display_order' => 1,
                'published_at' => now(),
                'created_by' => $admin?->id,
                'updated_by' => $admin?->id,
            ],
        );

        $series->categories()->sync(array_filter([$romance?->id, $ceo?->id]));

        for ($number = 1; $number <= 10; $number++) {
            Episode::query()->updateOrCreate(
                [
                    'series_id' => $series->id,
                    'episode_number' => $number,
                ],
                [
                    'title' => 'Episode '.$number,
                    'description' => 'Demo episode '.$number,
                    'duration_seconds' => 120 + ($number * 5),
                    'access_type' => EpisodeAccessType::Inherit,
                    'video_processing_status' => VideoProcessingStatus::Ready,
                    'bunny_video_id' => 'demo-video-'.$number,
                    'bunny_library_id' => 'demo-library',
                    'publication_status' => PublicationStatus::Published,
                    'release_date' => now()->subDays(10 - $number),
                    'display_order' => $number,
                    'created_by' => $admin?->id,
                    'updated_by' => $admin?->id,
                ],
            );
        }
    }
}
