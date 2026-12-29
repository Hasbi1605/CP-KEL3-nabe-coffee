<?php

namespace App\Services\WhatsApp;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationNotice;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use App\Services\Security\SecurityAuditLogger;
use App\Services\WhatsApp\Bot\BotCommand;
use App\Services\WhatsApp\Bot\BotText;
use App\Services\WhatsApp\Bot\CommandParser;
use App\Services\WhatsApp\Bot\DateReader;
use App\Services\WhatsApp\Bot\QuotaBoard;
use App\Services\WhatsApp\Bot\ReservationPicker;
use App\Services\WhatsApp\Bot\SubmissionDesk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Menjalankan perintah admin dari satu grup WhatsApp lintas cabang.
 *
 * Perintah ditulis seperti bicara biasa ("konfirmasi 2", "besok demangan") atau
 * sebagai balasan pesan bot. Grup yang sama dipakai mengobrol, jadi pesan tanpa
 * "/" yang tidak jelas maksudnya didiamkan.
 */
class WhatsAppGroupCommandHandler
{
    public const UNKNOWN_COMMAND_REPLY = 'Perintah tidak dikenali. Ketik *bantuan* untuk melihat yang bisa dilakukan.';

    private const LIST_LIMIT = 40;

    private const UPCOMING_LIMIT = 15;

    private const CHOICE_LIMIT = 10;

    private const ANSWER_MINUTES = 5;

    private const YES = ['ya', 'y', 'iya', 'iyaa', 'yes', 'yoi', 'ok', 'oke', 'betul', 'benar', 'lanjut'];

    private const NO = ['tidak', 'tdk', 'ga', 'gak', 'nggak', 'enggak', 'no', 'jangan', 'gajadi', 'urung'];

    private string $group = '';

    private string $sender = '';

    private ?string $senderName = null;

    /** @var array{single: string|null, list: array<int, string>} */
    private array $quote = ['single' => null, 'list' => []];

    public function __construct(
        private readonly CommandParser $parser,
        private readonly ReservationPicker $picker,
        private readonly SubmissionDesk $submissions,
    ) {}

    /**
     * @param  string|null  $quoted  isi pesan yang dibalas admin, kalau ada
     * @param  string|null  $sender  pengirim, supaya jawaban "ya" admin lain tidak tertukar
     * @param  string|null  $senderName  nama tampilan (pushName) pengirim untuk jejak audit
     * @return array{handled: bool, reply: string|null}
     */
    public function handle(string $groupJid, string $text, ?string $quoted = null, ?string $sender = null, ?string $senderName = null): array
    {
        $configuredGroup = app(WhatsAppBotSettingsService::class)->adminGroupJid();
        if ($configuredGroup === '' || trim($groupJid) !== $configuredGroup) {
            return ['handled' => false, 'reply' => null];
        }

        $this->group = $configuredGroup;
        $this->sender = (string) $sender;
        $this->senderName = is_string($senderName) && trim($senderName) !== '' ? trim($senderName) : null;
        $this->quote = $this->picker->fromQuote($quoted);

        $reply = $this->answer($text, $quoted) ?? $this->run($text, $quoted);

        return ['handled' => $reply !== null, 'reply' => $reply];
    }

    private function run(string $text, ?string $quoted): ?string
    {
        $toPerson = filled($quoted) && ! $this->quotesBot((string) $quoted);
        $command = $this->parser->parse($text);

        if ($command === null) {
            $number = CommandParser::listNumber($text);

            return match (true) {
                str_starts_with(trim($text), '/') => self::UNKNOWN_COMMAND_REPLY,
                // Membalas daftar dengan angkanya saja berarti minta rinciannya.
                $number !== null && isset($this->quote['list'][$number]) => $this->act(new BotCommand(BotCommand::DETAIL, [(string) $number])),
                default => null,
            };
        }

        // "besok" atau "batal" sebagai jawaban ke pesan orang lain bukan perintah.
        if ($toPerson && ! $command->slash && ($command->isList() || $command->words === [])) {
            return null;
        }

        if ($command->isList() && $command->casual && $command->words === [] && ! $command->slash) {
            return null;
        }

        if ($command->isList() || $command->name === BotCommand::HELP) {
            if ($command->name === BotCommand::HELP) {
                return $command->slash || $command->words === [] ? $this->help() : null;
            }

            return match (true) {
                $command->isSubmissionList() => $this->submissionList($command),
                $command->name === BotCommand::QUOTA => $this->quota($command),
                default => $this->list($command),
            };
        }

        return $this->act($command);
    }

    private function quotesBot(string $quoted): bool
    {
        return $this->quote['single'] !== null || $this->quote['list'] !== [] || str_contains($quoted, '╭');
    }

    /* ---------- Memilih reservasi ---------- */

    private function act(BotCommand $command): ?string
    {
        $words = $command->words;
        $first = $words[0] ?? '';
        $number = CommandParser::listNumber($first);

        // 1. Kode lengkap selalu menang.
        if (CommandParser::isCode($first)) {
            $record = $this->byCode($first);
            $asked = BotText::clean($first, 40);

            return match (true) {
                $record !== null => $this->performOn($command, $record, array_slice($words, 1), sure: true),
                CommandParser::isSubmissionCode($first) => "{$asked} tidak ditemukan. Periksa kodenya, atau ketik *lamaran*, *proposal*, atau *partnership*.",
                default => "Reservasi {$asked} tidak ditemukan. Periksa kodenya, atau ketik *reservasi* untuk memilih dari daftar.",
            };
        }

        // 2. Membalas pesan yang isinya satu reservasi atau satu kiriman.
        if ($this->quote['single'] !== null && ! ($number !== null && isset($this->quote['list'][$number]))) {
            $record = $this->byCode($this->quote['single']);

            return $record === null ? null : $this->performOn($command, $record, $words, sure: true);
        }

        if ($words === []) {
            return $this->askWhich($command);
        }

        // 3. Nomor di daftar yang dibalas, atau di daftar terakhir.
        if ($number !== null) {
            $quoted = $this->quote['list'] !== [];
            $last = $this->picker->lastList($this->group);
            $list = $quoted ? $this->quote['list'] : $last['codes'];
            $record = isset($list[$number]) ? $this->byCode($list[$number]) : null;

            if ($record !== null) {
                $listed = $last['sender'] === $this->sender && (! $command->casual || $command->isSubmissionAction());

                return $this->performOn($command, $record, array_slice($words, 1), sure: $quoted, listed: $listed);
            }

            return $command->slash || ($command->exact && ! $command->casual && count($words) === 1)
                ? "Nomor {$number} tidak ada di daftar terakhir. Minta daftarnya dulu, misalnya *reservasi* atau *lamaran*, lalu pilih nomornya."
                : null;
        }

        // "dp 100rb" saja: nominalnya sudah jelas, reservasinya belum. "dp 0003" adalah kode, bukan nominal.
        if ($command->isMoney() && ! str_starts_with($first, '0') && $this->parseNominal($command->text()) !== null) {
            return $this->askWhich($command);
        }

        // Tamu yang jadwalnya sudah lewat masih perlu dilihat atau dicatat kehadirannya.
        $withPast = in_array($command->name, [BotCommand::DETAIL, BotCommand::CHECK_IN, BotCommand::NO_SHOW], true);

        // 4. Akhiran kode reservasi: 3-4 angka lama (mis. 0003) atau 6 karakter acak baru.
        if (preg_match('/^\d{3,4}$/', $first) === 1) {
            return $this->fromMatches($command, $this->picker->byCodeEnding($first, $withPast), array_slice($words, 1), $first);
        }

        if (preg_match('/^[A-HJ-NP-Z2-9]{6}$/i', $first) === 1) {
            $codeMatches = $this->picker->byCodeEnding($first, $withPast);
            if ($codeMatches->isNotEmpty()) {
                return $this->fromMatches($command, $codeMatches, array_slice($words, 1), $first);
            }

            if (preg_match('/\d/', $first) === 1) {
                return $this->fromMatches($command, $codeMatches, array_slice($words, 1), $first);
            }
        }

        // 5. Nama pelanggan. Alasan batal dan nominal DP ditulis setelah satu kata nama.
        $takesTail = $command->takesTail();
        $name = $takesTail ? $first : implode(' ', $words);

        $matches = $command->isSubmissionAction() ? collect() : $this->picker->byName($name, $withPast)->toBase();

        if ($command->isSubmissionAction() || $command->name === BotCommand::DETAIL) {
            $matches = $matches->concat($this->submissions->byName($name, $command->name));
        }

        return $this->fromMatches($command, $matches, $takesTail ? array_slice($words, 1) : [], $name);
    }

    /**
     * @param  Collection<int, Reservation|JobApplication|Inquiry>  $matches
     * @param  list<string>  $tail
     */
    private function fromMatches(BotCommand $command, Collection $matches, array $tail, string $asked): ?string
    {
        if ($matches->isEmpty()) {
            return $command->slash
                ? '"'.BotText::clean($asked, 40).'" tidak ditemukan. Ketik *'.($command->isSubmissionAction() ? BotCommand::PROPOSALS : BotCommand::RESERVATIONS).'* untuk memilih dari daftar.'
                : null;
        }

        if ($matches->count() === 1) {
            return $this->performOn($command, $matches->first(), $tail, sure: false);
        }

        return $this->choose($command->with($tail), $matches, 'YANG MANA?', '🔎');
    }

    /** Perintah tanpa menyebut reservasinya. */
    private function askWhich(BotCommand $command): ?string
    {
        if ($command->casual && ! $command->slash) {
            return null;
        }

        if ($command->isSubmissionAction()) {
            $candidates = $this->submissions->candidates($command->name)->take(10);

            return $candidates->isEmpty()
                ? "Tidak ada yang bisa ditandai *{$command->name}* sekarang."
                : $this->choose($command, $candidates, Str::upper($command->name).' YANG MANA?', '🔎');
        }

        $upcoming = Reservation::query()->whereDate('reservations.reservation_date', '>=', today());
        $candidates = $this->ordered(match ($command->name) {
            BotCommand::CHECK_IN => Reservation::query()
                ->where('reservations.status', ReservationStatus::Confirmed)
                ->whereDate('reservations.reservation_date', today()),
            BotCommand::NO_SHOW => Reservation::query()
                ->where('reservations.status', ReservationStatus::Confirmed)
                ->whereDate('reservations.reservation_date', '<=', today())
                ->reorder()->orderByDesc('reservations.reservation_date'),
            BotCommand::CONFIRM => Reservation::query()->needsAction(),
            BotCommand::PAID => $upcoming
                ->whereIn('reservations.status', ReservationStatus::active())
                ->whereHas('payment', fn (Builder $query) => $query->whereIn('status', [PaymentStatus::AwaitingConfirmation, PaymentStatus::DownPaymentReceived])),
            BotCommand::DOWN_PAYMENT => $upcoming
                ->whereIn('reservations.status', ReservationStatus::active())
                ->whereDoesntHave('payment', fn (Builder $query) => $query->whereIn('status', [PaymentStatus::DownPaymentReceived, PaymentStatus::PaidInFull])),
            default => $upcoming->whereIn('reservations.status', ReservationStatus::active()),
        })->limit(self::CHOICE_LIMIT)->get()->filter(fn (Reservation $r): bool => $command->name !== BotCommand::NO_SHOW || $r->hasStarted())->values();

        if ($candidates->isEmpty()) {
            return "Reservasi yang mana? Balas pesan reservasinya dengan *{$command->name}*, atau tulis nama pelanggannya.";
        }

        return $this->choose($command, $candidates, Str::upper($command->name).' YANG MANA?', '🔎');
    }

    /** @param  Collection<int, Reservation|JobApplication|Inquiry>  $records */
    private function choose(BotCommand $command, Collection $records, string $title, string $icon): string
    {
        $items = $this->items($records, fn (Reservation $r): string => BotText::date($r).' · ');
        $this->expectNumber($command->name, $command->words);

        return BotText::header($title, null, $icon)."\n\n{$items}\n\n".BotText::hint('Balas dengan nomornya saja'.($records->count() >= self::CHOICE_LIMIT ? ", atau tulis namanya: *{$command->name} radit*" : ''));
    }

    private function byCode(string $code): Reservation|JobApplication|Inquiry|null
    {
        return CommandParser::isSubmissionCode($code) ? $this->submissions->byCode($code) : $this->picker->byCode($code);
    }

    /** @param  list<string>  $tail */
    private function performOn(BotCommand $command, Reservation|JobApplication|Inquiry $record, array $tail, bool $sure, bool $listed = false): ?string
    {
        return $record instanceof Reservation
            ? $this->perform($command, $record, $tail, $sure, $listed)
            : $this->performSubmission($command, $record, $tail, $sure, $listed);
    }

    /** @param  list<string>  $tail */
    private function performSubmission(BotCommand $command, JobApplication|Inquiry $record, array $tail, bool $sure, bool $listed): ?string
    {
        // Hanya "tolak" yang wajar diikuti alasan. Selain itu, sisa kata berarti sedang mengobrol.
        if ($tail !== [] && ! $command->slash && $command->name !== BotCommand::CANCEL) {
            return null;
        }

        if ($command->name === BotCommand::DETAIL) {
            return $this->submissions->detail($record);
        }

        if (! $command->isSubmissionAction()) {
            return $this->submissions->refuse($record, $command->name);
        }

        // Pengirimnya langsung dapat email, jadi pilihan yang masih tebakan ditanyakan dulu.
        if ((! $command->exact || (! $sure && ! $listed)) && $this->submissions->canMove($record, $command->name)) {
            $this->remember(['ask' => 'yes', 'command' => $command->name, 'code' => $record->code, 'text' => '']);

            return $this->submissions->question($record, $command->name);
        }

        $previousStatus = $record->status->value;
        $reply = $this->submissions->move($record, $command->name);
        $updatedStatus = $record->fresh()?->status->value;

        if ($updatedStatus !== null && $updatedStatus !== $previousStatus) {
            $this->recordWaMutation('wa_bot.submission_'.$command->name, [
                'target_code' => $record->code,
                'target_type' => $record instanceof Inquiry ? 'inquiry' : 'job_application',
                'branch_id' => $record instanceof Inquiry ? $record->branch_id : $record->opening?->branch_id,
                'previous_status' => $previousStatus,
                'new_status' => $updatedStatus,
            ]);
        }

        return $reply;
    }

    /**
     * @param  list<string>  $tail
     * @param  bool  $sure  admin menunjuk reservasinya langsung (kode atau balasan)
     * @param  bool  $listed  nomor dari daftar terakhir yang dia minta sendiri
     */
    private function perform(BotCommand $command, Reservation $reservation, array $tail, bool $sure, bool $listed = false): ?string
    {
        $text = trim(implode(' ', $tail));

        // "konfirmasi 2 orang" atau "terima ya kabarnya" adalah obrolan, bukan perintah.
        if ($text !== '' && ! $command->takesTail() && ! $command->slash) {
            return null;
        }

        if ($command->isMoney() && $text !== '' && ! $command->slash && preg_match('/\d/', $text) !== 1) {
            return null;
        }

        if ($command->isSubmissionAction()) {
            return "*{$command->name}* hanya untuk proposal.";
        }

        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items.menu', 'payment']);

        // Batal, check-in, dan tidak datang tidak bisa diurungkan. Kalau pilihannya masih tebakan, tanya dulu.
        $final = in_array($command->name, [BotCommand::CANCEL, BotCommand::CHECK_IN, BotCommand::NO_SHOW], true);
        $guessed = $final ? (! $sure || ! $command->exact) : (! $sure && ! $listed);

        if ($command->name !== BotCommand::DETAIL && $guessed && $this->canStill($command->name, $reservation)) {
            return $this->askSure($command->name, $reservation, $text);
        }

        return $this->execute($command->name, $reservation, $text);
    }

    private function execute(string $name, Reservation $reservation, string $text): string
    {
        return match ($name) {
            BotCommand::DETAIL => $this->detail($reservation),
            BotCommand::CONFIRM => $this->confirm($reservation),
            BotCommand::CANCEL => $this->cancel($reservation, $text),
            BotCommand::CHECK_IN => $this->checkIn($reservation),
            BotCommand::NO_SHOW => $this->noShow($reservation),
            BotCommand::DOWN_PAYMENT => $this->markPayment($reservation, $text, PaymentStatus::DownPaymentReceived),
            BotCommand::PAID => $this->markPayment($reservation, $text, PaymentStatus::PaidInFull),
        };
    }

    private function canStill(string $name, Reservation $reservation): bool
    {
        return match ($name) {
            BotCommand::CONFIRM => $reservation->status->canTransitionTo(ReservationStatus::Confirmed),
            // Sama dengan tombol di web: tamu terkonfirmasi yang jamnya sudah lewat dicatat "tidak datang", bukan batal.
            BotCommand::CANCEL => $reservation->status->canTransitionTo(ReservationStatus::Canceled) && ! $this->canStill(BotCommand::NO_SHOW, $reservation),
            BotCommand::CHECK_IN => $reservation->canCheckIn(),
            BotCommand::NO_SHOW => $reservation->status === ReservationStatus::Confirmed && $reservation->hasStarted(),
            default => true,
        };
    }

    /** Langkah yang wajar ditawarkan sekarang, lebih sempit dari yang masih boleh dijalankan. */
    private function offers(string $name, Reservation $reservation): bool
    {
        return match ($name) {
            BotCommand::DOWN_PAYMENT => in_array($reservation->status->value, ReservationStatus::active(), true)
                && $reservation->payment?->status === PaymentStatus::AwaitingConfirmation,
            BotCommand::PAID => $reservation->status !== ReservationStatus::Canceled
                && in_array($reservation->payment?->status, [PaymentStatus::AwaitingConfirmation, PaymentStatus::DownPaymentReceived], true),
            default => $this->canStill($name, $reservation),
        };
    }

    /* ---------- Tanya jawab ---------- */

    private function askSure(string $name, Reservation $reservation, string $text): string
    {
        $this->remember(['ask' => 'yes', 'command' => $name, 'code' => $reservation->reservation_code, 'text' => $text]);

        $question = match ($name) {
            BotCommand::CANCEL => 'Batalkan reservasi '.BotText::name($reservation).'?',
            BotCommand::CHECK_IN => 'Catat '.BotText::name($reservation).' sudah hadir?',
            BotCommand::NO_SHOW => 'Catat '.BotText::name($reservation).' tidak datang?',
            BotCommand::DOWN_PAYMENT => 'Tandai DP '.BotText::name($reservation).' sudah diterima?',
            BotCommand::PAID => 'Tandai '.BotText::name($reservation).' sudah lunas?',
            default => 'Konfirmasi reservasi '.BotText::name($reservation).'?',
        };

        return "❓ {$question}\n".BotText::tree([
            ...$this->facts($reservation),
            $name === BotCommand::CANCEL && $text !== '' ? 'Alasan: '.BotText::clean($text) : null,
            in_array($name, BotCommand::MONEY, true) && $text !== '' ? 'Nominal: '.BotText::clean($text, 40) : null,
            $reservation->reservation_code,
        ])."\n".BotText::hint('Balas *ya* atau *tidak*');
    }

    /** Jawaban atas pertanyaan bot sebelumnya, atau null bila pesan ini bukan jawaban. */
    private function answer(string $text, ?string $quoted): ?string
    {
        $state = Cache::get($this->stateKey());
        if (! is_array($state) || (filled($quoted) && ! $this->quotesBot((string) $quoted))) {
            return null;
        }

        $word = CommandParser::normalize((string) preg_replace('/\bga(?:k)?\s+jadi\b/iu', 'gajadi', trim($text)));

        if ($state['ask'] === 'number') {
            $number = CommandParser::listNumber($text);
            $list = $this->quote['list'] !== [] ? $this->quote['list'] : $state['codes'];
            $record = $number !== null && isset($list[$number]) ? $this->byCode($list[$number]) : null;

            if ($record === null) {
                return null;
            }

            // Setelah melihat daftar, admin boleh membuka beberapa rincian berturut-turut.
            if ($state['command'] !== BotCommand::DETAIL) {
                Cache::forget($this->stateKey());
            }

            // Pilihannya sudah ditunjuk sendiri oleh admin, jadi tidak perlu ditanya lagi.
            return $this->performOn(new BotCommand($state['command'], [], slash: true), $record, $state['words'], sure: true);
        }

        if (in_array($word, self::NO, true)) {
            Cache::forget($this->stateKey());

            return 'Oke, tidak jadi. Tidak ada yang diubah.';
        }

        // "batal" saat ditanya bisa berarti dua hal, jadi pertanyaannya diulang.
        $repeated = $word === BotCommand::CANCEL;
        if (! $repeated && ! in_array($word, self::YES, true)) {
            return null;
        }

        // Diambil sekaligus dihapus, supaya dua jawaban "ya" tidak menjalankannya dua kali.
        $state = Cache::pull($this->stateKey());
        $reservation = is_array($state) ? $this->byCode($state['code']) : null;
        if ($reservation === null) {
            return null;
        }

        if (! $reservation instanceof Reservation) {
            return $this->performSubmission(new BotCommand($state['command'], slash: true, exact: ! $repeated), $reservation, [], sure: true, listed: false);
        }

        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items.menu', 'payment']);

        return $repeated
            ? $this->askSure($state['command'], $reservation, $state['text'])
            : $this->execute($state['command'], $reservation, $state['text']);
    }

    /**
     * Angka berikutnya dari admin ini memilih dari daftar yang baru dikirim. Kodenya ikut
     * disimpan karena admin lain bisa meminta daftar baru sebelum yang ini dijawab.
     *
     * @param  list<string>  $words
     */
    private function expectNumber(string $command, array $words = []): void
    {
        $this->remember([
            'ask' => 'number',
            'command' => $command,
            'words' => $words,
            'codes' => $this->picker->lastList($this->group)['codes'],
        ]);
    }

    /** Daftar terbaru kosong, jadi nomor tidak boleh lagi menunjuk ke daftar sebelumnya. */
    private function forgetNumbers(): void
    {
        $this->picker->rememberList($this->group, [], $this->sender);
        Cache::forget($this->stateKey());
    }

    /** @param  array<string, mixed>  $state */
    private function remember(array $state): void
    {
        Cache::put($this->stateKey(), $state, now()->addMinutes(self::ANSWER_MINUTES));
    }

    private function stateKey(): string
    {
        return 'wa-bot:ask:'.sha1($this->group.'|'.$this->sender);
    }

    /* ---------- Daftar ---------- */

    private function list(BotCommand $command): ?string
    {
        $today = now('Asia/Jakarta')->startOfDay();
        $asked = $command->name === BotCommand::RESERVATIONS ? DateReader::read($command->text(), $today) : null;
        $resolved = $this->resolveBranchFilter($asked['rest'] ?? $command->text());

        if ($resolved['error'] !== null) {
            $single = $command->name === BotCommand::RESERVATIONS && $asked === null ? $this->singleReservation($command) : null;

            return $single ?? ($command->slash ? $resolved['error'] : null);
        }

        if ($asked !== null && $asked['date'] === null) {
            return $this->unknownDate($asked['asked'], BotCommand::RESERVATIONS);
        }

        $branch = $resolved['branch'];
        $scope = $branch !== null ? BotText::branch($branch->name) : 'Semua cabang';
        $date = match ($command->name) {
            BotCommand::TODAY => $today,
            BotCommand::TOMORROW => $today->copy()->addDay(),
            default => $asked['date'] ?? null,
        };
        $limit = self::LIST_LIMIT;

        if ($date !== null) {
            $query = Reservation::query()
                ->whereDate('reservations.reservation_date', $date->toDateString())
                ->where('reservations.status', '!=', ReservationStatus::Canceled);
            [$title, $icon, $empty] = [match ((int) $today->diffInDays($date)) {
                0 => 'RESERVASI HARI INI',
                1 => 'RESERVASI BESOK',
                default => 'RESERVASI',
            }, '📋', 'Belum ada reservasi.'];
            $scope .= ' · '.BotText::day($date, $today);
            $steps = match (true) {
                $date->gt($today) => [BotCommand::CONFIRM, BotCommand::DOWN_PAYMENT],
                $date->lt($today) => [BotCommand::CHECK_IN, BotCommand::NO_SHOW],
                default => [BotCommand::CHECK_IN, BotCommand::DOWN_PAYMENT],
            };
        } elseif ($command->name === BotCommand::PENDING) {
            $query = Reservation::query()->needsAction();
            [$title, $icon, $empty] = ['PERLU DIKONFIRMASI', '⏳', 'Semua reservasi sudah ditangani 👍'];
            $steps = [BotCommand::CONFIRM, BotCommand::CANCEL];
        } elseif ($command->name === BotCommand::UNFINISHED) {
            $query = Reservation::query()->unfinished();
            [$title, $icon, $empty] = ['BELUM BERES', '🧾', 'Semua reservasi yang lewat sudah dicatat 👍'];
            $steps = [BotCommand::CHECK_IN, BotCommand::NO_SHOW, BotCommand::CANCEL];
            $limit = self::UPCOMING_LIMIT;
        } else {
            $query = Reservation::query()
                ->whereDate('reservations.reservation_date', '>=', $today->toDateString())
                ->whereIn('reservations.status', ReservationStatus::active());
            [$title, $icon, $empty] = ['RESERVASI MENDATANG', '📋', 'Belum ada reservasi.'];
            $steps = null;
            $limit = self::UPCOMING_LIMIT;
        }

        if ($branch !== null) {
            $query->where('reservations.branch_id', $branch->id);
        }

        $total = (clone $query)->count();
        $reservations = $this->ordered($query)
            ->when($command->name === BotCommand::UNFINISHED, fn (Builder $query) => $query->reorder()->orderByDesc('reservations.reservation_date')->orderBy('capacity_slots.start_time'))
            ->limit($limit)->get();
        $header = BotText::header($title, $scope, $icon);

        if ($reservations->isEmpty()) {
            $this->forgetNumbers();

            return "{$header}\n{$empty}";
        }

        $lines = [$header, '', $this->items(
            $reservations,
            fn (Reservation $r): string => $date === null ? BotText::date($r).' · ' : '',
            $date?->gt($today) ?? false,
        ), ''];

        // "1" saja setelah daftar berarti buka rinciannya.
        $this->expectNumber(BotCommand::DETAIL);

        if ($total > $reservations->count()) {
            $lines[] = '… dan '.($total - $reservations->count()).' lagi di dashboard.';
        }

        $examples = $steps === null
            ? '*reservasi '.$today->copy()->addDays(2)->locale('id')->translatedFormat('j M').'* untuk satu tanggal'
            : $this->examples($reservations, $steps);
        $lines[] = BotText::hint('Ketik nomornya untuk rincian dan kontak'.($examples !== '' ? ', atau '.$examples : ''));

        return implode("\n", $lines);
    }

    private function quota(BotCommand $command): ?string
    {
        $now = now('Asia/Jakarta');
        $asked = DateReader::read($command->text(), $now);
        $resolved = $this->resolveBranchFilter($asked['rest'] ?? $command->text());

        return match (true) {
            $resolved['error'] !== null => $command->slash ? $resolved['error'] : null,
            $asked !== null && $asked['date'] === null => $this->unknownDate($asked['asked'], BotCommand::QUOTA),
            default => app(QuotaBoard::class)->show($asked['date'] ?? $now->copy()->startOfDay(), $resolved['branch'], $now),
        };
    }

    private function unknownDate(string $asked, string $command): string
    {
        return 'Tanggal "'.BotText::clean($asked, 40)."\" tidak ada. Contoh: *{$command} ".now('Asia/Jakarta')->locale('id')->translatedFormat('j M').'*.';
    }

    /**
     * Contoh perintah dengan nomor yang memang ada di daftar dan masih bisa dijalankan.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @param  list<string>  $steps
     */
    private function examples(Collection $reservations, array $steps): string
    {
        $examples = [];

        foreach ($steps as $step) {
            $numbers = $reservations->values()
                ->filter(fn (Reservation $r): bool => $this->offers($step, $r))
                ->keys()->map(fn (int $index): int => $index + 1);
            $number = $numbers->diff(array_keys($examples))->first() ?? $numbers->first();

            if ($number !== null) {
                $tail = [BotCommand::DOWN_PAYMENT => ' 100rb', BotCommand::CANCEL => ' tempat penuh'][$step] ?? '';
                $examples[$number] = [...$examples[$number] ?? [], "*{$step} {$number}{$tail}*"];
            }
        }

        return implode(', ', array_merge(...$examples));
    }

    /** "reservasi radit" atau "reservasi 0003". Angka yang diikuti kata lain ("reservasi 2 orang") itu obrolan. */
    private function singleReservation(BotCommand $command): ?string
    {
        $detail = $this->parser->asDetail($command);

        return count($detail->words) > 1 && preg_match('/^\d/', $detail->words[0]) === 1 ? null : $this->act($detail);
    }

    private function submissionList(BotCommand $command): ?string
    {
        $resolved = $command->name === BotCommand::PARTNERSHIPS && $command->words !== []
            ? ['branch' => null, 'error' => 'Partnership berlaku untuk semua cabang. Ketik *partnership* saja.']
            : $this->resolveBranchFilter($command->text());
        if ($resolved['error'] !== null) {
            return $command->slash ? $resolved['error'] : null;
        }

        $branch = $resolved['branch'];
        $records = $this->submissions->open($command->name, $branch);
        $header = BotText::header(Str::upper($command->name), $branch !== null ? BotText::branch($branch->name) : 'Semua cabang', '📬');

        if ($records->isEmpty()) {
            $this->forgetNumbers();

            // Proposal yang disetujui dan sudah dipesankan tempatnya berlanjut sebagai reservasi.
            return "{$header}\nTidak ada yang menunggu diproses 👍".($command->name === BotCommand::PROPOSALS && $this->submissions->hasBookedProposal($branch)
                ? "\n".BotText::hint('Acara yang sudah disetujui ada di *reservasi*')
                : '');
        }

        $shown = $records->take(self::LIST_LIMIT);
        $lines = [$header, '', $this->items($shown, fn (): string => ''), ''];
        $this->expectNumber(BotCommand::DETAIL);

        if ($records->count() > $shown->count()) {
            $lines[] = '… dan '.($records->count() - $shown->count()).' lagi di dashboard.';
        }

        $unread = $shown->search(fn (JobApplication|Inquiry $record): bool => $this->submissions->canMove($record, BotCommand::DISCUSSING));
        $lines[] = BotText::hint('Ketik nomornya untuk rincian'.($unread === false ? '' : ', atau *dibahas '.($unread + 1).'*'));

        return implode("\n", $lines);
    }

    /**
     * Daftar bernomor. Nomornya diingat supaya "konfirmasi 2" bisa langsung dipakai.
     *
     * @param  Collection<int, Reservation|JobApplication|Inquiry>  $records
     * @param  callable(Reservation): string  $prefix
     */
    private function items(Collection $records, callable $prefix, bool $withPrep = false): string
    {
        EloquentCollection::make($records->whereInstanceOf(Reservation::class))->loadMissing(['branch', 'customer', 'capacitySlot', 'payment', 'items.menu', 'inquiry']);

        $codes = [];
        $blocks = [];
        foreach ($records->values() as $index => $reservation) {
            $number = $index + 1;

            if (! $reservation instanceof Reservation) {
                $codes[$number] = $reservation->code;
                $blocks[] = $this->submissions->item($number, $reservation);

                continue;
            }

            $codes[$number] = $reservation->reservation_code;
            $blocks[] = BotText::item(
                $number,
                $prefix($reservation).BotText::start($reservation).' · '.BotText::name($reservation)." · {$reservation->guest_count} orang".BotText::priority($reservation),
                [
                    BotText::branch($reservation->branch?->name).' · '.$reservation->statusLabel(),
                    BotText::proposal($reservation),
                    $reservation->payment !== null ? 'Bayar: '.$reservation->payment->status->label() : null,
                    $reservation->hasUnsettledMoney() ? 'Uang masuk '.BotText::rupiah((int) $reservation->payment->paid_amount).' belum diurus' : null,
                    $withPrep ? $this->prep($reservation) : null,
                ],
                $reservation->reservation_code,
            );
        }

        $this->picker->rememberList($this->group, $codes, $this->sender);

        return implode("\n\n", $blocks);
    }

    private function prep(Reservation $reservation): ?string
    {
        $orderCount = array_sum(array_column($reservation->orderLines(), 'quantity'));
        $prep = array_filter([
            $reservation->inquiry === null ? BotText::clean($reservation->event_purpose, 80) : '',
            is_array($reservation->facilities) ? implode(', ', $reservation->facilities) : '',
            $orderCount > 0 ? "Pre-order {$orderCount} item" : '',
        ], filled(...));

        return $prep === [] ? null : 'Siapkan: '.implode(' · ', $prep);
    }

    private function ordered(Builder $query): Builder
    {
        return $query
            ->leftJoin('capacity_slots', 'reservations.capacity_slot_id', '=', 'capacity_slots.id')
            ->orderBy('reservations.reservation_date')
            ->orderBy('capacity_slots.start_time')
            ->orderBy('reservations.branch_id')
            ->orderBy('reservations.id')
            ->select('reservations.*');
    }

    /* ---------- Aksi ---------- */

    /** @return list<string> */
    private function facts(Reservation $reservation): array
    {
        return [
            BotText::branch($reservation->branch?->name)." · {$reservation->guest_count} orang".BotText::priority($reservation),
            BotText::date($reservation).' · '.BotText::range($reservation),
        ];
    }

    private function result(string $icon, string $sentence, Reservation $reservation, ?string $note = null): string
    {
        return "{$icon} {$sentence}\n"
            .BotText::tree([...$this->facts($reservation), $reservation->reservation_code])
            .($note !== null ? "\n".BotText::hint($note) : '');
    }

    private function detail(Reservation $reservation): string
    {
        $orderLines = $reservation->orderLines();
        $payment = $reservation->payment;
        $phone = WaMeLink::normalizePhone((string) $reservation->customer?->phone);

        return implode("\n", array_filter([
            BotText::header('DETAIL RESERVASI', $reservation->branch?->name ?? 'Nabe Coffee', '📄'),
            BotText::name($reservation)." · {$reservation->guest_count} orang".BotText::priority($reservation),
            BotText::date($reservation, 'l, j F Y'),
            BotText::range($reservation),
            '',
            BotText::tree([
                'Status: *'.$reservation->statusLabel().'*',
                // Kontak hanya ada di rincian yang diminta admin. Format +62 bisa langsung diketuk di WhatsApp.
                $phone !== '' ? 'WA: +'.$phone : null,
                filled($reservation->contactEmail()) ? 'Email: '.Str::squish($reservation->contactEmail()) : null,
                BotText::proposal($reservation) ?? (filled($reservation->event_purpose) ? 'Acara: '.BotText::clean($reservation->event_purpose) : null),
                is_array($reservation->facilities) && $reservation->facilities !== [] ? 'Fasilitas: '.implode(', ', $reservation->facilities) : null,
                filled($reservation->notes) ? 'Catatan: '.BotText::clean($reservation->notes, 500) : null,
                filled($reservation->cancel_reason) ? 'Alasan batal: '.BotText::clean($reservation->cancel_reason) : null,
                'Bayar: '.($payment?->status->label() ?? 'Belum ada catatan'),
                (int) $payment?->total_amount > 0 ? 'Total: '.BotText::rupiah((int) $payment->total_amount) : null,
                (int) $payment?->down_payment_amount > 0 ? 'Acuan DP: '.BotText::rupiah((int) $payment->down_payment_amount) : null,
                (int) $payment?->paid_amount > 0 ? 'Diterima: '.BotText::rupiah((int) $payment->paid_amount) : null,
                $reservation->reservation_code,
            ]),
            $orderLines === [] ? null : "\n*Pre-order* · ".BotText::rupiah($reservation->preorderTotal())."\n".BotText::tree(array_map(
                fn (array $item): string => "{$item['quantity']}× {$item['label']}",
                $orderLines,
            )),
            $reservation->hasUnsettledMoney() ? "\nCatat uangnya dikembalikan atau hangus lewat web:\n".route('admin.reservations.show', $reservation) : null,
            $this->nextSteps($reservation),
        ], fn (?string $line): bool => $line !== null));
    }

    private function nextSteps(Reservation $reservation): ?string
    {
        $steps = array_filter([
            $this->offers(BotCommand::CONFIRM, $reservation) ? '*konfirmasi*' : null,
            $this->offers(BotCommand::CHECK_IN, $reservation) ? '*checkin*' : null,
            $this->offers(BotCommand::NO_SHOW, $reservation) ? '*tidak datang*' : null,
            $this->offers(BotCommand::DOWN_PAYMENT, $reservation) ? '*dp 100rb*' : null,
            $this->offers(BotCommand::PAID, $reservation) ? '*lunas*' : null,
            $this->offers(BotCommand::CANCEL, $reservation) ? '*batal* + alasan' : null,
        ]);

        return $steps === [] ? null : BotText::hint('Balas pesan ini: '.implode(', ', $steps));
    }

    private function confirm(Reservation $reservation): string
    {
        $name = BotText::name($reservation);

        if ($reservation->status === ReservationStatus::Confirmed) {
            return $this->result('ℹ️', "Reservasi {$name} sudah dikonfirmasi.", $reservation);
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Confirmed)) {
            return $this->result('⚠️', "Reservasi {$name} tidak dapat dikonfirmasi karena statusnya {$reservation->status->label()}.", $reservation);
        }

        $started = $reservation->hasStarted();
        $reservation->update(['status' => ReservationStatus::Confirmed]);
        $this->recordWaMutation('wa_bot.reservation_confirmed', [
            'target_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
        ]);

        try {
            SendReservationEticket::dispatch($reservation->id);
        } catch (Throwable $e) {
            report($e);
        }

        return $this->result('✅', "Reservasi {$name} berhasil dikonfirmasi.", $reservation, $started
            ? 'Jadwal sudah lewat, e-tiket email tidak dikirim.'
            : 'E-tiket dikirim ke email pelanggan.');
    }

    private function cancel(Reservation $reservation, string $reason): string
    {
        $name = BotText::name($reservation);

        if ($reservation->status === ReservationStatus::Canceled) {
            return $this->result('ℹ️', $reservation->no_show_at !== null ? "{$name} sudah dicatat tidak datang." : "Reservasi {$name} sudah dibatalkan.", $reservation);
        }

        if ($this->canStill(BotCommand::NO_SHOW, $reservation)) {
            return $this->result('⚠️', "Jam reservasi {$name} sudah lewat, jadi tidak bisa dibatalkan.", $reservation, 'Kalau tamunya tidak datang, balas pesan ini: *tidak datang*');
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Canceled)) {
            return $this->result('⚠️', "Reservasi {$name} tidak dapat dibatalkan karena statusnya {$reservation->status->label()}.", $reservation);
        }

        $started = $reservation->hasStarted();
        $reservation->update([
            'status' => ReservationStatus::Canceled,
            'cancel_reason' => $reason !== '' ? mb_substr($reason, 0, 200) : null,
        ]);
        $this->recordWaMutation('wa_bot.reservation_canceled', [
            'target_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
            'reason' => $reason !== '' ? mb_substr($reason, 0, 200) : null,
        ], level: 'warning');

        app(PaymentService::class)->cancelForReservation($reservation);
        SendReservationNotice::notify($reservation->fresh(), WhatsAppNotificationService::KIND_REJECTED);

        return $this->result('🚫', "Reservasi {$name} berhasil dibatalkan.", $reservation, $started
            ? 'Jadwal sudah lewat, email pemberitahuan tidak dikirim.'
            : 'Email pemberitahuan dikirim ke pelanggan.');
    }

    private function checkIn(Reservation $reservation): string
    {
        $name = BotText::name($reservation);

        if ($reservation->status === ReservationStatus::Completed) {
            return $this->result('ℹ️', "{$name} sudah tercatat hadir.", $reservation);
        }

        if (! $reservation->status->canTransitionTo(ReservationStatus::Completed)) {
            return $this->result('⚠️', "Check-in {$name} gagal karena statusnya {$reservation->status->label()}.", $reservation);
        }

        if (! $reservation->canCheckIn()) {
            return $this->result('⚠️', "Check-in {$name} baru bisa dicatat pada hari kunjungan.", $reservation);
        }

        $reservation->update(['status' => ReservationStatus::Completed]);
        $this->recordWaMutation('wa_bot.reservation_checked_in', [
            'target_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
        ]);

        return $this->result('🙌', "Check-in {$name} berhasil dicatat.", $reservation);
    }

    /** Dicatat sebagai batal dengan penanda sendiri, sama seperti tombol "Tidak datang" di web. */
    private function noShow(Reservation $reservation): string
    {
        $name = BotText::name($reservation);

        if ($reservation->no_show_at !== null) {
            return $this->result('ℹ️', "{$name} sudah dicatat tidak datang.", $reservation);
        }

        if (! $this->canStill(BotCommand::NO_SHOW, $reservation)) {
            return $this->result('⚠️', "{$name} belum bisa dicatat tidak datang. Statusnya {$reservation->statusLabel()}, dan ini hanya untuk reservasi terkonfirmasi yang jamnya sudah dimulai.", $reservation);
        }

        $reservation->update(['status' => ReservationStatus::Canceled, 'no_show_at' => now()]);
        app(PaymentService::class)->cancelForReservation($reservation);
        $this->recordWaMutation('wa_bot.reservation_no_show', [
            'target_code' => $reservation->reservation_code,
            'branch_id' => $reservation->branch_id,
        ], level: 'warning');

        return $this->result('👻', "{$name} dicatat tidak datang.", $reservation, 'Tidak ada email yang dikirim ke pelanggan.');
    }

    private function markPayment(Reservation $reservation, string $rawAmount, PaymentStatus $target): string
    {
        $name = BotText::name($reservation);
        $label = $target === PaymentStatus::PaidInFull ? 'Pelunasan' : 'DP';

        if ($reservation->status === ReservationStatus::Canceled) {
            return $this->result('⚠️', "Reservasi {$name} sudah dibatalkan sehingga {$label} tidak dapat ditandai.", $reservation);
        }

        $parsedAmount = null;
        if ($rawAmount !== '') {
            $parsedAmount = $this->parseNominal($rawAmount);
            if ($parsedAmount === null) {
                return "Format nominal {$label} tidak valid. Contoh: *100000*, *100.000*, atau *100rb*.";
            }

            if ((int) ($reservation->payment?->total_amount ?? 0) === 0 && $parsedAmount > 100000000) {
                return "Nominal {$label} melebihi batas wajar (maksimal Rp100.000.000). Periksa kembali nominalnya.";
            }
        }

        // Tanpa pre-order, sistem tidak tahu totalnya, jadi "lunas" saja akan tercatat Rp0.
        if ($target === PaymentStatus::PaidInFull && $parsedAmount === null
            && (int) ($reservation->payment?->total_amount ?? $reservation->preorderTotal()) === 0) {
            return $this->result('ℹ️', "Berapa yang dibayar {$name}?", $reservation, 'Balas pesan ini dengan total yang diterima: *lunas 150rb*');
        }

        $previousStatus = $reservation->payment?->status;
        $notesToSave = blank($reservation->payment?->notes)
            ? 'Ditandai lewat grup WhatsApp admin.'
            : null;

        try {
            $payment = app(PaymentService::class)->mark(
                $reservation,
                null,
                $target,
                $parsedAmount,
                $notesToSave,
            );
        } catch (ValidationException $e) {
            return $this->result('⚠️', (string) (collect($e->errors())->flatten()->first() ?? "Gagal menandai {$label}."), $reservation);
        }

        $paid = BotText::rupiah((int) ($payment->paid_amount ?? 0));

        if ($payment->status !== $previousStatus || $parsedAmount !== null) {
            $this->recordWaMutation('wa_bot.payment_marked', [
                'target_code' => $reservation->reservation_code,
                'branch_id' => $reservation->branch_id,
                'previous_payment_status' => $previousStatus?->value,
                'new_payment_status' => $payment->status->value,
                'paid_amount' => (int) ($payment->paid_amount ?? 0),
            ], level: 'warning');

            app(WhatsAppNotificationService::class)->sendCustomerNotice(
                $reservation->fresh(),
                WhatsAppNotificationService::KIND_PAYMENT,
            );

            return $this->result('💰', "{$label} {$name} ditandai diterima: *{$paid}*.", $reservation, "Konfirmasi {$label} dikirim ke email pelanggan.");
        }

        return $this->result('ℹ️', "{$label} {$name} sudah berstatus {$payment->status->label()} ({$paid}).", $reservation);
    }

    /**
     * Parse nominal DP secara ketat: mendukung angka polos (100000), pemisah titik ribuan
     * (100.000 / 50.000,00), awalan Rp (Rp 100.000), atau akhiran k/rb/ribu/jt/juta.
     * Input negatif atau bercampur teks lain ditolak.
     */
    private function parseNominal(string $rawAmount): ?int
    {
        $trimmed = trim($rawAmount);
        if ($trimmed === '') {
            return null;
        }

        $withoutPrefix = trim((string) preg_replace('/^rp\.?\s*/i', '', $trimmed));
        if ($withoutPrefix === '' || str_starts_with($withoutPrefix, '-')) {
            return null;
        }

        $amount = null;

        if (preg_match('/^\d+$/', $withoutPrefix) === 1) {
            $amount = (int) $withoutPrefix;
        } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,00)?$/', $withoutPrefix) === 1) {
            $digits = str_replace('.', '', (string) preg_replace('/,00$/', '', $withoutPrefix));
            $amount = (int) $digits;
        } elseif (preg_match('/^\d+,00$/', $withoutPrefix) === 1) {
            $amount = (int) preg_replace('/,00$/', '', $withoutPrefix);
        } elseif (preg_match('/^(\d+(?:[.,]\d{1,2})?)\s*(k|rb|ribu|jt|juta)$/i', $withoutPrefix, $matches) === 1) {
            $base = (float) str_replace(',', '.', $matches[1]);
            $unit = strtolower($matches[2]);
            $multiplier = in_array($unit, ['jt', 'juta'], true) ? 1000000 : 1000;
            $amount = (int) round($base * $multiplier);
        }

        return $amount !== null && $amount > 0 ? $amount : null;
    }

    private function help(): string
    {
        return implode("\n", [
            BotText::header('BOT ADMIN NABE', 'Tulis biasa saja, tanpa /'),
            '',
            '*Lihat jadwal*',
            BotText::tree([
                '*reservasi* · semua yang akan datang',
                '*hari ini*, *besok*, atau *reservasi 28 des*',
                '*pending* · yang perlu dikonfirmasi',
                '*reservasi belum beres* · sudah lewat, belum dicatat',
                '*kuota besok* · sisa kursi tiap sesi',
                'Tambah nama cabang: *reservasi demangan*',
            ]),
            '',
            '*Balas pesan reservasinya*',
            BotText::tree([
                '*konfirmasi* · kirim e-tiket',
                '*batal* tempat penuh · dengan alasan',
                '*dp* 100rb atau *lunas* · uang sudah diterima',
                '*checkin* atau *tidak datang* · setelah jamnya',
                '*detail* · lihat rinciannya',
            ]),
            '',
            '*Atau pilih dari daftar*',
            BotText::tree([
                'Nomor: *konfirmasi 2*',
                'Nama: *detail radit*',
                'Akhiran kode: *batal 7K4M9P* (atau 4 angka lama)',
            ]),
            '',
            '*Lamaran dan kerja sama*',
            BotText::tree([
                '*lamaran*, *proposal*, atau *partnership*',
                '*dibahas* · untuk proposal',
                'Terima dan tolak lewat web',
            ]),
            BotText::hint('Salah ketik sedikit tidak apa-apa. Ketik *bantuan* untuk melihat ini lagi.'),
        ]);
    }

    /**
     * @return array{branch: Branch|null, error: string|null}
     */
    private function resolveBranchFilter(string $branchFilter): array
    {
        $needle = CommandParser::normalize($branchFilter);
        if ($needle === '') {
            return ['branch' => null, 'error' => null];
        }

        $branches = Branch::query()->orderBy('id')->get();
        $matches = $branches->filter(
            fn (Branch $branch): bool => str_contains(mb_strtolower($branch->name), $needle)
        )->values();

        if ($matches->isEmpty()) {
            $matches = $branches->filter(function (Branch $branch) use ($needle): bool {
                $short = mb_strtolower(BotText::branch($branch->name));

                return CommandParser::distance($needle, $short) <= CommandParser::tolerance($short);
            })->values();
        }

        if ($matches->count() === 1) {
            return ['branch' => $matches->first(), 'error' => null];
        }

        $names = ($matches->isEmpty() ? $branches : $matches)
            ->map(fn (Branch $branch): string => BotText::branch($branch->name))
            ->implode(', ');
        $asked = BotText::clean($branchFilter, 40);

        return [
            'branch' => null,
            'error' => $matches->isEmpty()
                ? "Cabang \"{$asked}\" tidak ditemukan. Pilihannya: {$names}."
                : "Cabang \"{$asked}\" cocok dengan beberapa cabang. Pilih salah satu: {$names}.",
        ];
    }

    /**
     * Catat pelaku (JID/LID + pushName) setiap perintah mutasi dari grup WA admin
     * ke log audit keamanan agar jejak operasional tetap terlacak.
     *
     * @param  array<string, mixed>  $context
     */
    private function recordWaMutation(string $event, array $context, string $level = 'info'): void
    {
        app(SecurityAuditLogger::class)->record($event, array_merge([
            'group_jid' => $this->group,
            'wa_sender' => $this->sender !== '' ? $this->sender : 'unknown',
            'wa_sender_name' => $this->senderName,
        ], $context), level: $level);
    }
}
