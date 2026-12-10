<?php

namespace App\Wykres;

use App\Entity\PomiarCisnienia;

final class WykresCisnienia
{
    /**
     * @param PomiarCisnienia[] $pomiary Chronologicznie, od najstarszego.
     * @param list<int> $referencje
     * @return array{systolic: WykresSerii, diastolic: WykresSerii}
     */
    public static function zPomiarow(array $pomiary, ?string $widok = null, array $referencje = []): array
    {
        $skurczowe = [];
        $rozkurczowe = [];
        foreach ($pomiary as $pomiar) {
            $czas = $pomiar->getDataPomiaru();
            $gorne = $pomiar->getCisnienieSkurczowe();
            $dolne = $pomiar->getCisnienieRozkurczowe();
            if ($czas === null || $gorne === null || $dolne === null) {
                continue;
            }

            $skurczowe[] = ['czas' => $czas, 'wartosc' => $gorne];
            $rozkurczowe[] = ['czas' => $czas, 'wartosc' => $dolne];
        }

        return [
            'systolic' => WykresSerii::zWartosci($skurczowe, $widok, [...array_column($rozkurczowe, 'wartosc'), ...$referencje], $referencje[0] ?? null),
            'diastolic' => WykresSerii::zWartosci($rozkurczowe, $widok, [...array_column($skurczowe, 'wartosc'), ...$referencje], $referencje[1] ?? null),
        ];
    }
}
