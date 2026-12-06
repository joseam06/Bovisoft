<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;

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
    \App\Models\User::updated(function($user){
        if($user->wasChanged('credentials_version'))app(\App\Services\PushDispatcher::class)->security($user->id,'credentials:'.$user->credentials_version);
    });
}
}
