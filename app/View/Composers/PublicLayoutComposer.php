<?php

namespace App\View\Composers;

use App\Models\Branch;
use App\Models\BranchClosure;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\View\View;

class PublicLayoutComposer
{
    public function compose(View $view): void
    {
        try {
            $branches = Branch::query()->orderBy('id')->get();
            $closedToday = BranchClosure::query()
                ->whereDate('date_from', '<=', today())
                ->whereDate('date_to', '>=', today())
                ->pluck('branch_id')->all();
        } catch (QueryException) {
            $branches = new Collection;
            $closedToday = [];
        }

        $now = now()->hour * 60 + now()->minute;
        $rows = $branches->map(fn (Branch $branch): array => [
            'name' => trim((string) preg_replace('/^Nabe Coffee\s*/i', '', (string) $branch->name)),
            'hours' => $branch->operatingHoursLabel(),
            'minutes' => $branch->operatingMinutes(),
            'closed_today' => in_array($branch->id, $closedToday, true),
            'open' => ! in_array($branch->id, $closedToday, true) && $this->isOpen($branch->operatingMinutes(), $now),
        ])->filter(fn (array $row): bool => $row['minutes'] !== null)->values();

        $view->with([
            'footerMainBranch' => $this->resolveMainBranch($branches),
            'footerBranches' => $rows,
            'footerClock' => now()->format('H.i'),
            'footerSky' => $this->sky($now),
        ]);
    }

    /** @param  array{0: int, 1: int}|null  $minutes */
    private function isOpen(?array $minutes, int $now): bool
    {
        // Setelah tengah malam, bandingkan juga dengan jam buka hari sebelumnya.
        return $minutes !== null
            && (($now >= $minutes[0] && $now < $minutes[1]) || $now + 1440 < $minutes[1]);
    }

    /** Batas jamnya sama dengan resources/js/motion/footer.js. */
    private function sky(int $now): string
    {
        return match (true) {
            $now < 300, $now >= 1095 => 'malam',
            $now < 600 => 'pagi',
            $now < 930 => 'siang',
            default => 'sore',
        };
    }

    /**
     * Ambil data cabang utama (Soragan) untuk footer publik tanpa query di Blade.
     *
     * @param  Collection<int, Branch>  $branches
     * @return array{title: string, address: string, hours: string, whatsapp_url: ?string, whatsapp_display: ?string}
     */
    private function resolveMainBranch(Collection $branches): array
    {
        $fallback = [
            'title' => 'Cabang Utama (Soragan)',
            'address' => 'Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul 55184',
            'hours' => 'Buka setiap hari · 07.00 – 00.00 WIB',
            'whatsapp_url' => null,
            'whatsapp_display' => null,
        ];

        $branch = $branches->first(fn (Branch $branch): bool => str_contains(strtolower((string) $branch->name), 'soragan'))
            ?? $branches->first();

        if (! $branch) {
            return $fallback;
        }

        $shortName = trim((string) preg_replace('/^Nabe Coffee\s*/i', '', (string) $branch->name));
        $title = $shortName !== '' ? "Cabang Utama ({$shortName})" : $fallback['title'];

        $opens = $branch->opens_at ? str_replace(':', '.', substr((string) $branch->opens_at, 0, 5)) : null;
        $closes = $branch->closes_at ? str_replace(':', '.', substr((string) $branch->closes_at, 0, 5)) : null;
        if ($closes === '23.59') {
            $closes = '00.00';
        }

        $hours = ($opens && $closes)
            ? "Buka setiap hari · {$opens} – {$closes} WIB"
            : $fallback['hours'];

        $waPhone = WaMeLink::normalizePhone((string) ($branch->admin_whatsapp ?? ''));
        $whatsappUrl = $waPhone !== ''
            ? WaMeLink::url($waPhone, 'Halo '.$branch->name.', saya ingin menanyakan informasi cabang.')
            : null;

        return [
            'title' => $title,
            'address' => $branch->address ?: $fallback['address'],
            'hours' => $hours,
            'whatsapp_url' => $whatsappUrl,
            'whatsapp_display' => $this->formatPhoneDisplay($waPhone),
        ];
    }

    private function formatPhoneDisplay(string $normalizedPhone): ?string
    {
        if ($normalizedPhone === '') {
            return null;
        }

        if (str_starts_with($normalizedPhone, '62') && strlen($normalizedPhone) > 6) {
            $local = substr($normalizedPhone, 2);
            $prefix = substr($local, 0, 3);
            $middle = substr($local, 3, 4);
            $tail = substr($local, 7);

            return '+62 '.trim("{$prefix}-{$middle}-{$tail}", '-');
        }

        return $normalizedPhone;
    }
}
