<?php

namespace App\Enums;

enum InquiryType: string
{
    case Partnership = 'partnership';
    case Proposal = 'proposal';

    public function label(): string
    {
        return match ($this) {
            self::Partnership => 'Partnership',
            self::Proposal => 'Proposal',
        };
    }

    /**
     * Pilihan kategori yang tampil di form publik.
     *
     * @return array<string, string> nama => keterangan
     */
    public function categories(): array
    {
        return match ($this) {
            self::Partnership => [
                'Kolaborasi brand' => 'Menu, merchandise, atau kampanye bareng.',
                'Supplier' => 'Kopi, bahan baku, kemasan, atau peralatan.',
                'Lokasi' => 'Punya tempat yang cocok untuk Nabe.',
                'Lainnya' => 'Punya ide lain? Ceritakan saja.',
            ],
            self::Proposal => [
                'Acara komunitas' => '',
                'Acara kampus' => '',
                'Kelas atau workshop' => '',
                'Sponsorship' => '',
                'Perayaan atau gathering' => '',
                'Lainnya' => '',
            ],
        };
    }
}
