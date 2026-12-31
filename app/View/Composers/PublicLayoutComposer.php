<?php

namespace App\View\Composers;

use App\Models\Branch;
use App\Models\BranchClosure;
use App\Services\Branch\BranchCatalog;
use App\Services\Menu\HomepageContentService;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\View\View;

class PublicLayoutComposer
{
    public function __construct(
        private readonly HomepageContentService $content,
        private readonly BranchCatalog $branchCatalog,
    ) {}

    public function compose(View $view): void
    {
        $branches = $this->branchCatalog->all();

        try {
            $closedToday = BranchClosure::query()
                ->whereDate('date_from', '<=', today())
                ->whereDate('date_to', '>=', today())
                ->pluck('branch_id')->all();
        } catch (QueryException) {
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
     * Data cabang utama untuk footer publik tanpa query di Blade.
     *
     * @param  Collection<int, Branch>  $branches
     * @return array{title: string, address: ?string, hours: ?string, whatsapp_url: ?string, whatsapp_display: ?string}
     */
    private function resolveMainBranch(Collection $branches): array
    {
        $branch = $this->content->mainBranch($branches);

        if (! $branch) {
            return ['title' => 'Cabang Utama', 'address' => null, 'hours' => null, 'whatsapp_url' => null, 'whatsapp_display' => null];
        }

        $shortName = trim((string) preg_replace('/^Nabe Coffee\s*/i', '', (string) $branch->name));
        $title = $shortName !== '' ? "Cabang Utama ({$shortName})" : 'Cabang Utama';

        $hours = $branch->operatingHoursLabel();

        $waPhone = WaMeLink::normalizePhone((string) ($branch->admin_whatsapp ?? ''));
        $whatsappUrl = $waPhone !== ''
            ? WaMeLink::url($waPhone, 'Halo '.$branch->name.', saya ingin menanyakan informasi cabang.')
            : null;

        return [
            'title' => $title,
            'address' => $branch->address ?: null,
            'hours' => $hours !== null ? 'Buka setiap hari · '.str_replace('–', ' – ', $hours).' WIB' : null,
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
