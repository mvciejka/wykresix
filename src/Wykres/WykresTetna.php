<?php

namespace App\Wykres;

use App\Entity\PomiarTetna;

final class WykresTetna
{
    private const LEWO = 64.0;
    private const PRAWO = 326.0;
    private const GORA = 62.0;
    private const DOL = 236.0;

    /**
     * @param list<array{x: string, y: string, yWartosci: string, kotwica: string, wartosc: int, data: string, czas: string}> $punkty
     * @param list<array{y: string, yTekst: string, etykieta: string}> $podzialka
     */
    private function __construct(
        public readonly bool $pusty,
        public readonly array $punkty,
        public readonly array $podzialka,
        public readonly string $linia,
        public readonly string $opis,
    ) {
    }

    /**
     * @param PomiarTetna[] $pomiary
     */
    public static function zPomiarow(array $pomiary): self
    {
        $pomiary = array_values(array_filter(
            $pomiary,
            static fn (PomiarTetna $pomiar): bool => $pomiar->getTetno() !== null && $pomiar->getDataPomiaru() !== null,
        ));
        usort($pomiary, static function (PomiarTetna $lewy, PomiarTetna $prawy): int {
            $porownanie = $lewy->getDataPomiaru() <=> $prawy->getDataPomiaru();

            return $porownanie !== 0 ? $porownanie : ($lewy->getId() <=> $prawy->getId());
        });
        if ($pomiary === []) {
            return new self(true, [], [], '', '');
        }

        $wartosci = array_map(static fn (PomiarTetna $pomiar): int => (int) $pomiar->getTetno(), $pomiary);
        [$skalaOd, $skalaDo, $krok] = self::skala($wartosci);
        $czasy = array_map(static fn (PomiarTetna $pomiar): int => $pomiar->getDataPomiaru()->getTimestamp(), $pomiary);
        $najwczesniej = min($czasy);
        $najpozniej = max($czasy);
        $formatDaty = $pomiary[0]->getDataPomiaru()->format('Y') === $pomiary[array_key_last($pomiary)]->getDataPomiaru()->format('Y')
            ? 'j.n'
            : 'j.n.Y';

        $punkty = [];
        $wspolrzedne = [];
        $opisy = [];
        $liczba = count($pomiary);
        foreach ($pomiary as $indeks => $pomiar) {
            $x = self::x($indeks, $liczba, $pomiar->getDataPomiaru()->getTimestamp(), $najwczesniej, $najpozniej);
            $y = self::y((int) $pomiar->getTetno(), $skalaOd, $skalaDo);
            $punkty[] = [
                'x' => self::liczba($x),
                'y' => self::liczba($y),
                'yWartosci' => self::liczba($y - 18 >= 36 ? $y - 18 : $y + 22),
                'kotwica' => $x < 88 ? 'start' : ($x > 300 ? 'end' : 'middle'),
                'wartosc' => (int) $pomiar->getTetno(),
                'data' => $pomiar->getDataPomiaru()->format($formatDaty),
                'czas' => $pomiar->getDataPomiaru()->format('Y-m-d\TH:i:s'),
            ];
            $wspolrzedne[] = self::liczba($x).','.self::liczba($y);
            $opisy[] = $pomiar->getDataPomiaru()->format('j.n.Y H:i').': '.$pomiar->getTetno();
        }

        $podzialka = [];
        for ($kreska = $skalaOd; $kreska <= $skalaDo; $kreska += $krok) {
            $yLinii = self::y($kreska, $skalaOd, $skalaDo);
            $podzialka[] = [
                'y' => self::liczba($yLinii),
                'yTekst' => self::liczba($yLinii + 4),
                'etykieta' => (string) $kreska,
            ];
        }

        return new self(
            false,
            $punkty,
            $podzialka,
            $liczba > 1 ? implode(' ', $wspolrzedne) : '',
            implode('; ', $opisy),
        );
    }

    /**
     * @param list<int> $wartosci
     *
     * @return array{int, int, int}
     */
    private static function skala(array $wartosci): array
    {
        $dol = min($wartosci);
        $gora = max($wartosci);
        if ($dol === $gora) {
            $dol -= 10;
            $gora += 10;
        }
        $krok = self::krok($gora - $dol);
        $skalaOd = (int) (floor($dol / $krok) * $krok);
        $skalaDo = (int) (ceil($gora / $krok) * $krok);
        if ($skalaOd < 0) {
            $skalaOd = 0;
        }
        if ($skalaDo <= $skalaOd) {
            $skalaDo = $skalaOd + $krok;
        }

        return [$skalaOd, $skalaDo, $krok];
    }

    private static function krok(int $rozpietosc): int
    {
        foreach ([5, 10, 20, 25, 50] as $krok) {
            if ($rozpietosc / $krok <= 6) {
                return $krok;
            }
        }

        return 50;
    }

    private static function x(int $indeks, int $liczba, int $czas, int $najwczesniej, int $najpozniej): float
    {
        if ($liczba === 1) {
            return (self::LEWO + self::PRAWO) / 2;
        }
        if ($najpozniej === $najwczesniej) {
            return self::LEWO + (self::PRAWO - self::LEWO) * $indeks / ($liczba - 1);
        }

        return self::LEWO + (self::PRAWO - self::LEWO) * ($czas - $najwczesniej) / ($najpozniej - $najwczesniej);
    }

    private static function y(int $wartosc, int $skalaOd, int $skalaDo): float
    {
        return self::DOL - ($wartosc - $skalaOd) / ($skalaDo - $skalaOd) * (self::DOL - self::GORA);
    }

    private static function liczba(float $wartosc): string
    {
        return rtrim(rtrim(sprintf('%.1f', $wartosc), '0'), '.');
    }
}
