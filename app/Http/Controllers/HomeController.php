<?php

namespace App\Http\Controllers;

use App\Services\Branding;
use App\Services\HomepageService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request, Branding $branding, HomepageService $homepage): View
    {
        if (! $request->user()) {
            return view('home', [
                'branding' => $branding,
            ]);
        }

        $payload = $homepage->forUser($request->user());

        return view('home-dashboard', [
            'branding' => $branding,
            ...$payload,
        ]);
    }
}
