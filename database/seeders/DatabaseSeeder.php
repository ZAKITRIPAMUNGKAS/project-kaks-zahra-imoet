<?php

namespace Database\Seeders;

use App\Models\CategoryState;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (CategoryState::CATEGORIES as $cat) {
            CategoryState::firstOrCreate(['category' => $cat]);
        }
    }
}
