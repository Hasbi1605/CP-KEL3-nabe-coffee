<?php

namespace App\Services\WhatsApp\Bot;

use App\Enums\ApplicationStatus;
use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\Reservation;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lamaran, proposal, dan partnership di grup WhatsApp admin. Grup ini dibaca semua
 * admin cabang, sedangkan lamaran dan partnership khusus Owner, jadi keduanya hanya
 * tampil sebagai nama, posisi atau jenisnya, dan tautan ke web.
 *
 * Keputusan akhir, CV, dan lampiran tetap di web, karena pengirim langsung mendapat
 * email setiap statusnya berubah.
 */
class SubmissionDesk
{
    private const NAME_LIMIT = 10;

    public function __construct(private readonly SubmissionCustomerNotifier $notifier) {}

    /* ---------- Mencari ---------- */

    public function byCode(string $code): JobApplication|Inquiry|null
    {
        $code = strtoupper(trim($code, ' .,;:!?*_`'));

        return str_starts_with($code, 'JOB-')
            ? JobApplication::query()->with('opening.branch')->where('code', $code)->first()
            : Inquiry::query()->with('branch')->where('code', $code)->first();
    }

    /**
     * Yang belum selesai diproses. Lowongan untuk semua cabang ikut muncul di tiap cabang.
     *
     * @return Collection<int, JobApplication|Inquiry>
     */
    public function open(string $list, ?Branch $branch = null): Collection
    {
        if ($list === BotCommand::APPLICATIONS) {
            return JobApplication::query()->with('opening.branch')
                ->whereIn('status', [ApplicationStatus::New, ApplicationStatus::Reviewed, ApplicationStatus::Interview])
                ->when($branch, fn (Builder $query) => $query->whereHas(
                    'opening',
                    fn (Builder $opening) => $opening->where(fn (Builder $place) => $place->whereNull('branch_id')->orWhere('branch_id', $branch->id)),
                ))
                ->latest()->latest('id')->get()->toBase();
        }

        return Inquiry::query()->with('branch')
            ->where('type', $list === BotCommand::PROPOSALS ? InquiryType::Proposal : InquiryType::Partnership)
            ->where(fn (Builder $query) => $query
                ->whereIn('status', [InquiryStatus::New, InquiryStatus::Discussing])
                ->when($list === BotCommand::PROPOSALS, fn (Builder $query) => $query->orWhere(fn (Builder $approved) => $this->unbooked($approved))))
            ->when($branch, fn (Builder $query) => $query->where('branch_id', $branch->id))
            ->latest()->latest('id')->get()->toBase();
    }

    /** Proposal yang disetujui, tetapi tempatnya belum dipesankan, jadi belum ada di daftar reservasi. */
    private function unbooked(Builder $query): Builder
    {
        return $query->where('status', InquiryStatus::Approved)
            ->whereNotNull('branch_id')
            ->whereDate('event_date', '>=', today())
            ->whereDoesntHave('activeReservations');
    }

    private function needsBooking(JobApplication|Inquiry $record): bool
    {
        return $this->isProposal($record) && $record->status === InquiryStatus::Approved
            && $this->unbooked(Inquiry::query()->whereKey($record->getKey()))->exists();
    }

    /** Ada acara mendatang yang proposalnya disetujui dan tempatnya sudah dipesankan. */
    public function hasBookedProposal(?Branch $branch): bool
    {
        return Reservation::query()
            ->whereNotNull('inquiry_id')
            ->whereIn('status', ReservationStatus::active())
            ->whereDate('reservation_date', '>=', today())
            ->when($branch, fn (Builder $query) => $query->where('branch_id', $branch->id))
            ->exists();
    }

    /**
     * Yang bisa ditandai dengan perintah ini.
     *
     * @return Collection<int, Inquiry>
     */
    public function candidates(string $action): Collection
    {
        return $this->open(BotCommand::PROPOSALS)
            ->filter(fn (JobApplication|Inquiry $record): bool => $this->canMove($record, $action))
            ->values();
    }

    /** @return Collection<int, JobApplication|Inquiry> */
    public function byName(string $name, string $action): Collection
    {
        $needle = mb_strtolower(trim($name));
        if (mb_strlen($needle) < 3) {
            return collect();
        }

        $records = $action === BotCommand::DETAIL
            ? JobApplication::query()->with('opening.branch')->latest()->latest('id')->get()->toBase()
                ->concat(Inquiry::query()->with('branch')->latest()->latest('id')->get())
            : $this->candidates($action);

        return $records->filter(fn (JobApplication|Inquiry $record): bool => preg_match(
            '/(?<!\pL)'.preg_quote($needle, '/').'/u',
            mb_strtolower($record->name),
        ) === 1)->take(self::NAME_LIMIT)->values();
    }

    /** Jumlah yang belum dibaca untuk ringkasan pagi, misalnya "2 lamaran, 1 proposal". */
    public function unreadSummary(): string
    {
        $inquiries = Inquiry::query()->where('status', InquiryStatus::New);

        return collect([
            'lamaran' => JobApplication::query()->where('status', ApplicationStatus::New)->count(),
            'proposal' => (clone $inquiries)->where('type', InquiryType::Proposal)->count(),
            'partnership' => (clone $inquiries)->where('type', InquiryType::Partnership)->count(),
        ])->filter()->map(fn (int $count, string $label): string => "*{$count}* {$label}")->implode(', ');
    }

    /* ---------- Menampilkan ---------- */

    public function item(int $number, JobApplication|Inquiry $record): string
    {
        return BotText::item($number, $this->name($record).' · '.$this->topic($record), [
            $record instanceof JobApplication ? $this->place($record) : ($this->isProposal($record) ? $this->when($record) : null),
            $record->status->label().($this->needsBooking($record) ? ' · tempat belum dipesan' : ' · masuk '.$this->day($record->created_at)),
        ], $record->code);
    }

    public function detail(JobApplication|Inquiry $record): string
    {
        return implode("\n", array_filter([
            BotText::header('DETAIL '.Str::upper($this->type($record)), $this->place($record), '📄'),
            $this->name($record),
            $this->topic($record),
            '',
            BotText::tree([
                'Status: *'.$record->status->label().'*',
                ...($this->isProposal($record) ? $this->proposalFacts($record) : []),
                'Masuk: '.$record->created_at->copy()->locale('id')->translatedFormat('l, j F Y'),
                $record->code,
            ]),
            "\n".$this->webNote($record).":\n".$record->adminUrl(),
            $this->hint($record, inDetail: true),
        ], fn (?string $line): bool => $line !== null));
    }

    /** Kabar otomatis saat ada kiriman baru, tanpa kontak dan isi formulir. */
    public function announcement(JobApplication|Inquiry $record): string
    {
        return implode("\n", array_filter([
            BotText::header(Str::upper($this->type($record)).' BARU', $this->place($record), '📬'),
            $this->name($record),
            BotText::tree([
                ($record instanceof JobApplication ? 'Posisi: ' : 'Tentang: ').$this->topic($record),
                $record->code,
            ]),
            $record->adminUrl(),
            $this->hint($record),
        ]));
    }

    public function question(JobApplication|Inquiry $record, string $action): string
    {
        return '❓ Tandai '.$this->type($record).' '.$this->name($record).' sebagai *'.$this->target($record, $action)?->label()."*?\n"
            .BotText::tree([$this->topic($record), $record->code])."\n"
            .BotText::hint('Pengirimnya akan dapat email. Balas *ya* atau *tidak*');
    }

    /** Jawaban untuk perintah reservasi yang dipakai pada kiriman ini. */
    public function refuse(JobApplication|Inquiry $record, string $action): string
    {
        $type = $this->type($record);

        return in_array($action, [BotCommand::CONFIRM, BotCommand::CANCEL], true)
            ? "Terima atau tolak {$type} ".$this->name($record)." lewat web, karena pengirimnya langsung dapat email:\n".$record->adminUrl()
            : "*{$action}* hanya untuk reservasi.".(($hint = $this->hint($record)) !== null ? "\n{$hint}" : '');
    }

    private function hint(JobApplication|Inquiry $record, bool $inDetail = false): ?string
    {
        // Rincian lamaran di grup hampir sama dengan kabarnya, jadi tidak ditawarkan.
        $steps = $inDetail || $record instanceof JobApplication ? [] : ['*detail*'];
        if ($this->canMove($record, BotCommand::DISCUSSING)) {
            $steps[] = '*'.BotCommand::DISCUSSING.'*';
        }

        return $steps !== [] ? BotText::hint('Balas pesan ini: '.implode(', ', $steps)) : null;
    }

    /** @return list<string|null> */
    private function proposalFacts(Inquiry $proposal): array
    {
        $phone = WaMeLink::normalizePhone((string) $proposal->whatsapp);
        $sessions = $proposal->bookedSessions();

        return [
            $phone !== '' ? 'WA: +'.$phone : null,
            filled($proposal->email) ? 'Email: '.Str::squish($proposal->email) : null,
            'Dari: '.BotText::clean($proposal->organization, 100),
            'Jenis: '.$proposal->category,
            $this->when($proposal),
            $sessions !== '' ? 'Sudah dipesankan: '.$sessions : null,
            filled($proposal->facilities) ? 'Fasilitas: '.implode(', ', $proposal->facilities) : null,
            'Cerita: '.BotText::clean($proposal->message, 500),
        ];
    }

    private function webNote(JobApplication|Inquiry $record): string
    {
        return match (true) {
            $record instanceof JobApplication => 'Kontak, CV, dan jawabannya dibuka Owner lewat web',
            ! $this->isProposal($record) => 'Kontak, isi, dan statusnya diurus Owner lewat web',
            $this->needsBooking($record) => 'Pilih sesi dan pesan tempatnya lewat web',
            filled($record->attachment) => 'Lampiran, setujui, dan tolak lewat web',
            default => 'Setujui dan tolak lewat web',
        };
    }

    private function name(JobApplication|Inquiry $record): string
    {
        return '*'.BotText::clean($record->name, 60).'*';
    }

    private function topic(JobApplication|Inquiry $record): string
    {
        return BotText::clean($record instanceof JobApplication ? $record->opening?->title : ($record->event_name ?? $record->category), 100);
    }

    private function type(JobApplication|Inquiry $record): string
    {
        return $record instanceof JobApplication ? 'lamaran' : Str::lower($record->type->label());
    }

    private function place(JobApplication|Inquiry $record): string
    {
        $branch = $record instanceof JobApplication ? $record->opening?->branch : $record->branch;

        return $branch !== null ? BotText::branch($branch->name) : 'Semua cabang';
    }

    private function when(Inquiry $proposal): string
    {
        return $this->place($proposal).' · '.$this->day($proposal->event_date).($proposal->guests ? " · {$proposal->guests} orang" : '');
    }

    private function day(mixed $date): string
    {
        return $date?->copy()->locale('id')->translatedFormat('D, j M') ?? '-';
    }

    private function isProposal(JobApplication|Inquiry $record): bool
    {
        return $record instanceof Inquiry && $record->type === InquiryType::Proposal;
    }

    /* ---------- Menandai ---------- */

    /** Status hanya boleh maju. Keputusan akhir dan pembetulan dilakukan di web. */
    public function canMove(JobApplication|Inquiry $record, string $action): bool
    {
        return $this->target($record, $action) !== null && $record->status === InquiryStatus::New;
    }

    public function move(JobApplication|Inquiry $record, string $action): string
    {
        $target = $this->target($record, $action);
        $name = $this->name($record);
        $type = $this->type($record);

        if ($target === null) {
            return "*{$action}* hanya untuk proposal. Status {$type} diurus Owner lewat web:\n".$record->adminUrl();
        }

        if ($record->status === $target) {
            return 'ℹ️ '.Str::ucfirst($type)." {$name} sudah berstatus {$target->label()}.";
        }

        $previous = $record->status;

        // Syarat status lama ikut di query, supaya dua admin yang bersamaan tidak mengirim dua email.
        $moved = $this->canMove($record, $action)
            && $record->newQuery()->whereKey($record->getKey())->where('status', $previous)->update(['status' => $target]) === 1;

        if (! $moved) {
            return '⚠️ '.Str::ucfirst($type)." {$name} sudah berstatus {$record->refresh()->status->label()}. Kalau perlu dibetulkan, ubah lewat web:\n".$record->adminUrl();
        }

        $this->notifier->sendStatusUpdated($record->refresh(), $previous->value);

        return '✅ '.Str::ucfirst($type)." {$name} ditandai *{$target->label()}*.\n"
            .BotText::tree([$this->topic($record), $record->code])."\n"
            .BotText::hint(filter_var(trim((string) $record->email), FILTER_VALIDATE_EMAIL) !== false
                ? 'Kabar status dikirim ke email pengirim.'
                : 'Email pengirim tidak valid, jadi kabarnya tidak terkirim.');
    }

    private function target(JobApplication|Inquiry $record, string $action): ?InquiryStatus
    {
        return $this->isProposal($record) && $action === BotCommand::DISCUSSING ? InquiryStatus::Discussing : null;
    }
}
