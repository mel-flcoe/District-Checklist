<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use App\Services\Branding;
use App\Support\ManagedSchoolFilter;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Branding $branding, AdminDashboardService $dashboard): View
    {
        $managedOnly = ManagedSchoolFilter::fromRequest($request, $request->user());

        return view('admin.dashboard', [
            'branding' => $branding,
            'tiles' => $dashboard->schoolTiles(null, $request->user(), $managedOnly),
            'grid' => $dashboard->statusGrid(null, $request->user(), $managedOnly),
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $request->user()?->managesSchools() ?? false,
        ]);
    }
}
