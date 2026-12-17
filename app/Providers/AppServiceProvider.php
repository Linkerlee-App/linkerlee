<?php

namespace App\Providers;

use App\Services\Seo\SeoTags;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SeoTags::class, fn (): SeoTags => new SeoTags(config('seo.defaults')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('viewLogViewer', function ($user = null) {
            if (app()->environment('local')) {
                return true;
            }
            if (! $user) {
                return false;
            }

            return in_array($user->email, (array) config('log-viewer.allowed_emails', []), true);
        });

        $this->configureDefaults();
        $this->shareSeoTags();
    }

    /**
     * Hands the metadata object — not its values — to the Inertia root view.
     *
     * A composer rather than View::share() because it has to resolve the scoped
     * instance per request, and the object rather than a snapshot because the view
     * renders after the controller has returned: a controller calling
     * $seo->title(...) must still be able to change what the <head> prints.
     */
    protected function shareSeoTags(): void
    {
        View::composer('app', function ($view): void {
            $view->with('seo', $this->app->make(SeoTags::class));
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(8)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null
        );
    }
}
