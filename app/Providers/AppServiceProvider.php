<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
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
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->runningInConsole() && class_exists(DevCommands::class)) {
            DevCommands::artisan('serve --no-reload', 'server');
        }

        Vite::prefetch(concurrency: 3);

        RateLimiter::for('ai-parse', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('oauth-verify', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinute(20)->by($key);
        });

        RateLimiter::for('public-register', function (Request $request) {
            return Limit::perMinute(10)->by('ip:' . $request->ip());
        });

        RateLimiter::for('wa-actions', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinute(60)->by($key);
        });
    }
}
