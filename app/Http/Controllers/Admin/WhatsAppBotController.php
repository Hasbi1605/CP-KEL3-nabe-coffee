<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateWhatsAppAdminGroupRequest;
use App\Models\User;
use App\Services\Security\SecurityAuditLogger;
use App\Services\WhatsApp\WhatsAppBotAdminClient;
use App\Services\WhatsApp\WhatsAppBotSettingsService;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGatewayException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Panel khusus Owner (+ 2FA) untuk memantau status, memindai QR,
 * menyambungkan ulang, mengganti nomor bot, memilih grup admin,
 * dan menguji pengiriman bot WhatsApp 100% dari dashboard web.
 */
class WhatsAppBotController extends Controller
{
    public function __construct(
        private readonly WhatsAppBotAdminClient $client,
        private readonly WhatsAppBotSettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        $status = $this->client->status();
        $saved = $this->settings->all();
        $groups = $status['connected']
            ? $this->client->groups()
            : ['ok' => false, 'groups' => []];

        $webGroupJid = $saved['admin_group_jid'];
        $nodeGroupJid = (string) $status['admin_group_jid'];

        return response()
            ->view('admin.whatsapp-bot.index', [
                'status' => $status,
                'stateMeta' => $this->stateMeta($status['state']),
                'message' => $this->message($status),
                'saved' => $saved,
                'groups' => $groups['groups'],
                'groupsLoaded' => $groups['ok'],
                'sendingEnabled' => (bool) config('services.whatsapp.enabled', false),
                'webGroupJid' => $webGroupJid,
                'nodeGroupJid' => $nodeGroupJid,
                'groupMismatch' => $status['reachable'] && $webGroupJid !== $nodeGroupJid,
                'autoShowQr' => $request->boolean('show_qr'),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function poll(Request $request): JsonResponse
    {
        $status = $this->client->status();
        $qrSvg = null;

        if ($request->boolean('with_qr') && $status['state'] === 'awaiting_qr') {
            $qr = $this->client->qr()['qr'];
            $qrSvg = $qr !== null ? $this->client->renderQrSvg($qr) : null;
        }

        $meta = $this->stateMeta($status['state']);

        return response()
            ->json([
                'state' => $status['state'],
                'label' => $meta['label'],
                'badge' => $meta['badge'],
                'message' => $this->message($status),
                'qrSvg' => $qrSvg,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function updateGroup(UpdateWhatsAppAdminGroupRequest $request, SecurityAuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $jid = $request->validated('admin_group_jid');

        $this->settings->saveAdminGroup($jid, $jid !== null ? $this->groupName($jid) : null, $actor);

        $sync = $this->client->syncAdminGroup($jid);
        $audit->record('admin.wa_group_updated', [
            'admin_group_jid' => $jid,
            'synced' => (bool) ($sync['ok'] ?? false),
        ], level: 'warning', actor: $actor, request: $request);
        if (! $sync['ok']) {
            return redirect()
                ->route('admin.whatsapp-bot.index')
                ->with('error', 'Pilihan tersimpan, tetapi bot belum memakainya. '.$sync['error']);
        }

        return redirect()
            ->route('admin.whatsapp-bot.index')
            ->with('success', $jid === null ? 'Grup admin dilepas.' : 'Grup admin disimpan.');
    }

    public function reconnect(Request $request, SecurityAuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $this->client->reconnect();

        $this->settings->recordAudit(
            'reconnect',
            $actor,
            $result['ok'] ? 'Menyambungkan ulang bot.' : 'Gagal menyambungkan ulang: '.($result['error'] ?? 'error'),
        );
        $audit->record('admin.wa_reconnected', [
            'ok' => (bool) ($result['ok'] ?? false),
        ], actor: $actor, request: $request);

        if (! $result['ok']) {
            return redirect()
                ->route('admin.whatsapp-bot.index')
                ->with('error', $result['error'] ?? 'Gagal menyambungkan ulang.');
        }

        return redirect()
            ->route('admin.whatsapp-bot.index')
            ->with('success', 'Menyambungkan ulang.');
    }

    public function resetSession(Request $request, SecurityAuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $this->client->resetSession();

        $this->settings->recordAudit(
            'reset_session',
            $actor,
            $result['ok']
                ? 'Memutuskan nomor bot untuk diganti.'
                : 'Gagal mengganti nomor: '.($result['error'] ?? 'error'),
        );
        $audit->record('admin.wa_session_reset', [
            'ok' => (bool) ($result['ok'] ?? false),
        ], level: 'warning', actor: $actor, request: $request);

        if (! $result['ok']) {
            return redirect()
                ->route('admin.whatsapp-bot.index')
                ->with('error', $result['error'] ?? 'Gagal mengganti nomor.');
        }

        $redirect = redirect()->route('admin.whatsapp-bot.index', ['show_qr' => 1]);

        return ($result['logged_out'] ?? true)
            ? $redirect
            : $redirect->with('error', 'Nomor lama masih tertaut di WhatsApp. Hapus dari Perangkat tertaut di HP lama.');
    }

    public function testSend(Request $request, WhatsAppGateway $gateway): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $groupJid = $this->settings->adminGroupJid();

        if ($groupJid === '') {
            return redirect()
                ->route('admin.whatsapp-bot.index')
                ->with('error', 'Pilih grup admin dulu.');
        }

        if (! (bool) config('services.whatsapp.enabled', false)) {
            return redirect()
                ->route('admin.whatsapp-bot.index')
                ->with('error', 'Pengiriman pesan masih dimatikan di server.');
        }

        $timestamp = now('Asia/Jakarta')->format('d M Y, H:i').' WIB';
        $fixedMessage = "[Nabe Coffee] Tes koneksi Bot WhatsApp Admin berhasil ({$timestamp}). Ketik *bantuan* untuk daftar perintah.";

        try {
            $result = $gateway->send($groupJid, $fixedMessage);
            $error = $result->ok ? null : ($result->error ?? 'Ditolak gateway.');
        } catch (WhatsAppGatewayException $e) {
            $error = $e->getMessage();
        }

        if ($error !== null) {
            $this->settings->recordAudit('test_send', $actor, 'Pesan tes gagal: '.$error);

            return redirect()
                ->route('admin.whatsapp-bot.index')
                ->with('error', 'Pesan tes gagal dikirim. Penyebabnya ada di Riwayat.');
        }

        $this->settings->recordAudit('test_send', $actor, 'Mengirim pesan tes ke '.($this->settings->all()['admin_group_name'] ?? $groupJid).'.');

        return redirect()
            ->route('admin.whatsapp-bot.index')
            ->with('success', 'Pesan tes terkirim.');
    }

    // Nama selalu diambil dari bot, bukan dari isian form, supaya tidak tertukar dengan grup lain.
    private function groupName(string $jid): ?string
    {
        $saved = $this->settings->all();

        return array_column($this->client->groups()['groups'], 'subject', 'jid')[$jid]
            ?? ($saved['admin_group_jid'] === $jid ? $saved['admin_group_name'] : null);
    }

    /**
     * Satu kalimat penjelas, hanya bila label status belum cukup.
     *
     * @param  array{state: string, last_error: string|null, error: string|null}  $status
     */
    private function message(array $status): ?string
    {
        return match ($status['state']) {
            'connected', 'connecting', 'awaiting_qr', 'logged_out' => null,
            'conflict' => 'Tutup sesi di tempat lain, lalu sambungkan ulang.',
            'disabled' => 'Bot dimatikan di server.',
            'unreachable' => $status['error'],
            default => $status['last_error'] ?? 'Mencoba menyambung lagi.',
        };
    }

    /**
     * @return array{label: string, badge: string}
     */
    private function stateMeta(string $state): array
    {
        return match ($state) {
            'connected' => ['label' => 'Terhubung', 'badge' => 'bg-sage text-sage-ink'],
            'awaiting_qr' => ['label' => 'Menunggu scan', 'badge' => 'bg-gold text-gold-ink'],
            'connecting' => ['label' => 'Menghubungkan', 'badge' => 'bg-sky text-primary-dark'],
            'logged_out' => ['label' => 'Nomor dilepas', 'badge' => 'bg-blush text-blush-ink'],
            'conflict' => ['label' => 'Dipakai di tempat lain', 'badge' => 'bg-blush text-blush-ink'],
            'disabled' => ['label' => 'Nonaktif', 'badge' => 'bg-grey text-grey-ink'],
            'unreachable' => ['label' => 'Tidak berjalan', 'badge' => 'bg-blush text-blush-ink'],
            default => ['label' => 'Terputus', 'badge' => 'bg-gold text-gold-ink'],
        };
    }
}
