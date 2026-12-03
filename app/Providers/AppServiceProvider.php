<?php

namespace App\Providers;

use App\Models\Component;
use App\Models\listComponent;
use App\Models\Pages;
use App\Support\ContentCache;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        foreach ([Pages::class, Component::class, listComponent::class] as $model) {
            $model::saved(function () {
                ContentCache::invalidate();
            });

            $model::deleted(function () {
                ContentCache::invalidate();
            });
        }
    }
}
