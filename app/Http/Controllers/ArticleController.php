<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\Articles\ArticleAudience;
use App\Services\Articles\ArticleService;
use App\Services\ArticleSettings;
use App\Services\Branding;
use App\Support\HtmlWordTeaser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function index(Request $request, Branding $branding, ArticleService $articles): View
    {
        $user = $request->user();
        $rows = $articles->listForUser($user)
            ->map(fn (Article $article) => $articles->serializeForList($article, $user))
            ->all();

        return view('articles.index', [
            'branding' => $branding,
            'articles' => $rows,
            'unreadCount' => $articles->unreadCount($user),
        ]);
    }

    public function show(
        Request $request,
        Branding $branding,
        Article $article,
        ArticleAudience $audience,
        ArticleService $articles,
        ArticleSettings $settings,
    ): View {
        abort_unless($audience->userCanView($request->user(), $article), 404);

        $article->loadMissing('audienceRole');
        $articles->markRead($article, $request->user());

        return view('articles.show', [
            'branding' => $branding,
            'article' => $article,
            'teaser' => HtmlWordTeaser::fromHtml($article->body_html),
            'thumbnailUrl' => $settings->resolveThumbnailUrl($article->thumbnail_path),
            'audienceLabel' => $article->isAudienceAll()
                ? 'All users'
                : ($article->audienceRole?->name ?? 'Role'),
        ]);
    }

    public function markUnread(Request $request, Article $article, ArticleAudience $audience, ArticleService $articles): RedirectResponse
    {
        abort_unless($audience->userCanView($request->user(), $article), 404);

        $articles->markUnread($article, $request->user());

        // Never return to the show page — viewing would immediately mark it read again.
        return redirect()
            ->route('articles.index')
            ->with('status', 'Article marked unread.');
    }

    public function markRead(Request $request, Article $article, ArticleAudience $audience, ArticleService $articles): RedirectResponse
    {
        abort_unless($audience->userCanView($request->user(), $article), 404);

        $articles->markRead($article, $request->user());

        return redirect()
            ->back(fallback: route('home'))
            ->with('status', 'Article marked read.');
    }
}
