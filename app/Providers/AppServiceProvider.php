<?php

namespace App\Providers;

use App\Services\Branch\BranchCatalog;
use App\Services\Menu\HomepageContentService;
use App\Services\Reservation\Contracts\ReservationCreatorInterface;
use App\Services\Reservation\Contracts\SlotAlternativeServiceInterface;
use App\Services\Reservation\Contracts\SlotAvailabilityServiceInterface;
use App\Services\Reservation\DatabaseReservationCreator;
use App\Services\Reservation\SlotAlternativeServiceAdapter;
use App\Services\Reservation\SlotAvailabilityService;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\HttpWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Support\ClientIp;
use App\View\Composers\AdminLayoutComposer;
use App\View\Composers\InstagramComposer;
use App\View\Composers\PublicLayoutComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(BranchCatalog::class);
        $this->app->scoped(HomepageContentService::class);
        $this->app->bind(SlotAvailabilityServiceInterface::class, SlotAvailabilityService::class);
        $this->app->bind(SlotAlternativeServiceInterface::class, SlotAlternativeServiceAdapter::class);
        $this->app->bind(ReservationCreatorInterface::class, DatabaseReservationCreator::class);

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
        if ($this->app->isProduction()) {
            $appUrl = rtrim(trim((string) config('app.url', '')), '/');

            if ($appUrl !== '' && filter_var($appUrl, FILTER_VALIDATE_URL) !== false) {
                URL::forceRootUrl($appUrl);

                if (parse_url($appUrl, PHP_URL_SCHEME) === 'https') {
                    URL::forceScheme('https');
                }
            }
        }

        $this->configureRateLimiters();

        View::composer('layouts.admin', AdminLayoutComposer::class);
        // Halaman privasi memakai kontak cabang utama yang sama dengan footer.
        View::composer(['layouts.app', 'privacy'], PublicLayoutComposer::class);
        View::composer(['layouts.app', 'career.index', 'reservations.status'], InstagramComposer::class);
    }

    private function configureRateLimiters(): void
    {
        $subnet = fn (Request $request): string => ClientIp::subnetKey($request->ip());

        RateLimiter::for('public-browse', fn (Request $request) => Limit::perMinute(120)->by('public-browse|'.$subnet($request)));

        RateLimiter::for('reservation-store', fn (Request $request): array => [
            Limit::perMinute(5)->by('reservation-store-min|'.$subnet($request)),
            Limit::perDay(20)->by('reservation-store-day|'.$subnet($request)),
        ]);

        RateLimiter::for('reservation-slots', fn (Request $request) => Limit::perMinute(60)->by('reservation-slots|'.$subnet($request)));
        RateLimiter::for('status-lookup', fn (Request $request) => Limit::perMinute(5)->by('status-lookup|'.$subnet($request)));
        RateLimiter::for('status-reschedule', fn (Request $request) => Limit::perMinute(20)->by('status-reschedule|'.$subnet($request)));
        RateLimiter::for('status-cancel', fn (Request $request) => Limit::perMinute(20)->by('status-cancel|'.$subnet($request)));
        RateLimiter::for('career-store', fn (Request $request) => Limit::perMinute(10)->by('career-store|'.$subnet($request)));
        RateLimiter::for('inquiry-store', fn (Request $request) => Limit::perMinute(10)->by('inquiry-store|'.$subnet($request)));
        RateLimiter::for('chatbot-message', fn (Request $request) => Limit::perMinute(30)->by('chatbot-message|'.$subnet($request)));
    }
}
