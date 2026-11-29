<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('locales')))],
        ]);

        if ($request->user()) {
            $request->user()->update(['locale' => $data['locale']]);
        }

        return back()->withCookie(Cookie::make('locale', $data['locale'], 60 * 24 * 365));
    }
}
