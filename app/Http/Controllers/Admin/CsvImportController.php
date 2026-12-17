<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\CsvImportService;
use App\Services\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvImportController extends Controller
{
    public function index(Branding $branding, CsvImportService $imports): View
    {
        return view('admin.import.index', [
            'branding' => $branding,
            'catalog' => $imports->catalog(),
            'result' => session('import_result'),
        ]);
    }

    public function store(Request $request, CsvImportService $imports): RedirectResponse
    {
        $validated = $request->validate([
            'kind' => ['required', 'in:schools,users,tasks,assignments'],
            'csv_file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
        ]);

        $result = $imports->import(
            $validated['kind'],
            $request->file('csv_file'),
            $request->user(),
        );

        $label = $imports->catalog()[$validated['kind']]['label'];
        $status = sprintf(
            'Imported %s: %d created, %d updated, %d skipped.',
            strtolower($label),
            $result['created'],
            $result['updated'],
            $result['skipped'],
        );

        return redirect()
            ->route('admin.import.index')
            ->with('status', $status)
            ->with('import_result', $result);
    }

    public function template(string $kind, CsvImportService $imports): StreamedResponse
    {
        abort_unless(in_array($kind, $imports->kinds(), true), 404);

        $filename = "district-checklist-{$kind}.csv";
        $csv = $imports->templateCsv($kind);

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
