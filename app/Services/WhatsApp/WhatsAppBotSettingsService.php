<?php

namespace App\Services\WhatsApp;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan grup WhatsApp admin yang dikelola Owner dari dashboard web
 * serta jejak audit ringkas aksi operasional bot (tanpa QR/secret).
 */
class WhatsAppBotSettingsService
{
    public const FILE = 'cms/whatsapp-bot-settings.json';

    public const GROUP_JID_PATTERN = '/^[A-Za-z0-9_-]+@g\.us$/';

    private const MAX_AUDIT_ENTRIES = 15;

    /**
     * @return array{
     *   configured_in_web: bool,
     *   admin_group_jid: string,
     *   admin_group_name: string|null,
     *   updated_by_id: int|null,
     *   updated_by_name: string|null,
     *   updated_at: string|null,
     *   audit_logs: list<array{action: string, actor_id: int|null, actor_name: string, detail: string, at: string}>
     * }
     */
    public function all(): array
    {
        $raw = $this->readRaw();
        $configuredInWeb = array_key_exists('admin_group_jid', $raw);
        $storedJid = $configuredInWeb ? trim((string) ($raw['admin_group_jid'] ?? '')) : '';
        $envFallback = trim((string) config('services.whatsapp.admin_group_jid', ''));

        $effectiveJid = $configuredInWeb ? $storedJid : $envFallback;
        if ($effectiveJid !== '' && preg_match(self::GROUP_JID_PATTERN, $effectiveJid) !== 1) {
            $effectiveJid = '';
        }

        $auditLogs = [];
        if (isset($raw['audit_logs']) && is_array($raw['audit_logs'])) {
            foreach (array_slice($raw['audit_logs'], 0, self::MAX_AUDIT_ENTRIES) as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $auditLogs[] = [
                    'action' => (string) ($entry['action'] ?? ''),
                    'actor_id' => isset($entry['actor_id']) ? (int) $entry['actor_id'] : null,
                    'actor_name' => (string) ($entry['actor_name'] ?? 'Owner'),
                    'detail' => (string) ($entry['detail'] ?? ''),
                    'at' => (string) ($entry['at'] ?? ''),
                ];
            }
        }

        return [
            'configured_in_web' => $configuredInWeb,
            'admin_group_jid' => $effectiveJid,
            'admin_group_name' => isset($raw['admin_group_name']) && is_string($raw['admin_group_name']) && trim($raw['admin_group_name']) !== ''
                ? trim($raw['admin_group_name'])
                : null,
            'updated_by_id' => isset($raw['updated_by_id']) ? (int) $raw['updated_by_id'] : null,
            'updated_by_name' => isset($raw['updated_by_name']) && is_string($raw['updated_by_name']) ? $raw['updated_by_name'] : null,
            'updated_at' => isset($raw['updated_at']) && is_string($raw['updated_at']) ? $raw['updated_at'] : null,
            'audit_logs' => $auditLogs,
        ];
    }

    public function adminGroupJid(): string
    {
        return $this->all()['admin_group_jid'];
    }

    /**
     * Simpan atau kosongkan JID grup WhatsApp admin dari dashboard Owner.
     */
    public function saveAdminGroup(?string $jid, ?string $groupName, User $actor): array
    {
        $normalized = trim((string) $jid);

        if ($normalized !== '' && preg_match(self::GROUP_JID_PATTERN, $normalized) !== 1) {
            throw ValidationException::withMessages([
                'admin_group_jid' => 'Format JID grup WhatsApp tidak valid. Gunakan format berakhiran @g.us.',
            ]);
        }

        $cleanName = $normalized !== '' && is_string($groupName) && trim($groupName) !== ''
            ? mb_substr(trim($groupName), 0, 120)
            : null;

        return Cache::lock('whatsapp-bot-settings', 5)->block(3, function () use ($normalized, $cleanName, $actor): array {
            $raw = $this->readRaw();
            $raw['admin_group_jid'] = $normalized;
            $raw['admin_group_name'] = $cleanName;
            $raw['updated_by_id'] = $actor->id;
            $raw['updated_by_name'] = $actor->name;
            $raw['updated_at'] = now('Asia/Jakarta')->toIso8601String();

            $detail = $normalized === ''
                ? 'Grup WhatsApp admin dinonaktifkan.'
                : ($cleanName !== null ? "Grup admin diatur ke {$cleanName} ({$normalized})." : "Grup admin diatur ke {$normalized}.");

            $raw['audit_logs'] = $this->prependAudit(
                $raw['audit_logs'] ?? [],
                $normalized === '' ? 'clear_group' : 'save_group',
                $actor,
                $detail,
            );

            $this->writeRaw($raw);

            return $this->all();
        });
    }

    public function recordAudit(string $action, User $actor, string $detail): void
    {
        Cache::lock('whatsapp-bot-settings', 5)->block(3, function () use ($action, $actor, $detail): void {
            $raw = $this->readRaw();
            $raw['audit_logs'] = $this->prependAudit($raw['audit_logs'] ?? [], $action, $actor, $detail);
            $this->writeRaw($raw);
        });
    }

    /**
     * @return list<array{action: string, actor_id: int|null, actor_name: string, detail: string, at: string}>
     */
    private function prependAudit(mixed $existing, string $action, User $actor, string $detail): array
    {
        $entries = is_array($existing) ? array_values($existing) : [];

        array_unshift($entries, [
            'action' => $action,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'detail' => mb_substr(trim($detail), 0, 200),
            'at' => now('Asia/Jakarta')->format('d M Y, H:i').' WIB',
        ]);

        return array_slice($entries, 0, self::MAX_AUDIT_ENTRIES);
    }

    /**
     * @return array<string, mixed>
     */
    private function readRaw(): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::FILE)) {
            return [];
        }

        $decoded = json_decode((string) $disk->get(self::FILE), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writeRaw(array $data): void
    {
        $disk = Storage::disk('local');
        $temporary = self::FILE.'.'.Str::uuid().'.tmp';

        if (! $disk->put($temporary, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) || ! $disk->move($temporary, self::FILE)) {
            $disk->delete($temporary);

            throw ValidationException::withMessages([
                'settings' => 'Pengaturan bot WhatsApp gagal disimpan.',
            ]);
        }
    }
}
