<?php

namespace App\Pomiary;

final class WykresRaportu
{
    private const SZEROKOSC = 515;
    private const WYSOKOSC = 168;
    private const LEWO = 36.0;
    private const PRAWO = 501.0;
    private const GORA = 14.0;
    private const DOL = 132.0;

    /**
     * @param list<array{kolor: string, punkty: list<array{czas: int, wartosc: int, etykieta: string}>}> $serie
     * @param list<array{wartosc: int, kolor: string}> $referencje
     */
    public static function svg(array $serie, array $referencje): string
    {
        $punkty = [];
        foreach ($serie as $seria) {
            foreach ($seria['punkty'] as $punkt) {
                $punkty[] = $punkt;
            }
        }
        if ($punkty === []) {
            return '';
        }

        $wartosci = [...array_column($punkty, 'wartosc'), ...array_column($referencje, 'wartosc')];
        [$skalaOd, $skalaDo, $krok] = self::skala($wartosci);
        $czasy = array_column($punkty, 'czas');
        $od = min($czasy);
        $do = max($czasy);

        $elementy = [
            sprintf('<rect width="%d" height="%d" fill="#ffffff"/>', self::SZEROKOSC, self::WYSOKOSC),
        ];
        for ($kreska = $skalaOd; $kreska <= $skalaDo; $kreska += $krok) {
            $y = self::y($kreska, $skalaOd, $skalaDo);
            $elementy[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#e6edf5" stroke-width="1"/>', self::LEWO, $y, self::PRAWO, $y);
            $elementy[] = sprintf('<text x="4" y="%.1f" fill="#627289" font-size="9" font-family="DejaVu Sans">%d</text>', $y + 3, $kreska);
        }

        foreach ($referencje as $referencja) {
            $y = self::y($referencja['wartosc'], $skalaOd, $skalaDo);
            $elementy[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1.2" stroke-dasharray="5 3"/>', self::LEWO, $y, self::PRAWO, $y, $referencja['kolor']);
        }

        $pokazPunkty = count($punkty) <= 24;
        foreach ($serie as $seria) {
            if ($seria['punkty'] === []) {
                continue;
            }
            $wspolrzedne = [];
            foreach ($seria['punkty'] as $punkt) {
                $x = self::x($punkt['czas'], $od, $do);
                $y = self::y($punkt['wartosc'], $skalaOd, $skalaDo);
                $wspolrzedne[] = sprintf('%.1f,%.1f', $x, $y);
                if ($pokazPunkty) {
                    $elementy[] = sprintf('<circle cx="%.1f" cy="%.1f" r="2.4" fill="%s"/>', $x, $y, $seria['kolor']);
                }
            }
            if (count($wspolrzedne) > 1) {
                $elementy[] = sprintf('<polyline fill="none" stroke="%s" stroke-width="1.8" points="%s"/>', $seria['kolor'], implode(' ', $wspolrzedne));
            }
        }

        $elementy[] = self::osCzasu($punkty, $od, $do);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">%s</svg>',
            self::SZEROKOSC,
            self::WYSOKOSC,
            self::SZEROKOSC,
            self::WYSOKOSC,
            implode('', $elementy),
        );
    }

    /**
     * @param list<array{czas: int, wartosc: int, etykieta: string}> $punkty
     */
    private static function osCzasu(array $punkty, int $od, int $do): string
    {
        $opisy = [];
        foreach ([0.0, 0.5, 1.0] as $miejsce) {
            $cel = $od === $do ? $od : (int) round($od + ($do - $od) * $miejsce);
            $najblizszy = $punkty[0];
            foreach ($punkty as $punkt) {
                if (abs($punkt['czas'] - $cel) < abs($najblizszy['czas'] - $cel)) {
                    $najblizszy = $punkt;
                }
            }
            $opisy[$najblizszy['czas']] = $najblizszy;
        }

        $elementy = [];
        $indeks = 0;
        $liczba = count($opisy);
        foreach ($opisy as $punkt) {
            $x = self::x($punkt['czas'], $od, $do);
            if ($indeks === 0) {
                $kotwica = 'start';
            } elseif ($indeks === $liczba - 1) {
                $kotwica = 'end';
                $x = min($x, self::PRAWO);
            } else {
                $kotwica = 'middle';
            }
            ++$indeks;
            $elementy[] = sprintf(
                '<text x="%.1f" y="156" fill="#627289" font-size="9" font-family="DejaVu Sans" text-anchor="%s">%s</text>',
                $x,
                $kotwica,
                htmlspecialchars($punkt['etykieta'], ENT_QUOTES | ENT_XML1),
            );
        }

        return implode('', $elementy);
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
        $krok = 5;
        foreach ([5, 10, 20, 25, 50] as $kandydat) {
            if (($gora - $dol) / $kandydat <= 4) {
                $krok = $kandydat;
                break;
            }
        }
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

    private static function x(int $czas, int $od, int $do): float
    {
        if ($od === $do) {
            return (self::LEWO + self::PRAWO) / 2;
        }

        return self::LEWO + (self::PRAWO - self::LEWO) * ($czas - $od) / ($do - $od);
    }

    private static function y(int $wartosc, int $skalaOd, int $skalaDo): float
    {
        return self::DOL - ($wartosc - $skalaOd) / ($skalaDo - $skalaOd) * (self::DOL - self::GORA);
    }
}
