<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\Admin\AdminDashboardService;
use App\Services\Branding;
use Illuminate\View\View;

class SchoolReportController extends Controller
{
    public function __invoke(
        School $school,
        Branding $branding,
        AdminDashboardService $dashboard,
    ): View {
        return view('admin.reports.school-print', [
            'branding' => $branding,
            'school' => $school,
            'tasks' => $dashboard->schoolPrintReport($school),
            'generatedAt' => now('America/New_York'),
        ]);
    }
}
