<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Document;
use App\Observers\DocumentObserver;
use App\Models\DocumentPhysicalMovement;
use App\Observers\DocumentPhysicalMovementObserver;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use App\Mail\Transports\MicrosoftGraphTransport;
use App\Models\Task;
use App\Observers\TaskObserver;
use Illuminate\Support\Facades\Event;
use Illuminate\Notifications\Events\NotificationSent;
use App\Listeners\NotificationSentListener;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \App\Interfaces\AssistantServiceInterface::class,
            \App\Services\RuleBasedAssistantService::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Document::observe(DocumentObserver::class);
        Paginator::useBootstrapFive();
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Super Admin') ? true : null;
        });
        DocumentPhysicalMovement::observe(DocumentPhysicalMovementObserver::class);
        // Rol matrisi için
        \App\Models\FolderRolePermission::observe(\App\Observers\FolderPermissionObserver::class);

        // Pivot tablo için özel event tanımları
        \App\Models\FolderUserPermission::observe(\App\Observers\FolderPermissionObserver::class);
        Mail::extend('microsoft-graph', function (array $config) {
            return new MicrosoftGraphTransport(
                $config['tenant_id'] ?? null,
                $config['client_id'] ?? null,
                $config['client_secret'] ?? null,
                $config['from_address'] ?? config('mail.from.address'),
                (bool) ($config['verify_peer'] ?? !app()->isLocal())
            );
        });
        Task::observe(TaskObserver::class);
        Event::listen(NotificationSent::class, NotificationSentListener::class);
    }
}
