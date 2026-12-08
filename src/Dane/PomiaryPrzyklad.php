<?php

namespace App\Dane;

final class PomiaryPrzyklad
{
    public const EMAIL = 'test@test.pl';
    public const HASLO = '123123123';

    /**
     * @return array{od: \DateTimeImmutable, do: \DateTimeImmutable}
     */
    public static function zakres(\DateTimeImmutable $dzisiaj): array
    {
        $dzisiaj = $dzisiaj->setTime(0, 0);

        return [
            'od' => $dzisiaj->modify('-2 months'),
            'do' => $dzisiaj->modify('+2 months'),
        ];
    }

    /**
     * Po kilka pomiarów na każdy dzień, od dwóch miesięcy przed dniem dzisiejszym
     * do dwóch miesięcy po nim. Każdy wpis zawiera tętno i ciśnienie.
     *
     * @return list<array{tetno: int, skurczowe: int, rozkurczowe: int, data: \DateTimeImmutable}>
     */
    public static function pomiary(\DateTimeImmutable $dzisiaj): array
    {
        $zakres = self::zakres($dzisiaj);
        $wynik = [];
        for ($dzien = $zakres['od']; $dzien <= $zakres['do']; $dzien = $dzien->modify('+1 day')) {
            array_push($wynik, ...self::wDniu($dzien));
        }

        return $wynik;
    }

    /**
     * @return list<array{tetno: int, skurczowe: int, rozkurczowe: int, data: \DateTimeImmutable}>
     */
    private static function wDniu(\DateTimeImmutable $dzien): array
    {
        $rng = new \Random\Randomizer(new \Random\Engine\Mt19937(self::ziarno($dzien)));
        $ile = $rng->getInt(2, 4);
        $godziny = match ($ile) {
            2 => [7, 20],
            3 => [7, 13, 20],
            default => [7, 12, 16, 20],
        };
        $fala = (int) round(6 * sin(((int) $dzien->format('z')) / 9));

        $pomiary = [];
        foreach ($godziny as $kolejnosc => $godzina) {
            $data = \DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                sprintf('%s %02d:%02d:00', $dzien->format('Y-m-d'), $godzina, $rng->getInt(0, 50)),
            );
            if ($data === false) {
                throw new \RuntimeException('Nie udało się zbudować daty pomiaru.');
            }

            $bazaTetna = match ($kolejnosc) {
                0 => 64,
                1 => 78,
                2 => 72,
                default => 68,
            };
            $bazaSkurczowego = match ($kolejnosc) {
                0 => 132,
                1 => 122,
                2 => 126,
                default => 128,
            };
            $skurczowe = max(105, min(160, $bazaSkurczowego + $fala + $rng->getInt(-8, 12)));
            $rozkurczowe = max(60, min($skurczowe - 25, (int) round($skurczowe * 0.64) + $rng->getInt(-4, 5)));

            $pomiary[] = [
                'tetno' => max(50, min(120, $bazaTetna + $fala + $rng->getInt(-4, 10))),
                'skurczowe' => $skurczowe,
                'rozkurczowe' => $rozkurczowe,
                'data' => $data,
            ];
        }

        return $pomiary;
    }

    private static function ziarno(\DateTimeImmutable $dzien): int
    {
        $crc = crc32($dzien->format('Y-m-d'));

        return $crc < 0 ? $crc + 0x100000000 : $crc;
    }
}
