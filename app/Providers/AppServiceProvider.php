<?php

namespace App\Providers;

use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\HttpWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Gateway WhatsApp: HTTP ke service Baileys, atau gateway palsu
        // bila WHATSAPP_FAKE_GATEWAY=true (pengembangan lokal / demo).
        // Test memakai FakeWhatsAppGateway lewat app->instance().
        $this->app->bind(WhatsAppGateway::class, function () {
            if ((bool) config('services.whatsapp.fake', false)) {
                return new FakeWhatsAppGateway;
            }

            return new HttpWhatsAppGateway;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
