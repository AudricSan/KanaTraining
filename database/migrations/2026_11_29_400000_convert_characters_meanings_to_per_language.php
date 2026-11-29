<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Les significations passent d'une liste (français) à un objet `{"fr": [...], "en": [...]}`. */
    public function up(): void
    {
        DB::table('characters')->whereNotNull('meanings')->orderBy('id')->each(function ($row) {
            $value = json_decode($row->meanings, true);
            if (is_array($value) && $value !== [] && array_is_list($value)) {
                DB::table('characters')->where('id', $row->id)->update([
                    'meanings' => json_encode(['fr' => $value], JSON_UNESCAPED_UNICODE),
                ]);
            }
        });
    }

    /** Retour à la liste française (les autres langues sont perdues). */
    public function down(): void
    {
        DB::table('characters')->whereNotNull('meanings')->orderBy('id')->each(function ($row) {
            $value = json_decode($row->meanings, true);
            if (is_array($value) && ! array_is_list($value)) {
                DB::table('characters')->where('id', $row->id)->update([
                    'meanings' => json_encode(array_values($value['fr'] ?? []), JSON_UNESCAPED_UNICODE),
                ]);
            }
        });
    }
};
