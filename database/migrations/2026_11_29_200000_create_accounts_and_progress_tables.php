<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un compte créé par un fournisseur OAuth peut n'avoir ni e-mail (Twitch) ni mot de passe.
        // L'unicité de l'e-mail est conservée (plusieurs valeurs nulles restent permises).
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
        });

        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('provider_id');
            $table->timestamps();

            $table->unique(['provider', 'provider_id']);
        });

        Schema::create('character_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('successes')->default(0);
            $table->timestamp('last_answered_at')->nullable();
            $table->boolean('last_correct')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'character_id']);
        });

        Schema::create('sessions_exercice', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mode');
            $table->unsignedSmallInteger('size')->nullable(); // nul : session libre
            $table->timestamp('started_at');
            $table->timestamp('ended_at');
            $table->unsignedInteger('answered');
            $table->unsignedInteger('correct');
            $table->string('source'); // 'live' (écrit par le serveur) ou 'import' (progression invité)
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('progress_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('import_id');
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'import_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_imports');
        Schema::dropIfExists('sessions_exercice');
        Schema::dropIfExists('character_stats');
        Schema::dropIfExists('social_accounts');

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
