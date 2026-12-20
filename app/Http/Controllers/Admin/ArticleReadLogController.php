<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\User;
use App\Services\Admin\ActivityLogQuery;
use App\Services\Articles\ArticleReadHistory;
use App\Services\Branding;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArticleReadLogController extends Controller
{
    public function index(
        Request $request,
        Branding $branding,
        ActivityLogQuery $logs,
        ArticleReadHistory $history,
    ): View {
        $filters = $logs->articleReadFilters($request);
        $selectedUser = $filters['user_id'] ? User::query()->find($filters['user_id']) : null;
        $selectedArticle = $filters['article_id'] ? Article::query()->with('audienceRoles')->find($filters['article_id']) : null;

        $userRows = $selectedUser && $filters['view'] === 'user'
            ? $history->articlesForUser($selectedUser)
            : collect();
        $articleData = $selectedArticle && $filters['view'] === 'article'
            ? $history->readersForArticle($selectedArticle)
            : ['readers' => collect(), 'unread_audience' => collect()];

        return view('admin.article-reads.index', [
            'branding' => $branding,
            'filters' => $filters,
            'users' => $logs->usersForSelect(),
            'articles' => $logs->articlesForSelect(),
            'selectedUser' => $selectedUser,
            'selectedArticle' => $selectedArticle,
            'userRows' => $userRows,
            'readers' => $articleData['readers'],
            'unreadAudience' => $articleData['unread_audience'],
            'query' => $logs,
        ]);
    }

    public function export(Request $request, ActivityLogQuery $logs): StreamedResponse
    {
        $filters = $logs->articleReadFilters($request);
        $csv = $logs->articleReadCsv($filters);
        $suffix = $filters['view'] === 'article' ? 'by-article' : 'by-user';
        $filename = "district-checklist-article-reads-{$suffix}.csv";

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
