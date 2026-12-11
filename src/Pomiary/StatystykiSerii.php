<?php

namespace App\Pomiary;

final class StatystykiSerii
{
    /**
     * @param list<int> $wartosci
     *
     * @return array{liczba: int, srednia: int, minimum: int, maksimum: int, percentyl25: int, mediana: int, percentyl75: int, powyzej: ?int}
     */
    public static function zWartosci(array $wartosci, ?int $referencja = null): array
    {
        $posortowane = array_values($wartosci);
        sort($posortowane, SORT_NUMERIC);
        $liczba = count($posortowane);

        return [
            'liczba' => $liczba,
            'srednia' => (int) round(array_sum($posortowane) / $liczba),
            'minimum' => $posortowane[0],
            'maksimum' => $posortowane[$liczba - 1],
            'percentyl25' => self::percentyl($posortowane, 25),
            'mediana' => self::percentyl($posortowane, 50),
            'percentyl75' => self::percentyl($posortowane, 75),
            'powyzej' => $referencja === null ? null : count(array_filter(
                $posortowane,
                static fn (int $wartosc): bool => $wartosc > $referencja,
            )),
        ];
    }

    /**
     * @param list<int> $posortowane
     */
    private static function percentyl(array $posortowane, int $procent): int
    {
        $liczba = count($posortowane);
        if ($liczba === 1) {
            return $posortowane[0];
        }

        $pozycja = ($liczba - 1) * $procent / 100;
        $dol = (int) floor($pozycja);
        $gora = (int) ceil($pozycja);
        if ($dol === $gora) {
            return $posortowane[$dol];
        }

        $waga = $pozycja - $dol;

        return (int) round($posortowane[$dol] * (1 - $waga) + $posortowane[$gora] * $waga);
    }
}
