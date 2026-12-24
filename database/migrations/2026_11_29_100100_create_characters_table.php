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
            // Les collations « _ci » de MySQL et MariaDB ignorent accents et tailles : か = が, ぁ = あ.
            // Le caractère doit être comparé octet par octet pour l'unicité. La collation est posée dès la création :
            // TiDB ne garantit pas qu'on puisse changer celle d'une colonne déjà indexée. SQLite n'en a pas besoin.
            $character = $table->string('character', 8);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $character->charset('utf8mb4')->collation('utf8mb4_bin');
            }
            $table->json('readings'); // kana : {"romaji":[...]} ; kanji : {"on":[],"kun":[]}
            $table->json('meanings')->nullable(); // significations en français (kanji)
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['character_set_id', 'character']);
            $table->index(['character_set_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('characters');
    }
};
