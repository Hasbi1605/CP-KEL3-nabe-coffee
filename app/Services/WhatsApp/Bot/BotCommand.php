<?php

namespace App\Services\WhatsApp\Bot;

/** Hasil baca satu pesan grup: perintah apa, dan sisa kata sesudahnya. */
final class BotCommand
{
    public const TODAY = 'hariini';

    public const TOMORROW = 'besok';

    public const PENDING = 'pending';

    public const DETAIL = 'detail';

    public const CONFIRM = 'konfirmasi';

    public const CANCEL = 'batal';

    public const CHECK_IN = 'checkin';

    public const DOWN_PAYMENT = 'dp';

    public const HELP = 'bantuan';

    public const LISTS = [self::TODAY, self::TOMORROW, self::PENDING];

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
        return in_array($this->name, self::LISTS, true);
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
