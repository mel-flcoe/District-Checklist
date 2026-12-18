<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Role;
use App\Services\Articles\ArticleService;
use App\Services\ArticleSettings;
use App\Services\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function index(Branding $branding): View
    {
        $articles = Article::query()
            ->with(['audienceRole', 'createdBy'])
            ->orderByDesc('id')
            ->get();

        return view('admin.articles.index', [
            'branding' => $branding,
            'articles' => $articles,
        ]);
    }

    public function create(Branding $branding, ArticleSettings $articleSettings): View
    {
        return view('admin.articles.form', [
            'branding' => $branding,
            'article' => new Article([
                'audience' => Article::AUDIENCE_ALL,
                'is_published' => false,
                'body_html' => '',
            ]),
            'roles' => Role::query()->where('is_active', true)->orderBy('name')->get(),
            'mode' => 'create',
            'defaultThumbnailUrl' => $articleSettings->defaultThumbnailUrl(),
        ]);
    }

    public function store(Request $request, ArticleService $articles): RedirectResponse
    {
        $validated = $this->validated($request);

        $article = $articles->create([
            'title' => $validated['title'],
            'body_html' => $validated['body_html'] ?? '',
            'audience' => $validated['audience'],
            'audience_role_id' => isset($validated['audience_role_id'])
                ? (int) $validated['audience_role_id']
                : null,
            'is_published' => $request->boolean('is_published') || $request->boolean('publish'),
            'thumbnail_path' => $validated['thumbnail_path'] ?? null,
            'clean_paste' => true,
        ], $request->user());

        if ($request->hasFile('thumbnail_upload')) {
            $stored = $request->file('thumbnail_upload')->store('articles/thumbnails', 'public');
            $article->update(['thumbnail_path' => 'storage/'.$stored]);
        }

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Article saved.');
    }

    public function edit(Branding $branding, Article $article, ArticleSettings $articleSettings): View
    {
        return view('admin.articles.form', [
            'branding' => $branding,
            'article' => $article,
            'roles' => Role::query()->where('is_active', true)->orderBy('name')->get(),
            'mode' => 'edit',
            'defaultThumbnailUrl' => $articleSettings->defaultThumbnailUrl(),
        ]);
    }

    public function update(Request $request, Article $article, ArticleService $articles): RedirectResponse
    {
        $validated = $this->validated($request);

        $thumbnailPath = $article->thumbnail_path;
        if ($request->boolean('clear_thumbnail')) {
            $thumbnailPath = null;
        }
        if ($request->hasFile('thumbnail_upload')) {
            $stored = $request->file('thumbnail_upload')->store('articles/thumbnails', 'public');
            $thumbnailPath = 'storage/'.$stored;
        }

        $articles->update($article, [
            'title' => $validated['title'],
            'body_html' => $validated['body_html'] ?? '',
            'audience' => $validated['audience'],
            'audience_role_id' => isset($validated['audience_role_id'])
                ? (int) $validated['audience_role_id']
                : null,
            'is_published' => $request->boolean('is_published') || $request->boolean('publish'),
            'thumbnail_path' => $thumbnailPath,
            'clean_paste' => true,
        ], $request->user());

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Article updated.');
    }

    public function destroy(Article $article, ArticleService $articles): RedirectResponse
    {
        $articles->delete($article);

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Article deleted.');
    }

    /**
     * @return array{title: string, body_html: ?string, audience: string, audience_role_id: ?int, thumbnail_path?: ?string}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body_html' => ['nullable', 'string', 'max:500000'],
            'audience' => ['required', Rule::in([Article::AUDIENCE_ALL, Article::AUDIENCE_ROLE])],
            'audience_role_id' => [
                Rule::requiredIf($request->input('audience') === Article::AUDIENCE_ROLE),
                'nullable',
                'integer',
                'exists:dc_role,id',
            ],
            'thumbnail_upload' => ['nullable', 'file', 'image', 'max:5120'],
            'is_published' => ['sometimes', 'boolean'],
            'clear_thumbnail' => ['sometimes', 'boolean'],
        ]);

        return $validated;
    }
}
