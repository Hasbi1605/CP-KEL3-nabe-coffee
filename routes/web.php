<?php

use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\BranchClosureController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\CapacitySlotController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HomepageContentController;
use App\Http\Controllers\Admin\InquiryController as AdminInquiryController;
use App\Http\Controllers\Admin\JobApplicationController;
use App\Http\Controllers\Admin\JobOpeningController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\NotificationLogController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\ReservationController as AdminReservationController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorResetController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\Career\CareerController;
use App\Http\Controllers\Chatbot\ChatbotController;
use App\Http\Controllers\Inquiry\InquiryController;
use App\Http\Controllers\Menu\MenuCatalogController;
use App\Http\Controllers\Reservation\ReservationController as CustomerReservationController;
use App\Http\Controllers\Reservation\ReservationStatusController;
use App\Http\Controllers\Telegram\TelegramWebhookController;
use App\Models\Branch;
use App\Models\Promotion;
use App\Services\Menu\HomepageContentService;
use App\Services\Menu\MenuCatalogService;
use App\Services\Promotion\PromotionService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/', function (HomepageContentService $content, MenuCatalogService $catalog, PromotionService $promos) {
    $flavors = [
        'Eskopsu Nabe' => 'Kopi susu khas Nabe dengan rasa lembut dan manis.',
        'Eskopsu Honey' => 'Kopi susu dengan manisnya madu.',
        'Eskopsu Aren' => 'Kopi susu dengan aroma khas gula aren.',
        'Eskopsu Salted Caramel' => 'Kopi susu dengan paduan karamel manis dan asin.',
    ];
    $prices = $catalog->query(['category' => 'coffee'])
        ->without('branch')
        ->whereIn('name', array_keys($flavors))
        ->groupBy('name')
        ->selectRaw('name, MIN(price) as starting_price')
        ->pluck('starting_price', 'name');

    $promotions = Promotion::activeNow()->with('branch')->orderByDesc('starts_at')->get();

    return view('welcome', [
        'signatureDrinks' => collect($flavors)->intersectByKeys($prices)
            ->map(fn (string $description, string $name) => [
                'name' => $name,
                'description' => $description,
                'price' => $prices[$name],
            ])->values(),
        'homepageContent' => $content->all(),
        'promotions' => $promotions,
        'promotionBranches' => $promos->branchesFor($promotions),
        // Cabang publik selalu dari database agar perubahan admin
        // (nama, alamat, jam, maps, WA) langsung tercermin di storefront.
        'branches' => Branch::query()->orderBy('id')->get(),
    ]);
})->name('home');

// Halaman login menangani sendiri pengguna yang sudah masuk agar diarahkan
// ke dashboard perannya; middleware `guest` bawaan akan mengirim mereka ke
// route `home` sebelum controller sempat membaca peran/2FA. POST login tetap
// hanya untuk tamu agar sesi yang sudah login tidak menimpa autentikasi.
Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::middleware('guest')->group(function (): void {
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.login');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->name('two-factor.challenge.store');
    Route::get('/two-factor-setup', [TwoFactorSetupController::class, 'create'])->name('two-factor.setup');
    Route::post('/two-factor-setup', [TwoFactorSetupController::class, 'store'])->name('two-factor.setup.store');

    Route::post('/admin/users/{user}/reset-two-factor', TwoFactorResetController::class)
        ->middleware(['role:owner', 'two-factor'])
        ->name('admin.users.reset-two-factor');
});

Route::middleware(['owner', 'two-factor'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::resource('branches', BranchController::class);
    Route::resource('menus', MenuController::class)->except(['index']);
    Route::post('capacity-slots/extend', [CapacitySlotController::class, 'extend'])->name('capacity-slots.extend');
    // Parameter route disamakan dengan nama variabel di controller ($slot)
    // agar implicit model binding Laravel berjalan.
    Route::resource('capacity-slots', CapacitySlotController::class)
        ->parameters(['capacity-slots' => 'slot']);
    Route::resource('users', UserController::class)->except(['show', 'destroy']);
    Route::patch('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::patch('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
});

// Akun saya: semua admin yang login.
Route::middleware(['auth', 'role:owner,branch_admin', 'two-factor'])->prefix('admin/account')->name('admin.account.')->group(function (): void {
    Route::get('/', [AccountController::class, 'edit'])->name('edit');
    Route::put('password', [AccountController::class, 'updatePassword'])
        ->middleware('throttle:5,1,account-password')->name('password');
    Route::post('recovery-codes', [AccountController::class, 'regenerateRecoveryCodes'])
        ->middleware('throttle:5,1,account-recovery')->name('recovery-codes');
});

// Kelola status reservasi (5.3): Owner dan Admin Cabang. Isolasi per
// cabang ditegakkan di ReservationPolicy + scope query di controller.
Route::middleware(['auth', 'role:owner,branch_admin', 'two-factor'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::resource('reservations', AdminReservationController::class)->only(['index', 'show']);
    // Admin Cabang hanya menandai menu habis dan menutup cabangnya sendiri.
    Route::get('menus', [MenuController::class, 'index'])->name('menus.index');
    Route::patch('menus/{menu}/toggle-availability', [MenuController::class, 'toggleAvailability'])
        ->name('menus.toggle-availability');
    Route::resource('closures', BranchClosureController::class)->only(['index', 'store', 'destroy']);
    Route::post('reservations/{reservation}/accept', [AdminReservationController::class, 'accept'])->name('reservations.accept');
    Route::post('reservations/{reservation}/reject', [AdminReservationController::class, 'reject'])->name('reservations.reject');
    Route::post('reservations/{reservation}/reschedule', [AdminReservationController::class, 'reschedule'])->name('reservations.reschedule');
    Route::post('reservations/{reservation}/check-in', [AdminReservationController::class, 'checkIn'])->name('reservations.check-in');
    Route::post('reservations/{reservation}/no-show', [AdminReservationController::class, 'noShow'])->name('reservations.no-show');
    Route::post('reservations/{reservation}/refund', [AdminReservationController::class, 'settleRefund'])->name('reservations.refund');
    Route::post('reservations/{reservation}/payment', [AdminReservationController::class, 'markPayment'])->name('reservations.payment');
    Route::resource('inquiries', AdminInquiryController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::post('inquiries/{inquiry}/book', [AdminInquiryController::class, 'book'])->name('inquiries.book');
    Route::get('inquiries/{inquiry}/attachment', [AdminInquiryController::class, 'attachment'])->name('inquiries.attachment');
    Route::resource('openings', JobOpeningController::class)->except(['show']);
    Route::get('openings/{opening}/preview', [JobOpeningController::class, 'preview'])->name('openings.preview');
    Route::resource('applications', JobApplicationController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::get('applications/{application}/cv', [JobApplicationController::class, 'cv'])->name('applications.cv');
    Route::get('notifications', [NotificationLogController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{notificationLog}/retry', [NotificationLogController::class, 'retry'])->name('notifications.retry');
});

Route::get('/admin/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'role:owner,branch_admin', 'two-factor'])
    ->name('admin.dashboard');

Route::get('/menu', [MenuCatalogController::class, 'index'])->name('menu.index');
// Career: papan lowongan dan lamaran (8.3, 8.4).
Route::get('/career', [CareerController::class, 'index'])->name('career.index');
Route::get('/career/{opening:slug}', [CareerController::class, 'show'])->name('career.show');
Route::post('/career/{opening:slug}', [CareerController::class, 'store'])->middleware('throttle:10,1')->name('career.store');
// Partnership dan Proposal (8.5).
Route::get('/partnership', [InquiryController::class, 'partnership'])->name('partnership.create');
Route::get('/proposal', [InquiryController::class, 'proposal'])->name('proposal.create');
Route::middleware('throttle:10,1')->group(function (): void {
    Route::post('/partnership', [InquiryController::class, 'store'])->name('partnership.store');
    Route::post('/proposal', [InquiryController::class, 'store'])->name('proposal.store');
});

Route::get('/status', [ReservationStatusController::class, 'index'])->name('reservation.status');
Route::post('/status/cek', [ReservationStatusController::class, 'lookup'])
    ->middleware('throttle:20,1')
    ->name('reservation.status.lookup');
Route::post('/status/ubah-jadwal', [ReservationStatusController::class, 'reschedule'])
    ->middleware('throttle:20,1')
    ->name('reservation.status.reschedule');
Route::post('/status/batalkan', [ReservationStatusController::class, 'cancel'])
    ->middleware('throttle:20,1')
    ->name('reservation.status.cancel');
Route::post('/status/reset', [ReservationStatusController::class, 'reset'])
    ->name('reservation.status.reset');
Route::post('/telegram/webhook', TelegramWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('telegram.webhook');
Route::post('/chatbot/message', [ChatbotController::class, 'message'])
    ->middleware('throttle:30,1')
    ->name('chatbot.message');

Route::get('/reservasi', [CustomerReservationController::class, 'create'])->name('reservation.create');
Route::get('/reservasi/slots', [CustomerReservationController::class, 'slots'])
    ->middleware('throttle:60,1')
    ->name('reservation.slots');
Route::post('/reservasi', [CustomerReservationController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('reservation.store');

Route::middleware(['auth', 'role:owner', 'two-factor'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics');
    Route::get('payment-settings', [PaymentSettingsController::class, 'edit'])->name('payment-settings.edit');
    Route::put('payment-settings', [PaymentSettingsController::class, 'update'])->name('payment-settings.update');
    Route::resource('promotions', PromotionController::class);
    Route::get('homepage-content', [HomepageContentController::class, 'edit'])->name('homepage-content.edit');
    Route::put('homepage-content', [HomepageContentController::class, 'update'])->name('homepage-content.update');
});
