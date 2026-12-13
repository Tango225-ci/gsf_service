<?php

namespace App\Providers;

use App\Support\LoginIdentifier;
use App\Support\Sms\LogSmsSender;
use App\Support\Sms\SmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Fournisseur de SMS à choisir : en attendant, les SMS sont écrits dans le journal
        $this->app->bind(SmsSender::class, LogSmsSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // L'app reçoit les objets tels quels, sans enveloppe { data: … }
        JsonResource::withoutWrapping();

        $this->configureRateLimiting();
    }

    /**
     * Limites contre les abus : envoi de codes (coût des SMS) et essais de codes.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login-codes', function (Request $request): array {
            $identifier = (string) ($request->input('identifiant') ?? $request->input('telephone') ?? '');
            $destination = $identifier === '' ? '' : LoginIdentifier::parse($identifier)->destination;

            return [
                Limit::perMinutes(15, 5)->by('destination:'.$destination),
                Limit::perHour(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('login-verify', fn (Request $request): Limit => Limit::perMinute(10)->by('ip:'.$request->ip()));
    }
}
