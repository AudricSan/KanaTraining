<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportProgressRequest;
use App\Progress\ProgressImporter;
use Illuminate\Http\Response;

/** Import de la progression d'un invité après connexion (PLAN.md, D14). */
class ProgressImportController extends Controller
{
    /** 204 : appliqué ; 200 : cet `import_id` avait déjà été traité (aucun double comptage). */
    public function store(ImportProgressRequest $request, ProgressImporter $importer): Response
    {
        [$stats, $sessions] = $request->importData();

        $applied = $importer->import($request->user(), $request->string('import_id')->toString(), $stats, $sessions);

        return response()->noContent($applied ? 204 : 200);
    }
}
