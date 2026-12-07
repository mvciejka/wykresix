<?php

namespace App\Tests;

use App\Entity\PomiarTetna;
use App\Wykres\WykresTetna;
use PHPUnit\Framework\TestCase;

final class WykresTetnaTest extends TestCase
{
    public function testWartosciSaNaWykresieWKolejnosciChronologicznej(): void
    {
        $wykres = WykresTetna::zPomiarow([
            $this->pomiar(3, 72, '2026-11-12 10:00:00'),
            $this->pomiar(1, 90, '2026-11-10 18:30:00'),
            $this->pomiar(2, 68, '2026-11-11 09:00:00'),
        ]);

        self::assertFalse($wykres->pusty);
        self::assertSame([90, 68, 72], array_column($wykres->punkty, 'wartosc'));
        self::assertSame(['10.11', '11.11', '12.11'], array_column($wykres->punkty, 'data'));
        self::assertSame(
            ['2026-11-10T18:30:00', '2026-11-11T09:00:00', '2026-11-12T10:00:00'],
            array_column($wykres->punkty, 'czas'),
        );
        self::assertLessThan((float) $wykres->punkty[1]['y'], (float) $wykres->punkty[0]['y']);
        self::assertLessThan((float) $wykres->punkty[2]['y'], (float) $wykres->punkty[0]['y']);
        self::assertLessThan((float) $wykres->punkty[1]['y'], (float) $wykres->punkty[2]['y']);
        self::assertStringContainsString('90', $wykres->opis);
        self::assertStringContainsString('68', $wykres->opis);
        self::assertStringContainsString('72', $wykres->opis);
    }

    public function testPomiaryZTejSamejChwiliIdaWedlugId(): void
    {
        $wykres = WykresTetna::zPomiarow([
            $this->pomiar(5, 80, '2026-11-12 10:00:00'),
            $this->pomiar(4, 70, '2026-11-12 10:00:00'),
        ]);

        self::assertSame([70, 80], array_column($wykres->punkty, 'wartosc'));
        self::assertLessThan((float) $wykres->punkty[1]['x'], (float) $wykres->punkty[0]['x']);
    }

    public function testTydzienOpisujeNajwyzejJedenPomiarDziennie(): void
    {
        $pomiary = [];
        $id = 1;
        foreach (['09', '10', '11', '12', '13', '14', '15'] as $dzien) {
            foreach (['07:00:00', '13:00:00', '20:00:00'] as $godzina) {
                $pomiary[] = $this->pomiar($id, 60 + ($id % 7), "2026-11-$dzien $godzina");
                ++$id;
            }
        }

        $wykres = WykresTetna::zPomiarow($pomiary, 'tydzien');
        $daty = array_filter($wykres->punkty, static fn (array $punkt): bool => $punkt['pokazDate']);
        $wartosci = array_filter($wykres->punkty, static fn (array $punkt): bool => $punkt['pokazWartosc']);

        self::assertCount(21, $wykres->punkty);
        self::assertGreaterThanOrEqual(3, count($daty));
        self::assertLessThanOrEqual(5, count($daty));
        self::assertCount(0, $wartosci);
        self::assertLessThanOrEqual(5, count($wykres->podzialka));
    }

    public function testMiesiacZostawiaRzadkieDatyBezKazdejWartosci(): void
    {
        $pomiary = [];
        for ($dzien = 1; $dzien <= 30; ++$dzien) {
            $pomiary[] = $this->pomiar($dzien, 60 + ($dzien % 20), sprintf('2026-11-%02d 08:00:00', $dzien));
            $pomiary[] = $this->pomiar(100 + $dzien, 70 + ($dzien % 15), sprintf('2026-11-%02d 20:00:00', $dzien));
        }

        $wykres = WykresTetna::zPomiarow($pomiary, 'miesiac');
        $daty = array_values(array_filter($wykres->punkty, static fn (array $punkt): bool => $punkt['pokazDate']));

        self::assertGreaterThanOrEqual(4, count($daty));
        self::assertLessThanOrEqual(6, count($daty));
        foreach ($wykres->punkty as $punkt) {
            self::assertFalse($punkt['pokazWartosc']);
        }
        self::assertLessThanOrEqual(5, count($wykres->podzialka));
        $poprzedniX = -1.0;
        foreach ($daty as $data) {
            self::assertGreaterThan($poprzedniX + 40, (float) $data['x']);
            $poprzedniX = (float) $data['x'];
        }
    }

    public function testPustyZbiorNieTworzyPunktow(): void
    {
        $wykres = WykresTetna::zPomiarow([]);

        self::assertTrue($wykres->pusty);
        self::assertSame([], $wykres->punkty);
        self::assertSame('', $wykres->linia);
    }

    private function pomiar(int $id, int $tetno, string $czas): PomiarTetna
    {
        return (new PomiarTetna())
            ->setId($id)
            ->setTetno($tetno)
            ->setDataPomiaru(new \DateTime($czas));
    }
}
