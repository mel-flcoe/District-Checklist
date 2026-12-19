<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\User;
use App\Services\Tasks\UserAuthorization;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves which published articles a user may see by audience (all users or selected roles).
 */
class ArticleAudience
{
    public function __construct(private UserAuthorization $authorization) {}

    /**
     * @return Builder<Article>
     */
    public function visibleTo(User $user): Builder
    {
        if ($user->canViewDistrictAdmin()) {
            return Article::query()->published();
        }

        $roleIds = $this->authorization->capabilities($user)['role_ids'];

        return Article::query()
            ->published()
            ->where(function (Builder $query) use ($roleIds): void {
                $query->where('audience', Article::AUDIENCE_ALL);

                if ($roleIds !== []) {
                    $query->orWhere(function (Builder $roleQuery) use ($roleIds): void {
                        $roleQuery->where('audience', Article::AUDIENCE_ROLE)
                            ->whereHas(
                                'audienceRoles',
                                fn (Builder $roles) => $roles->whereIn('dc_role.id', $roleIds)
                            );
                    });
                }
            });
    }

    public function userCanView(User $user, Article $article): bool
    {
        if (! $article->is_published || $article->published_at === null || $article->published_at->isFuture()) {
            return false;
        }

        if ($user->canViewDistrictAdmin() || $article->isAudienceAll()) {
            return true;
        }

        $roleIds = $this->authorization->capabilities($user)['role_ids'];
        if ($roleIds === []) {
            return false;
        }

        $article->loadMissing('audienceRoles');

        return $article->audienceRoles
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->intersect($roleIds)
            ->isNotEmpty();
    }
}
