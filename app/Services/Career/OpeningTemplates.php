<?php

namespace App\Services\Career;

/** Titik awal lowongan per posisi. Semua isinya bisa diubah di penyusun formulir. */
class OpeningTemplates
{
    /** @return array<string, string> */
    public static function names(): array
    {
        return array_map(fn (array $template): string => $template['title'], self::all());
    }

    /** @return array<string, mixed>|null */
    public static function find(string $key): ?array
    {
        $template = self::all()[$key] ?? null;

        if ($template === null) {
            return null;
        }

        $template['type'] = 'Full time';
        $template['questions'] = array_map(fn (array $question, int $index): array => [
            'id' => 'q'.($index + 1),
            'type' => $question[0],
            'label' => $question[1],
            'required' => $question[2],
            'options' => $question[3] ?? [],
        ], $template['questions'], array_keys($template['questions']));

        return $template;
    }

    /** @return array<string, array<string, mixed>> */
    private static function all(): array
    {
        $shift = ['checks', 'Shift yang bisa kamu ambil', true, ['Pagi', 'Siang', 'Malam']];
        $start = ['date', 'Kapan bisa mulai bekerja?', true];

        return [
            'barista' => [
                'title' => 'Barista',
                'summary' => 'Menyeduh kopi dan menyambut tamu dari balik bar.',
                'description' => "Yang akan kamu kerjakan\n- Menyiapkan minuman sesuai resep\n- Menjaga bar tetap bersih dan siap pakai\n- Menyambut dan membantu tamu memilih menu\n\nYang kami cari\n- Senang bekerja dalam tim\n- Bersedia bekerja dengan sistem shift",
                'questions' => [
                    ['choice', 'Pengalaman sebagai barista', true, ['Belum pernah', 'Kurang dari 1 tahun', '1 sampai 2 tahun', 'Lebih dari 2 tahun']],
                    ['checks', 'Yang sudah kamu kuasai', false, ['Espresso', 'Latte art', 'Manual brew', 'Kalibrasi grinder']],
                    $shift, $start,
                    ['long', 'Ceritakan pengalamanmu melayani tamu', false],
                ],
            ],
            'kitchen' => [
                'title' => 'Kitchen',
                'summary' => 'Menyiapkan makanan yang konsisten dan rapi setiap hari.',
                'description' => "Yang akan kamu kerjakan\n- Menyiapkan bahan dan memasak sesuai resep\n- Menjaga kebersihan dapur dan alat\n- Mencatat stok bahan\n\nYang kami cari\n- Teliti dan bisa bekerja cepat\n- Bersedia bekerja dengan sistem shift",
                'questions' => [
                    ['choice', 'Pengalaman di dapur', true, ['Belum pernah', 'Kurang dari 1 tahun', '1 sampai 2 tahun', 'Lebih dari 2 tahun']],
                    ['checks', 'Bagian yang pernah kamu pegang', false, ['Prep', 'Hot kitchen', 'Pastry', 'Plating']],
                    $shift, $start,
                    ['short', 'Masakan yang paling kamu kuasai', false],
                ],
            ],
            'kasir' => [
                'title' => 'Kasir',
                'summary' => 'Menerima pesanan dan menutup hari dengan catatan yang pas.',
                'description' => "Yang akan kamu kerjakan\n- Menerima pesanan dan pembayaran\n- Membantu tamu memilih menu\n- Mencocokkan kas di akhir shift\n\nYang kami cari\n- Ramah dan teliti\n- Bersedia bekerja dengan sistem shift",
                'questions' => [
                    ['choice', 'Pengalaman sebagai kasir', true, ['Belum pernah', 'Kurang dari 1 tahun', '1 sampai 2 tahun', 'Lebih dari 2 tahun']],
                    ['short', 'Aplikasi kasir yang pernah kamu pakai', false],
                    $shift, $start,
                    ['long', 'Apa yang kamu lakukan saat antrean mulai panjang?', false],
                ],
            ],
        ];
    }
}
