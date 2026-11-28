<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Jeu de données kana + kanji (validé puis importé, idempotent).
        Artisan::call('characters:import');

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['email' => 'test@example.com'])->getAttributes(),
        );
    }
}
