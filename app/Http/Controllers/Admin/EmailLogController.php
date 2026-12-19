<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\ActivityLogQuery;
use App\Services\Branding;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmailLogController extends Controller
{
    public function index(Request $request, Branding $branding, ActivityLogQuery $logs): View
    {
        $filters = $logs->emailFilters($request);

        return view('admin.email-log.index', [
            'branding' => $branding,
            'filters' => $filters,
            'users' => $logs->usersForSelect(),
            'logs' => $logs->emailLogs($filters)->get(),
            'query' => $logs,
        ]);
    }

    public function export(Request $request, ActivityLogQuery $logs): StreamedResponse
    {
        $filters = $logs->emailFilters($request);
        $csv = $logs->emailCsv($filters);
        $filename = 'district-checklist-email-log.csv';

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
