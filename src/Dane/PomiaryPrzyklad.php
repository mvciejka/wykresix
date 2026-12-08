<?php

namespace App\Dane;

final class PomiaryPrzyklad
{
    public const EMAIL = 'test@test.pl';
    public const HASLO = '123123123';

    private const STREFA = 'Europe/Warsaw';

    /**
     * Od dwóch miesięcy wstecz do podanej chwili. Aplikacja nie przyjmuje pomiarów z przyszłości.
     *
     * @return array{od: \DateTimeImmutable, do: \DateTimeImmutable}
     */
    public static function zakres(\DateTimeImmutable $teraz): array
    {
        $teraz = self::wStrefie($teraz);
        $poczatekDzisiaj = $teraz->setTime(0, 0);

        return [
            'od' => $poczatekDzisiaj->modify('-2 months'),
            'do' => $teraz,
        ];
    }

    /**
     * Okno kasowane przed zapisem. Sięga dwa miesiące do przodu, żeby zniknęły
     * wcześniejsze przykładowe pomiary z datą późniejszą niż teraz.
     *
     * @return array{od: \DateTimeImmutable, do: \DateTimeImmutable}
     */
    public static function zakresZastępowany(\DateTimeImmutable $teraz): array
    {
        $zakres = self::zakres($teraz);

        return [
            'od' => $zakres['od'],
            'do' => $zakres['od']->modify('+4 months')->setTime(23, 59, 59),
        ];
    }

    /**
     * Po kilka pomiarów na każdy dzień z ostatnich dwóch miesięcy.
     * Każdy wpis zawiera tętno i ciśnienie, a czas nie wyprzedza $teraz.
     *
     * @return list<array{tetno: int, skurczowe: int, rozkurczowe: int, data: \DateTimeImmutable}>
     */
    public static function pomiary(\DateTimeImmutable $teraz): array
    {
        $zakres = self::zakres($teraz);
        $koniecDnia = $zakres['do']->setTime(0, 0);
        $wynik = [];
        for ($dzien = $zakres['od']; $dzien <= $koniecDnia; $dzien = $dzien->modify('+1 day')) {
            foreach (self::wDniu($dzien) as $pomiar) {
                if ($pomiar['data'] <= $zakres['do']) {
                    $wynik[] = $pomiar;
                }
            }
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
                self::strefa(),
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

    private static function wStrefie(\DateTimeImmutable $czas): \DateTimeImmutable
    {
        return $czas->setTimezone(self::strefa());
    }

    private static function strefa(): \DateTimeZone
    {
        return new \DateTimeZone(self::STREFA);
    }

    private static function ziarno(\DateTimeImmutable $dzien): int
    {
        $crc = crc32($dzien->format('Y-m-d'));

        return $crc < 0 ? $crc + 0x100000000 : $crc;
    }
}
