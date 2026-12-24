<?php

namespace App\Services;

use App\Enums\InquiryType;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Support\Str;

/** Cek status lamaran dan pengajuan di halaman /status. */
class SubmissionStatusService
{
    public function handles(string $code): bool
    {
        return Str::startsWith($this->normalize($code), ['JOB-', 'PRO-', 'PAR-']);
    }

    /** Kode dan nomor WhatsApp harus sama-sama cocok. */
    public function findVerified(string $code, string $phone): JobApplication|Inquiry|null
    {
        $record = $this->findByCode($code);
        $phone = WaMeLink::normalizePhone($phone);

        return $record !== null && $phone !== '' && WaMeLink::normalizePhone($record->whatsapp) === $phone
            ? $record
            : null;
    }

    public function findFromSession(mixed $session): JobApplication|Inquiry|null
    {
        if (! is_array($session) || ! is_int($session['id'] ?? null) || ! is_string($session['code'] ?? null)) {
            return null;
        }

        $record = $this->findByCode($session['code']);

        return $record?->id === $session['id'] ? $record : null;
    }

    /**
     * Hanya isian yang boleh dilihat pengirim. Catatan tim, CV, dan jawaban tidak ikut.
     *
     * @return array{title: string, where: string, facts: array<string, string>}
     */
    public function summary(JobApplication|Inquiry $record): array
    {
        $sent = ['Dikirim' => $record->created_at->translatedFormat('j F Y')];

        if ($record instanceof JobApplication) {
            $place = $record->opening->placeName();

            return [
                'title' => $record->opening->title,
                'where' => $place,
                'facts' => ['Posisi' => $record->opening->title, 'Cabang' => $place] + $sent,
            ];
        }

        if ($record->type === InquiryType::Partnership) {
            return [
                'title' => $record->category,
                'where' => $record->organization,
                'facts' => ['Jenis kerja sama' => $record->category] + $sent,
            ];
        }

        $branch = $record->branch?->name ?? '-';

        return [
            'title' => $record->event_name,
            'where' => $branch,
            'facts' => array_filter([
                'Acara' => $record->event_name,
                'Tanggal acara' => $record->event_date?->translatedFormat('l, j F Y') ?? '-',
                'Cabang' => $branch,
                'Jam' => $record->bookedSessions(),
            ]) + $sent,
        ];
    }

    private function findByCode(string $code): JobApplication|Inquiry|null
    {
        $code = $this->normalize($code);

        return Str::startsWith($code, 'JOB-')
            ? JobApplication::query()->with('opening.branch')->where('code', $code)->first()
            : Inquiry::query()->with('branch')->where('code', $code)->first();
    }

    private function normalize(string $code): string
    {
        return Str::upper(trim($code));
    }
}
