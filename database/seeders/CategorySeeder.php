<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Romance', 'name_my' => 'အချစ်'],
            ['name' => 'CEO', 'name_my' => 'စီအီးအို'],
            ['name' => 'Revenge', 'name_my' => 'လက်စားချေ'],
            ['name' => 'Historical', 'name_my' => 'သမိုင်း'],
            ['name' => 'Family', 'name_my' => 'မိသားစု'],
            ['name' => 'Comedy', 'name_my' => 'ဟာသ'],
            ['name' => 'Fantasy', 'name_my' => 'စိတ်ကူးယဉ်'],
            ['name' => 'Rebirth', 'name_my' => 'ပြန်မွေး'],
            ['name' => 'Time Travel', 'name_my' => 'အချိန်ခရီး'],
            ['name' => 'Action', 'name_my' => 'အက်ရှင်'],
            ['name' => 'Mystery', 'name_my' => 'လျှို့ဝှက်ဆန်းကြယ်'],
            ['name' => 'Modern Drama', 'name_my' => 'ခေတ်ပေါ်ဒရာမာ'],
        ];

        foreach ($categories as $index => $category) {
            Category::query()->updateOrCreate(
                ['slug' => Str::slug($category['name'])],
                [
                    'name' => $category['name'],
                    'name_my' => $category['name_my'],
                    'display_order' => $index + 1,
                    'is_active' => true,
                ],
            );
        }
    }
}
