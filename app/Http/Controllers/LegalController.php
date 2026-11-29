<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/** Page des mentions légales ; les informations viennent de config/legal.php (.env). */
class LegalController extends Controller
{
    public function index(): View
    {
        return view('legal.index', ['legal' => config('legal')]);
    }
}
