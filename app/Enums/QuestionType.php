<?php

namespace App\Enums;

/** Jenis pertanyaan yang bisa disusun di formulir lamaran. */
enum QuestionType: string
{
    case Short = 'short';
    case Long = 'long';
    case Choice = 'choice';
    case Checks = 'checks';
    case Number = 'number';
    case Date = 'date';

    public function label(): string
    {
        return match ($this) {
            self::Short => 'Jawaban singkat',
            self::Long => 'Jawaban panjang',
            self::Choice => 'Pilih satu',
            self::Checks => 'Pilih beberapa',
            self::Number => 'Angka',
            self::Date => 'Tanggal',
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::Choice || $this === self::Checks;
    }
}
