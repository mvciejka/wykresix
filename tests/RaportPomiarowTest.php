<?php

namespace App\Tests;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Entity\Uzytkownik;
use App\Pomiary\RaportPomiarow;
use App\Pomiary\WykresRaportu;
use App\Pomiary\WyborSeriiRaportu;
use App\Wykres\ZakresDat;
use PHPUnit\Framework\TestCase;

final class RaportPomiarowTest extends TestCase
{
    public function testRaportZachowujeWybraneSerieDatyIKolejnoscPomiarow(): void
    {
        $zakres = ZakresDat::zPol('2026-11-12', '2026-11-12');
        $raport = RaportPomiarow::utworz(
            $this->uzytkownik('Anna', 'Kowalska'),
            $zakres,
            [WyborSeriiRaportu::TETNO, WyborSeriiRaportu::SKURCZOWE],
            [
                $this->cisnienie(2, '2026-11-12 22:00:00', 128, 84),
                $this->cisnienie(1, '2026-11-12 08:15:00', 119, 76),
            ],
            [
                $this->tetno(4, '2026-11-12 22:05:00', 80),
                $this->tetno(3, '2026-11-12 08:15:00', 72),
            ],
            new \DateTimeImmutable('2026-12-10 21:40:00'),
            false,
        );

        self::assertSame('Anna Kowalska', $raport->pacjent);
        self::assertSame('Od 12.11.2026 do 12.11.2026', $raport->opisZakresu());
        self::assertSame(['cisnienie', 'tetno'], array_column($raport->czesci, 'id'));
        self::assertSame('Raport ciśnienia krwi', $raport->czesci[0]['tytul']);
        self::assertSame('Raport tętna', $raport->czesci[1]['tytul']);
        self::assertSame([
            ['data' => '12.11.2026', 'godzina' => '08:15', 'wartosci' => ['systolic' => 119]],
            ['data' => '12.11.2026', 'godzina' => '22:00', 'wartosci' => ['systolic' => 128]],
        ], $raport->czesci[0]['wiersze']);
        self::assertSame([], $raport->czesci[0]['referencje']);
        self::assertSame(2, $raport->czesci[0]['statystyki'][0]['liczba']);
        self::assertSame(119, $raport->czesci[0]['statystyki'][0]['minimum']);
        self::assertSame(128, $raport->czesci[0]['statystyki'][0]['maksimum']);
        self::assertNull($raport->czesci[0]['statystyki'][0]['powyzej']);
        self::assertStringContainsString('width="515"', $raport->czesci[0]['wykres']);
        self::assertStringNotContainsString('stroke-dasharray', $raport->czesci[0]['wykres']);
        self::assertSame([
            ['data' => '12.11.2026', 'godzina' => '08:15', 'wartosci' => ['pulse' => 72]],
            ['data' => '12.11.2026', 'godzina' => '22:05', 'wartosci' => ['pulse' => 80]],
        ], $raport->czesci[1]['wiersze']);
    }

    public function testWykresZawszeMaSzerokoscStrony(): void
    {
        $dwa = [];
        $duzo = [];
        for ($i = 0; $i < 16; ++$i) {
            $punkt = ['czas' => 1_700_000_000 + $i * 3600, 'wartosc' => 70 + $i, 'etykieta' => '01.12'];
            $duzo[] = $punkt;
            if ($i < 2) {
                $dwa[] = $punkt;
            }
        }

        foreach ([$dwa, $duzo] as $punkty) {
            $wykres = WykresRaportu::svg([['kolor' => '#16847f', 'punkty' => $punkty]], []);
            self::assertStringContainsString('width="515"', $wykres);
            self::assertStringContainsString('x2="501.0"', $wykres);
        }
    }

    public function testCisnienieLaczySerieIMozeDorysowacReferencje(): void
    {
        $uzytkownik = $this->uzytkownik('Anna', 'Kowalska')
            ->setReferencjaSkurczowa(130)
            ->setReferencjaRozkurczowa(85)
            ->setReferencjaTetna(60);
        $raport = RaportPomiarow::utworz(
            $uzytkownik,
            ZakresDat::zPol('2026-11-12', '2026-11-12'),
            [WyborSeriiRaportu::ROZKURCZOWE, WyborSeriiRaportu::SKURCZOWE, WyborSeriiRaportu::TETNO],
            [$this->cisnienie(1, '2026-11-12 08:15:00', 119, 76)],
            [$this->tetno(1, '2026-11-12 08:20:00', 72)],
            new \DateTimeImmutable('2026-12-10 21:40:00'),
            true,
        );

        self::assertSame(['systolic', 'diastolic'], array_column($raport->czesci[0]['kolumny'], 'id'));
        self::assertSame(['systolic' => 119, 'diastolic' => 76], $raport->czesci[0]['wiersze'][0]['wartosci']);
        self::assertSame(130, $raport->czesci[0]['referencje'][0]['wartosc']);
        self::assertSame(85, $raport->czesci[0]['referencje'][1]['wartosc']);
        self::assertStringContainsString('stroke-dasharray', $raport->czesci[0]['wykres']);
        self::assertSame(60, $raport->czesci[1]['referencje'][0]['wartosc']);
        self::assertSame(0, $raport->czesci[0]['statystyki'][0]['powyzej']);
        self::assertSame(1, $raport->czesci[1]['statystyki'][0]['powyzej']);
        self::assertStringContainsString('08:15', $raport->czesci[0]['wykres']);
    }

    public function testRozkurczoweNiePokazujeWartosciSkurczowej(): void
    {
        $raport = RaportPomiarow::utworz(
            $this->uzytkownik('Anna', ''),
            ZakresDat::zPol(null, '2026-11-12'),
            [WyborSeriiRaportu::ROZKURCZOWE],
            [$this->cisnienie(1, '2026-11-12 08:15:00', 119, 76)],
            [$this->tetno(1, '2026-11-12 08:15:00', 72)],
            new \DateTimeImmutable('2026-12-10 21:40:00'),
            false,
        );

        self::assertSame('Anna', $raport->pacjent);
        self::assertSame('Do 12.11.2026', $raport->opisZakresu());
        self::assertSame(['cisnienie'], array_column($raport->czesci, 'id'));
        self::assertSame(['diastolic' => 76], $raport->czesci[0]['wiersze'][0]['wartosci']);
        self::assertArrayNotHasKey('systolic', $raport->czesci[0]['wiersze'][0]['wartosci']);
    }

    public function testPustyZakresOpisujeWszystkiePomiary(): void
    {
        $raport = RaportPomiarow::utworz(
            $this->uzytkownik('Anna', 'Kowalska'),
            ZakresDat::zPol(null, null),
            [],
            [],
            [],
            new \DateTimeImmutable('2026-12-10 21:40:00'),
            false,
        );

        self::assertSame('Wszystkie zapisane pomiary', $raport->opisZakresu());
        self::assertSame([], $raport->czesci);
    }

    public function testJednostronnyPoczatekZakresu(): void
    {
        $raport = RaportPomiarow::utworz(
            $this->uzytkownik('Anna', 'Kowalska'),
            ZakresDat::zPol('2026-11-01', null),
            [WyborSeriiRaportu::TETNO],
            [],
            [],
            new \DateTimeImmutable('2026-12-10 21:40:00'),
            false,
        );

        self::assertSame('Od 01.11.2026', $raport->opisZakresu());
        self::assertSame('tetno', $raport->czesci[0]['id']);
        self::assertSame([], $raport->czesci[0]['wiersze']);
        self::assertSame('', $raport->czesci[0]['wykres']);
    }

    public function testWyborSeriiOdrzucaPustaINieznanaListe(): void
    {
        $pusty = WyborSeriiRaportu::zZadania([]);
        $nieznany = WyborSeriiRaportu::zZadania(['cukier', WyborSeriiRaportu::TETNO]);
        $zTekstu = WyborSeriiRaportu::zZadania(WyborSeriiRaportu::SKURCZOWE);

        self::assertFalse($pusty->poprawny());
        self::assertSame('Wybierz co najmniej jedną serię pomiarów.', $pusty->blad);
        self::assertFalse($nieznany->poprawny());
        self::assertSame([WyborSeriiRaportu::TETNO], $nieznany->wybrane);
        self::assertSame('Wybierz serie pomiarów z listy.', $nieznany->blad);
        self::assertTrue($zTekstu->poprawny());
        self::assertSame([WyborSeriiRaportu::SKURCZOWE], $zTekstu->wybrane);
        self::assertSame(
            [WyborSeriiRaportu::SKURCZOWE, WyborSeriiRaportu::ROZKURCZOWE, WyborSeriiRaportu::TETNO],
            WyborSeriiRaportu::domyslny()->wybrane,
        );
    }

    private function uzytkownik(string $imie, string $nazwisko): Uzytkownik
    {
        return (new Uzytkownik())->setImie($imie)->setNazwisko($nazwisko);
    }

    private function cisnienie(int $id, string $czas, int $skurczowe, int $rozkurczowe): PomiarCisnienia
    {
        return (new PomiarCisnienia())
            ->setId($id)
            ->setDataPomiaru(new \DateTime($czas))
            ->setCisnienieSkurczowe($skurczowe)
            ->setCisnienieRozkurczowe($rozkurczowe);
    }

    private function tetno(int $id, string $czas, int $tetno): PomiarTetna
    {
        return (new PomiarTetna())
            ->setId($id)
            ->setDataPomiaru(new \DateTime($czas))
            ->setTetno($tetno);
    }
}
