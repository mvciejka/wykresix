<?php

namespace App\Pomiary;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Entity\Uzytkownik;
use App\Wykres\ZakresDat;

final class RaportPomiarow
{
    /**
     * @param list<array{id: string, tytul: string, jednostka: string, kolumny: list<array{id: string, etykieta: string, kolor: string}>, referencje: list<array{etykieta: string, wartosc: int, jednostka: string}>, wiersze: list<array{data: string, godzina: string, wartosci: array<string, int>}>, wykres: string, wykresObraz: string}> $czesci
     */
    private function __construct(
        public readonly string $pacjent,
        public readonly ZakresDat $zakres,
        public readonly array $czesci,
        public readonly \DateTimeImmutable $wygenerowano,
    ) {
    }

    /**
     * @param list<string> $serie
     * @param list<PomiarCisnienia> $cisnienie
     * @param list<PomiarTetna> $tetno
     */
    public static function utworz(
        Uzytkownik $uzytkownik,
        ZakresDat $zakres,
        array $serie,
        array $cisnienie,
        array $tetno,
        \DateTimeImmutable $wygenerowano,
        bool $zReferencjami,
    ): self {
        $imie = trim((string) $uzytkownik->getImie());
        $nazwisko = trim((string) $uzytkownik->getNazwisko());
        $serieCisnienia = array_values(array_intersect(
            [WyborSeriiRaportu::SKURCZOWE, WyborSeriiRaportu::ROZKURCZOWE],
            $serie,
        ));
        $czesci = [];
        if ($serieCisnienia !== []) {
            $czesci[] = self::czescCisnienia($uzytkownik, $serieCisnienia, $cisnienie, $zReferencjami);
        }
        if (in_array(WyborSeriiRaportu::TETNO, $serie, true)) {
            $czesci[] = self::czescTetna($uzytkownik, $tetno, $zReferencjami);
        }

        return new self(trim($imie.' '.$nazwisko), $zakres, $czesci, $wygenerowano);
    }

    public function opisZakresu(): string
    {
        $od = $this->zakres->od?->format('d.m.Y');
        $do = $this->zakres->do?->format('d.m.Y');
        if ($od === null && $do === null) {
            return 'Wszystkie zapisane pomiary';
        }
        if ($od === null) {
            return 'Do '.$do;
        }
        if ($do === null) {
            return 'Od '.$od;
        }

        return 'Od '.$od.' do '.$do;
    }

    /**
     * @param list<string> $serie
     * @param list<PomiarCisnienia> $pomiary
     *
     * @return array{id: string, tytul: string, jednostka: string, kolumny: list<array{id: string, etykieta: string, kolor: string}>, referencje: list<array{etykieta: string, wartosc: int, jednostka: string}>, wiersze: list<array{data: string, godzina: string, wartosci: array<string, int>}>, wykres: string, wykresObraz: string}
     */
    private static function czescCisnienia(Uzytkownik $uzytkownik, array $serie, array $pomiary, bool $zReferencjami): array
    {
        $kolumny = self::kolumny($serie);
        $wiersze = [];
        foreach ($pomiary as $pomiar) {
            $czas = $pomiar->getDataPomiaru();
            if (!$czas instanceof \DateTimeInterface) {
                continue;
            }
            $wartosci = [];
            if (in_array(WyborSeriiRaportu::SKURCZOWE, $serie, true) && $pomiar->getCisnienieSkurczowe() !== null) {
                $wartosci[WyborSeriiRaportu::SKURCZOWE] = $pomiar->getCisnienieSkurczowe();
            }
            if (in_array(WyborSeriiRaportu::ROZKURCZOWE, $serie, true) && $pomiar->getCisnienieRozkurczowe() !== null) {
                $wartosci[WyborSeriiRaportu::ROZKURCZOWE] = $pomiar->getCisnienieRozkurczowe();
            }
            if ($wartosci === []) {
                continue;
            }
            $wiersze[] = self::wiersz($czas, $pomiar->getId(), $wartosci);
        }

        return self::czesc('cisnienie', 'Raport ciśnienia krwi', 'mmHg', $kolumny, self::referencje($uzytkownik, $serie, $zReferencjami), $wiersze);
    }

    /**
     * @param list<PomiarTetna> $pomiary
     *
     * @return array{id: string, tytul: string, jednostka: string, kolumny: list<array{id: string, etykieta: string, kolor: string}>, referencje: list<array{etykieta: string, wartosc: int, jednostka: string}>, wiersze: list<array{data: string, godzina: string, wartosci: array<string, int>}>, wykres: string, wykresObraz: string}
     */
    private static function czescTetna(Uzytkownik $uzytkownik, array $pomiary, bool $zReferencjami): array
    {
        $kolumny = self::kolumny([WyborSeriiRaportu::TETNO]);
        $wiersze = [];
        foreach ($pomiary as $pomiar) {
            $czas = $pomiar->getDataPomiaru();
            $tetno = $pomiar->getTetno();
            if (!$czas instanceof \DateTimeInterface || $tetno === null) {
                continue;
            }
            $wiersze[] = self::wiersz($czas, $pomiar->getId(), [WyborSeriiRaportu::TETNO => $tetno]);
        }

        return self::czesc('tetno', 'Raport tętna', 'uderzenia/min', $kolumny, self::referencje($uzytkownik, [WyborSeriiRaportu::TETNO], $zReferencjami), $wiersze);
    }

    /**
     * @param list<array{id: string, etykieta: string, kolor: string}> $kolumny
     * @param list<array{etykieta: string, wartosc: int, jednostka: string}> $referencje
     * @param list<array{znacznik: int, id: int, data: string, godzina: string, wartosci: array<string, int>}> $wiersze
     *
     * @return array{id: string, tytul: string, jednostka: string, kolumny: list<array{id: string, etykieta: string, kolor: string}>, referencje: list<array{etykieta: string, wartosc: int, jednostka: string}>, wiersze: list<array{data: string, godzina: string, wartosci: array<string, int>}>, wykres: string, wykresObraz: string}
     */
    private static function czesc(string $id, string $tytul, string $jednostka, array $kolumny, array $referencje, array $wiersze): array
    {
        usort($wiersze, static function (array $lewy, array $prawy): int {
            $porownanie = $lewy['znacznik'] <=> $prawy['znacznik'];

            return $porownanie !== 0 ? $porownanie : $lewy['id'] <=> $prawy['id'];
        });
        $tenSamDzien = count(array_unique(array_column($wiersze, 'data'))) <= 1;
        $serieWykresu = [];
        foreach ($kolumny as $kolumna) {
            $punkty = [];
            foreach ($wiersze as $wiersz) {
                if (!isset($wiersz['wartosci'][$kolumna['id']])) {
                    continue;
                }
                $punkty[] = [
                    'czas' => $wiersz['znacznik'],
                    'wartosc' => $wiersz['wartosci'][$kolumna['id']],
                    'etykieta' => $tenSamDzien ? $wiersz['godzina'] : substr($wiersz['data'], 0, 5),
                ];
            }
            $serieWykresu[] = ['kolor' => $kolumna['kolor'], 'punkty' => $punkty];
        }
        $linieReferencyjne = [];
        foreach ($referencje as $indeks => $referencja) {
            $linieReferencyjne[] = ['wartosc' => $referencja['wartosc'], 'kolor' => $kolumny[$indeks]['kolor']];
        }
        $wykres = WykresRaportu::svg($serieWykresu, $linieReferencyjne);
        $statystyki = [];
        foreach ($kolumny as $indeks => $kolumna) {
            $wartosci = [];
            foreach ($wiersze as $wiersz) {
                if (isset($wiersz['wartosci'][$kolumna['id']])) {
                    $wartosci[] = $wiersz['wartosci'][$kolumna['id']];
                }
            }
            if ($wartosci === []) {
                continue;
            }
            $statystyki[] = [
                'id' => $kolumna['id'],
                'etykieta' => $kolumna['etykieta'],
            ] + StatystykiSerii::zWartosci($wartosci, $referencje[$indeks]['wartosc'] ?? null);
        }

        return [
            'id' => $id,
            'tytul' => $tytul,
            'jednostka' => $jednostka,
            'kolumny' => $kolumny,
            'referencje' => $referencje,
            'statystyki' => $statystyki,
            'wiersze' => array_map(
                static fn (array $wiersz): array => [
                    'data' => $wiersz['data'],
                    'godzina' => $wiersz['godzina'],
                    'wartosci' => $wiersz['wartosci'],
                ],
                $wiersze,
            ),
            'wykres' => $wykres,
            'wykresObraz' => $wykres === '' ? '' : 'data:image/svg+xml;base64,'.base64_encode($wykres),
        ];
    }

    /**
     * @param list<string> $serie
     *
     * @return list<array{id: string, etykieta: string, kolor: string}>
     */
    private static function kolumny(array $serie): array
    {
        $etykiety = [
            WyborSeriiRaportu::SKURCZOWE => 'Skurczowe',
            WyborSeriiRaportu::ROZKURCZOWE => 'Rozkurczowe',
            WyborSeriiRaportu::TETNO => 'Tętno',
        ];
        $kolory = [
            WyborSeriiRaportu::SKURCZOWE => '#3563d9',
            WyborSeriiRaportu::ROZKURCZOWE => '#16847f',
            WyborSeriiRaportu::TETNO => '#16847f',
        ];
        $kolumny = [];
        foreach ($serie as $id) {
            $kolumny[] = ['id' => $id, 'etykieta' => $etykiety[$id], 'kolor' => $kolory[$id]];
        }

        return $kolumny;
    }

    /**
     * @param list<string> $serie
     *
     * @return list<array{etykieta: string, wartosc: int, jednostka: string}>
     */
    private static function referencje(Uzytkownik $uzytkownik, array $serie, bool $zReferencjami): array
    {
        if (!$zReferencjami) {
            return [];
        }

        $zrodla = [
            WyborSeriiRaportu::SKURCZOWE => ['Skurczowe', $uzytkownik->getReferencjaSkurczowa(), 'mmHg'],
            WyborSeriiRaportu::ROZKURCZOWE => ['Rozkurczowe', $uzytkownik->getReferencjaRozkurczowa(), 'mmHg'],
            WyborSeriiRaportu::TETNO => ['Tętno', $uzytkownik->getReferencjaTetna(), 'uderzenia/min'],
        ];
        $wynik = [];
        foreach ($serie as $id) {
            [$etykieta, $wartosc, $jednostka] = $zrodla[$id];
            $wynik[] = ['etykieta' => $etykieta, 'wartosc' => $wartosc, 'jednostka' => $jednostka];
        }

        return $wynik;
    }

    /**
     * @param array<string, int> $wartosci
     *
     * @return array{znacznik: int, id: int, data: string, godzina: string, wartosci: array<string, int>}
     */
    private static function wiersz(\DateTimeInterface $czas, ?int $id, array $wartosci): array
    {
        return [
            'znacznik' => $czas->getTimestamp(),
            'id' => $id ?? 0,
            'data' => $czas->format('d.m.Y'),
            'godzina' => $czas->format('H:i'),
            'wartosci' => $wartosci,
        ];
    }
}
