<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Branding;
use App\Support\DistrictAccessSummary;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HelpController extends Controller
{
    public function index(Request $request, Branding $branding): View
    {
        $user = $request->user();

        return view('help.index', [
            'branding' => $branding,
            'primaryGuide' => $this->primaryGuide($user),
            'managesSchools' => $user?->managesSchools() ?? false,
        ]);
    }

    public function schoolStaff(Branding $branding): View
    {
        return view('help.school-staff', [
            'branding' => $branding,
        ]);
    }

    public function schoolManagers(Branding $branding): View
    {
        return view('help.school-managers', [
            'branding' => $branding,
        ]);
    }

    public function district(Request $request, Branding $branding, DistrictAccessSummary $access): View
    {
        $user = $request->user();

        return view('help.district', [
            'branding' => $branding,
            'accessSummary' => $user?->canViewDistrictAdmin()
                ? $access->for($user)
                : null,
        ]);
    }

    private function primaryGuide(?User $user): string
    {
        if ($user?->canViewDistrictAdmin()) {
            return 'district';
        }

        return 'school-staff';
    }
}
