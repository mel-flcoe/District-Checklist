<?php

namespace App\Http\Controllers;

use App\Services\Branding;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Branding $branding): View
    {
        return view('home', [
            'branding' => $branding,
        ]);
    }
}
