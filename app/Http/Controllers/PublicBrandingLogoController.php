<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\PathTraversalDetected;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicBrandingLogoController extends Controller
{
    /**
     * Serve uploaded public-disk files (branding + article images).
     *
     * Apache document root is public/, so files in storage/app/public are not
     * reachable until this route (or the optional public/storage symlink) can
     * read them. Email clients and the header load this URL without a session.
     */
    public function __invoke(string $path): StreamedResponse
    {
        $path = str_replace('\\', '/', $path);

        abort_unless(
            (
                Str::startsWith($path, 'branding/')
                || Str::startsWith($path, 'articles/')
            )
            && ! Str::contains($path, ['..', "\0"]),
            404,
        );

        $disk = Storage::disk('public');

        try {
            abort_unless($disk->fileExists($path), 404);

            $mime = $disk->mimeType($path);
            abort_unless(
                is_string($mime) && (
                    str_starts_with($mime, 'image/')
                    || in_array($mime, ['image/x-icon', 'image/vnd.microsoft.icon'], true)
                ),
                404,
            );

            return $disk->response($path, headers: [
                'Cache-Control' => 'public, max-age=3600',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (PathTraversalDetected) {
            abort(404);
        }
    }
}
