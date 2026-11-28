<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_sets', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('label');
            $table->string('kind', 10); // kana | kanji
            $table->string('script', 10)->nullable(); // hiragana | katakana (kana uniquement)
            $table->unsignedTinyInteger('jlpt_level')->nullable(); // 5, 4, 3 (kanji uniquement)
            $table->unsignedSmallInteger('position');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_sets');
    }
};
