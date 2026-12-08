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
     * Ambil data cabang utama dari database untuk footer publik tanpa query di Blade.
     *
     * @return array{title: string, address: string, hours: string, whatsapp_url: ?string}
     */
    private function resolveMainBranch(): array
    {
        $fallback = [
            'title' => 'Cabang Utama (Kusumanegara)',
            'address' => 'Jl. Kusumanegara No.11, Semaki, Kec. Umbulharjo, Kota Yogyakarta, DIY 55166',
            'hours' => 'Buka setiap hari · 07.00 – 00.00 WIB',
            'whatsapp_url' => null,
        ];

        try {
            $branch = Branch::query()
                ->where('name', 'like', '%Kusumanegara%')
                ->orderBy('id')
                ->first()
                ?? Branch::query()->orderBy('id')->first();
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
            ? 'https://wa.me/'.$waPhone.'?text='.rawurlencode('Halo '.$branch->name.', saya ingin menanyakan informasi cabang.')
            : null;

        return [
            'title' => $title,
            'address' => $branch->address ?: $fallback['address'],
            'hours' => $hours,
            'whatsapp_url' => $whatsappUrl,
        ];
    }
}
