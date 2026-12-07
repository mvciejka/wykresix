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
        self::assertLessThan((float) $wykres->punkty[0]['x'], (float) $wykres->punkty[1]['x']);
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
