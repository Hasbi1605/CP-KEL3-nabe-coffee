<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NotificationStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendBranchEmailNotification;
use App\Jobs\SendBranchTelegramNotification;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationReminder;
use App\Models\Branch;
use App\Models\NotificationLog;
use App\Notifications\BranchNotificationDispatcher;
use App\Notifications\ReservationNotificationMessage;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
            ->with(['reservation.branch', 'reservation.customer'])
            ->when($branchId !== null, function (Builder $query) use ($branchId): void {
                $query->whereHas('reservation', fn (Builder $q) => $q->where('branch_id', $branchId));
            })
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($channel !== null, fn (Builder $query) => $query->where('channel', $channel))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('recipient', 'like', '%'.$search.'%')
                        ->orWhere('kind', 'like', '%'.$search.'%')
                        ->orWhereHas('reservation', fn (Builder $r) => $r->where('reservation_code', 'like', '%'.$search.'%'));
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

        if ($reservation === null) {
            return redirect()->back()->with('error', 'Log notifikasi tidak terhubung dengan reservasi sehingga tidak dapat dikirim ulang.');
        }

        if (! $user->isOwner() && ($user->branch_id === null || $reservation->branch_id !== $user->branch_id)) {
            abort(403, 'Anda tidak memiliki akses untuk mengirim ulang notifikasi cabang lain.');
        }

        if ($notificationLog->status !== NotificationStatus::Failed) {
            return redirect()->back()->with('error', 'Hanya notifikasi berstatus gagal yang dapat dikirim ulang.');
        }

        $notificationLog->update([
            'status' => NotificationStatus::Queued,
            'attempts' => 0,
            'last_error' => null,
        ]);

        if ($notificationLog->channel === 'whatsapp') {
            if ($notificationLog->kind === WhatsAppNotificationService::KIND_REMINDER) {
                SendReservationReminder::dispatch($reservation->id);
            } else {
                SendReservationEticket::dispatch($reservation->id);
            }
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
