<?php

declare(strict_types=1);

namespace Communiktor\Laravel;

use Communiktor\Communiktor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class CommuniktorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/communiktor.php', 'communiktor');

        $this->app->singleton(Communiktor::class, fn (Application $app) => $app->make(ClientFactory::class)->default());

        Notification::resolved(function (ChannelManager $channels) {
            $channels->extend('communiktor', fn (Application $app) => $app->make(CommuniktorChannel::class));
        });
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/communiktor.php' => config_path('communiktor.php')], 'communiktor-config');

        // The signature protects this route: Communiktor has no CSRF token to give.
        Route::macro('communiktorWebhooks', fn (string $uri) => Route::post($uri, WebhookController::class)
            ->withoutMiddleware([PreventRequestForgery::class, VerifyCsrfToken::class])
            ->name('communiktor.webhooks'));
    }
}
