<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Upload-only body images for the article HTML editor (5 MB max, no count cap).
 */
class ArticleImageController extends Controller
{
    public const MAX_KILOBYTES = 5120;

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->canEditDistrictAdmin(), 403);

        $request->validate([
            'file' => ['required', 'file', 'image', 'max:'.self::MAX_KILOBYTES],
        ]);

        $stored = $request->file('file')->store('articles/body', 'public');
        $path = 'storage/'.$stored;
        $url = url('/storage/'.Str::after($path, 'storage/'));
        if (Str::startsWith($url, 'http://')) {
            $url = 'https://'.Str::after($url, 'http://');
        }

        return response()->json([
            'location' => $url,
            'path' => $path,
        ]);
    }
}
