<?php

namespace App\Wykres;

use App\Entity\PomiarTetna;

final class WykresTetna
{
    /**
     * @param PomiarTetna[] $pomiary
     * @param list<int> $referencje
     */
    public static function zPomiarow(array $pomiary, ?string $widok = null, array $referencje = []): WykresSerii
    {
        $pomiary = array_values(array_filter(
            $pomiary,
            static fn (PomiarTetna $pomiar): bool => $pomiar->getTetno() !== null && $pomiar->getDataPomiaru() !== null,
        ));
        usort($pomiary, static function (PomiarTetna $lewy, PomiarTetna $prawy): int {
            $porownanie = $lewy->getDataPomiaru() <=> $prawy->getDataPomiaru();

            return $porownanie !== 0 ? $porownanie : ($lewy->getId() <=> $prawy->getId());
        });

        return WykresSerii::zWartosci(array_map(
            static fn (PomiarTetna $pomiar): array => [
                'wartosc' => $pomiar->getTetno(),
                'czas' => $pomiar->getDataPomiaru(),
            ],
            $pomiary,
        ), $widok, $referencje, $referencje[0] ?? null);
    }
}
