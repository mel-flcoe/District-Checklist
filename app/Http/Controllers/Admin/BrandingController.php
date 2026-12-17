<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BrandingController extends Controller
{
    public function edit(Branding $branding): View
    {
        return view('admin.branding.edit', [
            'branding' => $branding,
            'logoPath' => $branding->logoPath(),
            'logoUrl' => $branding->logoUrl(),
            'faviconPath' => $branding->faviconPath(),
            'faviconUrl' => $branding->faviconUrl(),
        ]);
    }

    public function update(Request $request, Branding $branding): RedirectResponse
    {
        $validated = $request->validate([
            'logo_path' => ['nullable', 'string', 'max:500'],
            'logo_upload' => ['nullable', 'file', 'image', 'max:2048'],
            'favicon_path' => ['nullable', 'string', 'max:500'],
            'favicon_upload' => [
                'nullable',
                'file',
                'max:1024',
                'mimetypes:image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon,image/vnd.microsoft.icon',
            ],
        ]);

        if ($request->hasFile('logo_upload')) {
            $stored = $request->file('logo_upload')->store('branding', 'public');
            // logoUrl() is /storage/{path}. PublicBrandingLogoController serves that
            // URL from storage/app/public when public/storage is not linked.
            Setting::setValue('logo_path', 'storage/'.$stored);
        } elseif (array_key_exists('logo_path', $validated) && filled($validated['logo_path'])) {
            Setting::setValue('logo_path', $branding->normalizeStoredPath($validated['logo_path']));
        }

        if ($request->hasFile('favicon_upload')) {
            $stored = $request->file('favicon_upload')->store('branding', 'public');
            Setting::setValue('favicon_path', 'storage/'.$stored);
        } elseif (array_key_exists('favicon_path', $validated) && filled($validated['favicon_path'])) {
            Setting::setValue('favicon_path', $branding->normalizeStoredPath($validated['favicon_path']));
        }

        return redirect()
            ->route('admin.branding.edit')
            ->with('status', 'Branding updated. Logo URL: '.$branding->logoUrl().' Favicon URL: '.$branding->faviconUrl());
    }
}
