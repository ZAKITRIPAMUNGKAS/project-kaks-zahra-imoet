<?php

namespace App\Providers;

use App\Models\CategoryState;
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
        View::share('categoryLabel', static fn (?string $code): string => CategoryState::label($code));
    }
}
