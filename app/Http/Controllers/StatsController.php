<?php

namespace App\Http\Controllers;

use App\Progress\ProgressReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** Statistiques par caractère d'un utilisateur connecté (PLAN.md, D15). */
class StatsController extends Controller
{
    public function __construct(private readonly ProgressReader $reader) {}

    public function index(): Response|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('home')->with('error', __('Connecte-toi pour voir tes statistiques par caractère.'));
        }

        return response()->view('stats.index', ['stats' => $this->reader->overview(Auth::user())]);
    }
}
