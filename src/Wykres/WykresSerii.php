<?php

namespace App\Wykres;

use App\Pomiary\OcenaReferencyjna;

final class WykresSerii
{
    private const LEWO = 64.0;
    private const PRAWO = 326.0;
    private const GORA = 62.0;
    private const DOL = 236.0;

    /**
     * @param list<array{x: string, y: string, yWartosci: string, kotwica: string, wartosc: int, data: string, czas: string, pokazWartosc: bool, pokazDate: bool, promien: string}> $punkty
     * @param list<array{y: string, yTekst: string, etykieta: string}> $podzialka
     */
    private function __construct(
        public readonly bool $pusty,
        public readonly array $punkty,
        public readonly array $podzialka,
        public readonly string $linia,
        public readonly string $opis,
        private readonly int $skalaOd = 0,
        private readonly int $skalaDo = 1,
    ) {
    }

    /**
     * @param list<array{wartosc: int, czas: \DateTimeInterface}> $pomiary
     * @param list<int> $dodatkoweWartosciSkali
     */
    public static function zWartosci(array $pomiary, ?string $widok = null, array $dodatkoweWartosciSkali = [], ?int $wartoscReferencyjna = null): self
    {
        if ($pomiary === []) {
            return self::pustaRamka($dodatkoweWartosciSkali);
        }

        $wartosci = array_column($pomiary, 'wartosc');
        $czasy = array_map(static fn (array $pomiar): int => $pomiar['czas']->getTimestamp(), $pomiary);
        $najwczesniej = min($czasy);
        $najpozniej = max($czasy);
        $liczba = count($pomiary);
        $tryb = self::tryb($widok, $najwczesniej, $najpozniej, $liczba);
        [$skalaOd, $skalaDo, $krok] = self::skala([...$wartosci, ...$dodatkoweWartosciSkali], $tryb === 'dzien' ? 6 : 4);
        $tenSamDzien = $pomiary[0]['czas']->format('Y-m-d') === $pomiary[array_key_last($pomiary)]['czas']->format('Y-m-d');
        $formatDaty = $pomiary[0]['czas']->format('Y') === $pomiary[array_key_last($pomiary)]['czas']->format('Y')
            ? 'j.n'
            : 'j.n.Y';
        $promien = match ($tryb) {
            'miesiac' => '2.4',
            'tydzien' => '3.2',
            default => '4.5',
        };

        $szkice = [];
        $wspolrzedne = [];
        $opisy = [];
        foreach ($pomiary as $indeks => $pomiar) {
            $x = self::x($indeks, $liczba, $pomiar['czas']->getTimestamp(), $najwczesniej, $najpozniej);
            $y = self::y($pomiar['wartosc'], $skalaOd, $skalaDo);
            $yWartosci = $y - 18 >= 36 ? $y - 18 : $y + 22;
            $szkice[] = [
                'x' => $x,
                'y' => $y,
                'yWartosci' => $yWartosci,
                'kotwica' => $x < 88 ? 'start' : ($x > 300 ? 'end' : 'middle'),
                'wartosc' => $pomiar['wartosc'],
                'data' => $tenSamDzien ? $pomiar['czas']->format('H:i') : $pomiar['czas']->format($formatDaty),
                'dzien' => $pomiar['czas']->format('Y-m-d'),
                'czas' => $pomiar['czas']->format('Y-m-d\TH:i:s'),
                'pokazWartosc' => false,
                'pokazDate' => false,
            ];
            $wspolrzedne[] = self::liczba($x).','.self::liczba($y);
            $opisy[] = $pomiar['czas']->format('j.n.Y H:i').': '.$pomiar['wartosc'];
        }
        $szkice = self::oznaczOpisy($szkice, $tryb);
        $punkty = [];
        foreach ($szkice as $szkic) {
            $punkty[] = [
                'x' => self::liczba($szkic['x']),
                'y' => self::liczba($szkic['y']),
                'yWartosci' => self::liczba($szkic['yWartosci']),
                'kotwica' => $szkic['kotwica'],
                'wartosc' => $szkic['wartosc'],
                'data' => $szkic['data'],
                'czas' => $szkic['czas'],
                'pokazWartosc' => $szkic['pokazWartosc'],
                'pokazDate' => $szkic['pokazDate'],
                'promien' => $promien,
                'ocena' => $wartoscReferencyjna === null ? null : OcenaReferencyjna::ocen($szkic['wartosc'], $wartoscReferencyjna),
            ];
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
            $skalaOd,
            $skalaDo,
        );
    }

    public function pozycjaY(int $wartosc): string
    {
        return self::liczba(self::y($wartosc, $this->skalaOd, $this->skalaDo));
    }

    /**
     * @param list<int> $dodatkoweWartosciSkali
     */
    private static function pustaRamka(array $dodatkoweWartosciSkali): self
    {
        $wartosci = $dodatkoweWartosciSkali !== [] ? $dodatkoweWartosciSkali : [60, 140];
        $dol = max(0, min($wartosci) - 40);
        $gora = max($wartosci) + 40;
        [$skalaOd, $skalaDo, $krok] = self::skala([$dol, $gora], 4);
        $podzialka = [];
        for ($kreska = $skalaOd; $kreska <= $skalaDo; $kreska += $krok) {
            $yLinii = self::y($kreska, $skalaOd, $skalaDo);
            $podzialka[] = [
                'y' => self::liczba($yLinii),
                'yTekst' => self::liczba($yLinii + 4),
                'etykieta' => (string) $kreska,
            ];
        }

        return new self(true, [], $podzialka, '', '', $skalaOd, $skalaDo);
    }

    private static function tryb(?string $widok, int $od, int $do, int $liczba): string
    {
        if ($widok === WidokWykresu::ROK) {
            return 'miesiac';
        }
        if (in_array($widok, ['dzien', 'tydzien', 'miesiac'], true)) {
            return $widok;
        }

        $dni = ($do - $od) / 86400;
        if ($liczba <= 8 && $dni <= 2) {
            return 'dzien';
        }
        if ($dni <= 10) {
            return 'tydzien';
        }

        return 'miesiac';
    }

    /**
     * @param list<array{x: float, y: float, yWartosci: float, dzien: string, pokazWartosc: bool, pokazDate: bool}> $punkty
     *
     * @return list<array{x: float, y: float, yWartosci: float, dzien: string, pokazWartosc: bool, pokazDate: bool}>
     */
    private static function oznaczOpisy(array $punkty, string $tryb): array
    {
        if ($tryb === 'dzien') {
            $ostatniXWartosci = -1000.0;
            $ostatniYWartosci = -1000.0;
            $ostatniXDaty = -1000.0;
            foreach ($punkty as $indeks => $punkt) {
                $bliskoWartosc = ($punkt['x'] - $ostatniXWartosci) < 28 && abs($punkt['yWartosci'] - $ostatniYWartosci) < 16;
                if (!$bliskoWartosc) {
                    $punkty[$indeks]['pokazWartosc'] = true;
                    $ostatniXWartosci = $punkt['x'];
                    $ostatniYWartosci = $punkt['yWartosci'];
                }
                if ($punkt['x'] - $ostatniXDaty >= 32) {
                    $punkty[$indeks]['pokazDate'] = true;
                    $ostatniXDaty = $punkt['x'];
                }
            }

            return $punkty;
        }

        if ($tryb === 'tydzien') {
            $widziane = [];
            $ostatniX = -1000.0;
            foreach ($punkty as $indeks => $punkt) {
                if (isset($widziane[$punkt['dzien']])) {
                    continue;
                }
                if ($punkt['x'] - $ostatniX < 52) {
                    continue;
                }
                $widziane[$punkt['dzien']] = true;
                $punkty[$indeks]['pokazDate'] = true;
                $ostatniX = $punkt['x'];
            }

            return $punkty;
        }

        $nastepnyX = self::LEWO;
        foreach ($punkty as $indeks => $punkt) {
            if ($punkt['x'] + 1 < $nastepnyX) {
                continue;
            }
            $punkty[$indeks]['pokazDate'] = true;
            $nastepnyX = $punkt['x'] + 56;
        }

        return $punkty;
    }

    /**
     * @param list<int> $wartosci
     *
     * @return array{int, int, int}
     */
    private static function skala(array $wartosci, int $maksLini): array
    {
        $dol = min($wartosci);
        $gora = max($wartosci);
        if ($dol === $gora) {
            $dol -= 10;
            $gora += 10;
        }
        $krok = self::krok($gora - $dol, $maksLini);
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

    private static function krok(int $rozpietosc, int $maksLini): int
    {
        foreach ([5, 10, 20, 25, 50, 100] as $krok) {
            if ($rozpietosc / $krok <= $maksLini) {
                return $krok;
            }
        }

        return 100;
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
