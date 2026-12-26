<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NotificationStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendBranchEmailNotification;
use App\Jobs\SendBranchTelegramNotification;
use App\Jobs\SendBranchWhatsAppNotification;
use App\Jobs\SendCustomerReservationEmail;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationNotice;
use App\Jobs\SendReservationReminder;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\NotificationLog;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\ReservationNotificationMessage;
use App\Notifications\SubmissionNotificationDispatcher;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class NotificationLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        if (! $user->isOwner() && $user->branch_id === null) {
            abort(403, 'Akun admin cabang belum terhubung ke cabang mana pun.');
        }

        $branchId = $user->isOwner()
            ? $this->parseBranchFilter($request->query('branch_id'))
            : $user->branch_id;

        $status = $this->parseStatusFilter($request->query('status'));
        $channel = $this->parseChannelFilter($request->query('channel'));
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $logs = NotificationLog::query()
            ->with(['reservation.branch', 'reservation.customer', 'subject' => fn (MorphTo $subject) => $subject->morphWith([
                JobApplication::class => ['opening.branch'],
                Inquiry::class => ['branch'],
            ])])
            ->when($branchId !== null, fn (Builder $query) => $query->forBranch($branchId))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($channel !== null, fn (Builder $query) => $query->where('channel', $channel))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('recipient', 'like', '%'.$search.'%')
                        ->orWhere('kind', 'like', '%'.$search.'%')
                        ->orWhereHas('reservation', fn (Builder $r) => $r->where('reservation_code', 'like', '%'.$search.'%'))
                        ->orWhereHasMorph('subject', [JobApplication::class, Inquiry::class], fn (Builder $s) => $s->where('code', 'like', '%'.$search.'%'));
                });
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $branches = $user->isOwner()
            ? Branch::query()->orderBy('name')->get()
            : collect();

        $hasFilter = ($user->isOwner() && $branchId !== null)
            || $status !== null
            || $channel !== null
            || $search !== '';

        $isOwner = $user->isOwner();

        return view('admin.notifications.index', compact(
            'logs', 'branches', 'branchId', 'status', 'channel', 'search', 'hasFilter', 'isOwner'
        ));
    }

    public function retry(Request $request, NotificationLog $notificationLog): RedirectResponse
    {
        $user = $request->user();
        $notificationLog->loadMissing('reservation');
        $reservation = $notificationLog->reservation;

        $record = $notificationLog->subject;

        if ($reservation === null && $record === null) {
            return redirect()->back()->with('error', 'Data terkait sudah tidak ada sehingga notifikasi tidak dapat dikirim ulang.');
        }

        if (! $user->isOwner() && ($user->branch_id === null || ! NotificationLog::query()->forBranch($user->branch_id)->whereKey($notificationLog->id)->exists())) {
            abort(403, 'Anda tidak memiliki akses untuk mengirim ulang notifikasi cabang lain.');
        }

        if ($notificationLog->status !== NotificationStatus::Failed) {
            return redirect()->back()->with('error', 'Hanya notifikasi berstatus gagal yang dapat dikirim ulang.');
        }

        if ($record !== null && SubmissionCustomerNotifier::isCustomerSubmissionKind($notificationLog->kind)) {
            $blocker = SubmissionCustomerNotifier::retryBlocker($notificationLog);
            if ($blocker !== null) {
                return redirect()->back()->with('error', $blocker);
            }
        }

        $isCustomerNotification = $reservation !== null && WhatsAppNotificationService::isCustomerKind($notificationLog->kind);

        if ($isCustomerNotification) {
            if ($notificationLog->channel !== WhatsAppNotificationService::CHANNEL_EMAIL) {
                return redirect()->back()->with('error', 'Notifikasi pelanggan kini memakai email sebagai kanal utama, sehingga catatan kanal lama tidak dikirim ulang.');
            }

            if (! WhatsAppNotificationService::isStatusValidForKind($reservation->status, $notificationLog->kind)) {
                return redirect()->back()->with('error', 'Status reservasinya sudah berubah, jadi notifikasi pelanggan ini tidak dikirim ulang.');
            }

            $hasNewerLog = NotificationLog::query()
                ->where('reservation_id', $reservation->id)
                ->where('kind', $notificationLog->kind)
                ->where('channel', WhatsAppNotificationService::CHANNEL_EMAIL)
                ->where('id', '>', $notificationLog->id)
                ->exists();

            if ($hasNewerLog) {
                return redirect()->back()->with('error', 'Sudah ada catatan pengiriman email pelanggan yang lebih baru untuk reservasi ini.');
            }
        }

        $notificationLog->update([
            'status' => NotificationStatus::Queued,
            'attempts' => 0,
            'last_error' => null,
        ]);

        try {
            if ($record !== null) {
                if (SubmissionCustomerNotifier::isCustomerSubmissionKind($notificationLog->kind)) {
                    app(SubmissionCustomerNotifier::class)->retry($notificationLog);
                } else {
                    app(SubmissionNotificationDispatcher::class)->queue($notificationLog);
                }
            } elseif ($isCustomerNotification) {
                match ($notificationLog->kind) {
                    WhatsAppNotificationService::KIND_REMINDER => SendReservationReminder::dispatch($reservation->id),
                    WhatsAppNotificationService::KIND_REJECTED,
                    WhatsAppNotificationService::KIND_MOVED => SendReservationNotice::dispatch($reservation->id, $notificationLog->kind),
                    WhatsAppNotificationService::KIND_ETICKET => SendReservationEticket::dispatch($reservation->id),
                    default => SendCustomerReservationEmail::dispatch($reservation->id, $notificationLog->kind),
                };
            } elseif ($notificationLog->channel === BranchNotificationDispatcher::CHANNEL_TELEGRAM) {
                SendBranchTelegramNotification::dispatch(
                    $notificationLog->id,
                    $reservation->id,
                    $reservation->branch_id,
                    ReservationNotificationMessage::subject($reservation, $notificationLog->kind),
                );
            } elseif ($notificationLog->channel === BranchNotificationDispatcher::CHANNEL_EMAIL) {
                SendBranchEmailNotification::dispatch(
                    $notificationLog->id,
                    $reservation->id,
                    $reservation->branch_id,
                    ReservationNotificationMessage::subject($reservation, $notificationLog->kind),
                );
            } elseif ($notificationLog->channel === BranchNotificationDispatcher::CHANNEL_WHATSAPP) {
                if (trim((string) $notificationLog->recipient) === '') {
                    $resolvedGroup = app(BranchNotificationDispatcher::class)->resolveWhatsAppAdminGroupJid();
                    if ($resolvedGroup !== '') {
                        $notificationLog->update(['recipient' => $resolvedGroup]);
                    }
                }

                SendBranchWhatsAppNotification::dispatch(
                    $notificationLog->id,
                    $reservation->id,
                    $reservation->branch_id,
                    ReservationNotificationMessage::subject($reservation, $notificationLog->kind),
                );
            }
        } catch (Throwable $e) {
            report($e);

            $notificationLog->refresh();
            if ($notificationLog->status !== NotificationStatus::Sent) {
                $notificationLog->update([
                    'status' => NotificationStatus::Failed,
                    'attempts' => max($notificationLog->attempts, 1),
                    'last_error' => $notificationLog->last_error ?: $e->getMessage(),
                ]);
            }

            return redirect()->back()->with('error', 'Pengiriman ulang gagal: '.($notificationLog->last_error ?: $e->getMessage()));
        }

        $notificationLog->refresh();
        if ($notificationLog->status === NotificationStatus::Failed) {
            return redirect()->back()->with('error', 'Pengiriman ulang gagal: '.($notificationLog->last_error ?: 'Gateway tidak tersedia.'));
        }

        return redirect()->back()->with('success', 'Pengiriman ulang notifikasi telah dijadwalkan.');
    }

    private function parseBranchFilter(mixed $input): ?int
    {
        if (is_numeric($input) && (int) $input > 0) {
            return (int) $input;
        }

        return null;
    }

    private function parseStatusFilter(mixed $input): ?string
    {
        $valid = array_map(fn (NotificationStatus $s) => $s->value, NotificationStatus::cases());

        return is_string($input) && in_array($input, $valid, true) ? $input : null;
    }

    private function parseChannelFilter(mixed $input): ?string
    {
        return is_string($input) && in_array($input, ['whatsapp', 'telegram', 'email'], true)
            ? $input
            : null;
    }
}
