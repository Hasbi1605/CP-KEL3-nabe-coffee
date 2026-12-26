<?php

namespace App\Services\WhatsApp\Bot;

use App\Enums\ApplicationStatus;
use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lamaran, proposal, dan partnership di grup WhatsApp admin: melihat dan menandai
 * prosesnya. Menerima, menolak, CV, dan lampiran sengaja tetap di web, karena
 * pengirim langsung mendapat email setiap statusnya berubah.
 *
 * Partnership di web hanya untuk Owner, jadi di grup hanya nama dan jenisnya.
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
            ->whereIn('status', [InquiryStatus::New, InquiryStatus::Discussing])
            ->when($branch, fn (Builder $query) => $query->where('branch_id', $branch->id))
            ->latest()->latest('id')->get()->toBase();
    }

    /**
     * Yang bisa ditandai dengan perintah ini.
     *
     * @return Collection<int, JobApplication|Inquiry>
     */
    public function candidates(string $action): Collection
    {
        $lists = $action === BotCommand::DISCUSSING
            ? [BotCommand::PROPOSALS, BotCommand::PARTNERSHIPS]
            : [BotCommand::APPLICATIONS];

        return collect($lists)
            ->flatMap(fn (string $list): Collection => $this->open($list))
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
            $this->isPartnership($record) ? null : $this->when($record),
            $record->status->label().' · masuk '.$this->day($record->created_at),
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
                ...($this->isPartnership($record) ? [] : $this->facts($record)),
                'Masuk: '.$record->created_at->copy()->locale('id')->translatedFormat('l, j F Y'),
                $record->code,
            ]),
            $record instanceof JobApplication ? $this->answers($record) : null,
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
        $steps = $inDetail ? [] : ['*detail*'];
        foreach ([BotCommand::REVIEWED, BotCommand::INTERVIEW, BotCommand::DISCUSSING] as $action) {
            if ($this->canMove($record, $action)) {
                $steps[] = "*{$action}*";
            }
        }

        return $steps !== [] ? BotText::hint('Balas pesan ini: '.implode(', ', $steps)) : null;
    }

    /** @return list<string|null> */
    private function facts(JobApplication|Inquiry $record): array
    {
        $phone = WaMeLink::normalizePhone((string) $record->whatsapp);
        $contact = [
            $phone !== '' ? 'WA: +'.$phone : null,
            filled($record->email) ? 'Email: '.Str::squish($record->email) : null,
        ];

        if ($record instanceof JobApplication) {
            return $contact;
        }

        $sessions = $record->bookedSessions();

        return [
            ...$contact,
            'Dari: '.BotText::clean($record->organization, 100),
            'Jenis: '.$record->category,
            $this->when($record),
            $sessions !== '' ? 'Sudah dipesankan: '.$sessions : null,
            filled($record->facilities) ? 'Fasilitas: '.implode(', ', $record->facilities) : null,
            'Cerita: '.BotText::clean($record->message, 500),
        ];
    }

    private function answers(JobApplication $application): ?string
    {
        $rows = array_map(function (array $item): string {
            $answer = $item['answer'] ?? null;
            $text = match (true) {
                blank($answer) => '-',
                is_array($answer) => implode(', ', $answer),
                ($item['type'] ?? '') === 'date' => Carbon::parse($answer)->locale('id')->translatedFormat('j F Y'),
                default => (string) $answer,
            };

            $label = BotText::clean($item['label'] ?? '', 100);

            return $label.(str_ends_with($label, '?') ? ' ' : ': ').BotText::clean($text, 300);
        }, $application->answers ?? []);

        return $rows === [] ? null : "\n*Jawaban formulir*\n".BotText::tree($rows);
    }

    private function webNote(JobApplication|Inquiry $record): string
    {
        return match (true) {
            $record instanceof JobApplication => 'CV, terima, dan tolak lewat web',
            $this->isPartnership($record) => 'Kontak dan isinya dibuka Owner lewat web',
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

    private function when(JobApplication|Inquiry $record): string
    {
        return $record instanceof JobApplication
            ? $this->place($record)
            : $this->place($record).' · '.$this->day($record->event_date).($record->guests ? " · {$record->guests} orang" : '');
    }

    private function day(mixed $date): string
    {
        return $date?->copy()->locale('id')->translatedFormat('D, j M') ?? '-';
    }

    private function isPartnership(JobApplication|Inquiry $record): bool
    {
        return $record instanceof Inquiry && $record->type === InquiryType::Partnership;
    }

    /* ---------- Menandai ---------- */

    /** Status hanya boleh maju. Keputusan akhir dan pembetulan dilakukan di web. */
    public function canMove(JobApplication|Inquiry $record, string $action): bool
    {
        return match ($this->target($record, $action)) {
            ApplicationStatus::Reviewed => $record->status === ApplicationStatus::New,
            ApplicationStatus::Interview => in_array($record->status, [ApplicationStatus::New, ApplicationStatus::Reviewed], true),
            InquiryStatus::Discussing => $record->status === InquiryStatus::New,
            default => false,
        };
    }

    public function move(JobApplication|Inquiry $record, string $action): string
    {
        $target = $this->target($record, $action);
        $name = $this->name($record);
        $type = $this->type($record);

        if ($target === null) {
            return "*{$action}* tidak dipakai untuk {$type}.".(($hint = $this->hint($record)) !== null ? "\n{$hint}" : '');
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

    private function target(JobApplication|Inquiry $record, string $action): ApplicationStatus|InquiryStatus|null
    {
        return match (true) {
            $record instanceof JobApplication && $action === BotCommand::REVIEWED => ApplicationStatus::Reviewed,
            $record instanceof JobApplication && $action === BotCommand::INTERVIEW => ApplicationStatus::Interview,
            $record instanceof Inquiry && $action === BotCommand::DISCUSSING => InquiryStatus::Discussing,
            default => null,
        };
    }
}
