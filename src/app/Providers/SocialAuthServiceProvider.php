<?php

namespace App\Providers;

use App\Socialite\SeznamProvider;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\Azure\Provider as MicrosoftProvider;

class SocialAuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Socialite::extend('microsoft', fn ($app) => Socialite::buildProvider(
            MicrosoftProvider::class, $app['config']['services.microsoft']
        ));
        Socialite::extend('seznam', fn ($app) => Socialite::buildProvider(
            SeznamProvider::class, $app['config']['services.seznam']
        ));
    }
}
