<?php

namespace App\Services\WhatsApp\Bot;

/** Hasil baca satu pesan grup: perintah apa, dan sisa kata sesudahnya. */
final class BotCommand
{
    public const RESERVATIONS = 'reservasi';

    public const TODAY = 'hariini';

    public const TOMORROW = 'besok';

    public const PENDING = 'pending';

    public const UNFINISHED = 'belum beres';

    public const QUOTA = 'kuota';

    public const DETAIL = 'detail';

    public const CONFIRM = 'konfirmasi';

    public const CANCEL = 'batal';

    public const CHECK_IN = 'checkin';

    public const NO_SHOW = 'tidak datang';

    public const DOWN_PAYMENT = 'dp';

    public const PAID = 'lunas';

    public const HELP = 'bantuan';

    public const APPLICATIONS = 'lamaran';

    public const PROPOSALS = 'proposal';

    public const PARTNERSHIPS = 'partnership';

    public const DISCUSSING = 'dibahas';

    /** Daftar dan aksi untuk lamaran, proposal, dan partnership (lihat SubmissionDesk). */
    public const SUBMISSION_LISTS = [self::APPLICATIONS, self::PROPOSALS, self::PARTNERSHIPS];

    public const SUBMISSION_ACTIONS = [self::DISCUSSING];

    public const LISTS = [self::RESERVATIONS, self::TODAY, self::TOMORROW, self::PENDING, self::UNFINISHED, self::QUOTA];

    /** Perintah yang diikuti nominal. */
    public const MONEY = [self::DOWN_PAYMENT, self::PAID];

    /**
     * @param  list<string>  $words  sisa kata seperti yang ditulis admin
     * @param  bool  $slash  ditulis dengan "/", jadi pasti ditujukan ke bot
     * @param  bool  $exact  kata perintahnya tidak salah ketik
     * @param  bool  $casual  katanya juga sering dipakai mengobrol
     */
    public function __construct(
        public readonly string $name,
        public readonly array $words = [],
        public readonly bool $slash = false,
        public readonly bool $exact = true,
        public readonly bool $casual = false,
    ) {}

    public function isList(): bool
    {
        return in_array($this->name, [...self::LISTS, ...self::SUBMISSION_LISTS], true);
    }

    public function isSubmissionList(): bool
    {
        return in_array($this->name, self::SUBMISSION_LISTS, true);
    }

    public function isMoney(): bool
    {
        return in_array($this->name, self::MONEY, true);
    }

    /** Boleh diikuti alasan atau nominal, jadi namanya cukup satu kata. */
    public function takesTail(): bool
    {
        return $this->name === self::CANCEL || $this->isMoney();
    }

    public function isSubmissionAction(): bool
    {
        return in_array($this->name, self::SUBMISSION_ACTIONS, true);
    }

    public function text(): string
    {
        return implode(' ', $this->words);
    }

    public function with(array $words): self
    {
        return new self($this->name, array_values($words), $this->slash, $this->exact, $this->casual);
    }
}
