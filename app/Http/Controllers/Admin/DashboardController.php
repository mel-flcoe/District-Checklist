<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use App\Services\Branding;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Branding $branding, AdminDashboardService $dashboard): View
    {
        return view('admin.dashboard', [
            'branding' => $branding,
            'tiles' => $dashboard->schoolTiles(),
            'grid' => $dashboard->statusGrid(),
        ]);
    }
}
