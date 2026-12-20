<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Role;
use App\Services\Articles\ArticleService;
use App\Services\ArticleSettings;
use App\Services\Branding;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function index(Branding $branding): View
    {
        $articles = Article::query()
            ->with(['audienceRoles', 'createdBy'])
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
            'roles' => $this->rolesForForm(),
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
            'audience_role_ids' => $this->audienceRoleIds($validated),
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
        $article->load('audienceRoles');

        return view('admin.articles.form', [
            'branding' => $branding,
            'article' => $article,
            'roles' => $this->rolesForForm($article),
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
            'audience_role_ids' => $this->audienceRoleIds($validated),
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
     * @return array{title: string, body_html: ?string, audience: string, audience_role_ids?: list<int|string>, thumbnail_path?: ?string}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body_html' => ['nullable', 'string', 'max:500000'],
            'audience' => ['required', Rule::in([Article::AUDIENCE_ALL, Article::AUDIENCE_ROLE])],
            'audience_role_ids' => [
                Rule::requiredIf($request->input('audience') === Article::AUDIENCE_ROLE),
                'nullable',
                'array',
                Rule::when(
                    $request->input('audience') === Article::AUDIENCE_ROLE,
                    ['min:1'],
                ),
            ],
            'audience_role_ids.*' => ['integer', 'exists:dc_role,id'],
            'thumbnail_upload' => ['nullable', 'file', 'image', 'max:5120'],
            'is_published' => ['sometimes', 'boolean'],
            'clear_thumbnail' => ['sometimes', 'boolean'],
        ], [
            'audience_role_ids.required' => 'Select at least one role.',
            'audience_role_ids.min' => 'Select at least one role.',
            'audience_role_ids.array' => 'Select at least one role.',
        ]);

        return $validated;
    }

    /**
     * @param  array{audience: string, audience_role_ids?: list<int|string>}  $validated
     * @return list<int>
     */
    private function audienceRoleIds(array $validated): array
    {
        if ($validated['audience'] !== Article::AUDIENCE_ROLE) {
            return [];
        }

        return array_values(array_unique(array_map(
            'intval',
            $validated['audience_role_ids'] ?? []
        )));
    }

    /**
     * @return Collection<int, Role>
     */
    private function rolesForForm(?Article $article = null): Collection
    {
        $selectedIds = $article?->audienceRoles->pluck('id')->all() ?? [];

        return Role::query()
            ->where(function ($query) use ($selectedIds): void {
                $query->where('is_active', true);
                if ($selectedIds !== []) {
                    $query->orWhereIn('id', $selectedIds);
                }
            })
            ->orderBy('name')
            ->get();
    }
}
