<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_set_id')->constrained()->cascadeOnDelete();
            $table->string('character', 8);
            $table->json('readings'); // kana : {"romaji":[...]} ; kanji : {"on":[],"kun":[]}
            $table->json('meanings')->nullable(); // significations en français (kanji)
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['character_set_id', 'character']);
            $table->index(['character_set_id', 'position']);
        });

        // Les collations « _ci » de MySQL ignorent accents et tailles : か = が, ぁ = あ.
        // Le caractère doit être comparé octet par octet pour l'unicité.
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::getConnection()->statement(
                'ALTER TABLE characters MODIFY `character` VARCHAR(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('characters');
    }
};
