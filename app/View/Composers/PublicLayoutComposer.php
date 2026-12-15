<?php

namespace App\View\Composers;

use App\Models\Branch;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Database\QueryException;
use Illuminate\View\View;

class PublicLayoutComposer
{
    public function compose(View $view): void
    {
        $view->with('footerMainBranch', $this->resolveMainBranch());
    }

    /**
     * Ambil data cabang utama (Soragan) dari database untuk footer publik tanpa query di Blade.
     *
     * @return array{title: string, address: string, hours: string, whatsapp_url: ?string, whatsapp_display: ?string}
     */
    private function resolveMainBranch(): array
    {
        $fallback = [
            'title' => 'Cabang Utama (Soragan)',
            'address' => 'Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul 55184',
            'hours' => 'Buka setiap hari · 07.00 – 00.00 WIB',
            'whatsapp_url' => null,
            'whatsapp_display' => null,
        ];

        try {
            $branch = Branch::query()
                ->orderByRaw("CASE WHEN LOWER(name) LIKE '%soragan%' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();
        } catch (QueryException) {
            return $fallback;
        }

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
