<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jeux de caractères de la session (clés triées) : permet à la carte « Reprendre » de relancer la même configuration.
        // Nul pour les sessions importées d'un invité, qui ne les mémorisent pas.
        Schema::table('sessions_exercice', function (Blueprint $table) {
            $table->json('set_keys')->nullable()->after('mode');
        });
    }

    public function down(): void
    {
        Schema::table('sessions_exercice', function (Blueprint $table) {
            $table->dropColumn('set_keys');
        });
    }
};
