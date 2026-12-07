<?php

namespace App\Dane;

final class PomiaryTetnaPrzyklad
{
    public const EMAIL = 'test@mopa-test.pl';
    public const HASLO = '123123123';

    public static function rok(\DateTimeImmutable $dzisiaj): int
    {
        $rok = (int) $dzisiaj->format('Y');
        if ((int) $dzisiaj->format('n') < 11) {
            --$rok;
        }

        return $rok;
    }

    /**
     * Po dwa albo trzy pomiary na każdy dzień listopada i grudnia.
     *
     * @return list<array{tetno: int, data: \DateTimeImmutable}>
     */
    public static function pomiary(int $rok): array
    {
        $wynik = [];
        $dzien = new \DateTimeImmutable(sprintf('%d-11-01', $rok));
        $koniec = new \DateTimeImmutable(sprintf('%d-12-31', $rok));
        while ($dzien <= $koniec) {
            array_push($wynik, ...self::wDniu($dzien));
            $dzien = $dzien->modify('+1 day');
        }

        return $wynik;
    }

    /**
     * @return list<array{tetno: int, data: \DateTimeImmutable}>
     */
    private static function wDniu(\DateTimeImmutable $dzien): array
    {
        $numer = (int) $dzien->format('z');
        $godziny = $numer % 3 === 0
            ? [[7, 20 + ($numer % 25)], [20, 5 + ($numer % 40)]]
            : [[7, 15 + ($numer % 20)], [13, 10 + ($numer % 35)], [20, 10 + ($numer % 30)]];

        $pomiary = [];
        foreach ($godziny as $kolejnosc => [$godzina, $minuta]) {
            $data = \DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                sprintf('%s %02d:%02d:00', $dzien->format('Y-m-d'), $godzina, $minuta),
            );
            if ($data === false) {
                throw new \RuntimeException('Nie udało się zbudować daty pomiaru.');
            }
            $pomiary[] = ['tetno' => self::tetno($numer, $kolejnosc), 'data' => $data];
        }

        return $pomiary;
    }

    private static function tetno(int $numer, int $kolejnosc): int
    {
        $baza = 64 + (int) round(8 * sin($numer / 4.2));
        $dodatek = match ($kolejnosc) {
            0 => $numer % 5,
            1 => 14 + ($numer % 8),
            default => 6 + ($numer % 6),
        };

        return $baza + $dodatek;
    }
}
