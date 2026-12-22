<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use App\Services\Branding;
use App\Support\DistrictAccessSummary;
use App\Support\ManagedSchoolFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Branding $branding, AdminDashboardService $dashboard, DistrictAccessSummary $access): View|RedirectResponse
    {
        if ($request->filled('layout')) {
            $layout = (string) $request->query('layout');
            if (in_array($layout, ['tiles', 'rows'], true)) {
                $request->session()->put('dashboard_layout', $layout);
            }

            return redirect()->route('admin.dashboard', $request->except('layout'));
        }

        $managedOnly = ManagedSchoolFilter::fromRequest($request, $request->user());
        $layout = $this->layoutFromSession($request);

        return view('admin.dashboard', [
            'branding' => $branding,
            'tiles' => $dashboard->schoolTiles(null, $request->user(), $managedOnly),
            'grid' => $dashboard->statusGrid(null, $request->user(), $managedOnly),
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $request->user()?->managesSchools() ?? false,
            'dashboardLayout' => $layout,
            'accessSummary' => $access->for($request->user()),
        ]);
    }

    private function layoutFromSession(Request $request): string
    {
        $layout = (string) $request->session()->get('dashboard_layout', 'tiles');

        return in_array($layout, ['tiles', 'rows'], true) ? $layout : 'tiles';
    }
}
