<?php

namespace App\Providers;

use App\Mail\Transport\MicrosoftGraphTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('microsoft-graph', function (array $config = []) {
            $graph = config('services.microsoft_graph');

            return new MicrosoftGraphTransport(
                tenantId: (string) ($graph['tenant_id'] ?? ''),
                clientId: (string) ($graph['client_id'] ?? ''),
                clientSecret: (string) ($graph['client_secret'] ?? ''),
                saveToSentItems: (bool) ($graph['save_to_sent_items'] ?? false),
            );
        });

        View::composer('admin.*', function ($view): void {
            $user = auth()->user();
            $view->with('canEditAdmin', $user?->canEditDistrictAdmin() ?? false);
            $view->with('canAssignDistrictAdmin', $user?->canAssignDistrictAdmin() ?? false);
            $view->with('canViewActivityLogs', $user?->canViewActivityLogs() ?? false);
            $view->with('canSendManualUserNotification', $user?->canSendManualUserNotification() ?? false);
        });
    }
}
