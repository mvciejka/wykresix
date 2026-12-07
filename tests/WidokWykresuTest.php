<?php

namespace App\Tests;

use App\Wykres\WidokWykresu;
use PHPUnit\Framework\TestCase;

final class WidokWykresuTest extends TestCase
{
    public function testDzienObejmujeCalyWybranyDzien(): void
    {
        $zakres = WidokWykresu::zakres(WidokWykresu::DZIEN, new \DateTimeImmutable('2026-11-12 18:30:00'));

        self::assertSame('2026-11-12 00:00:00', $zakres->od?->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-12 23:59:59', $zakres->do?->format('Y-m-d H:i:s'));
    }

    public function testTydzienZaczynaSieWPoniedzialek(): void
    {
        foreach (['2026-11-09', '2026-11-12', '2026-11-15'] as $dzien) {
            $zakres = WidokWykresu::zakres(WidokWykresu::TYDZIEN, new \DateTimeImmutable($dzien));

            self::assertSame('2026-11-09', $zakres->odPole, $dzien);
            self::assertSame('2026-11-15', $zakres->doPole, $dzien);
        }
    }

    public function testTydzienPrzechodziPrzezNowyRok(): void
    {
        $zakres = WidokWykresu::zakres(WidokWykresu::TYDZIEN, new \DateTimeImmutable('2026-01-01'));

        self::assertSame('2025-12-29', $zakres->odPole);
        self::assertSame('2026-01-04', $zakres->doPole);
    }

    public function testMiesiacObejmujePierwszyIOstatniDzien(): void
    {
        $luty = WidokWykresu::zakres(WidokWykresu::MIESIAC, new \DateTimeImmutable('2026-02-12'));
        $listopad = WidokWykresu::zakres(WidokWykresu::MIESIAC, new \DateTimeImmutable('2026-11-12'));

        self::assertSame('2026-02-01', $luty->odPole);
        self::assertSame('2026-02-28', $luty->doPole);
        self::assertSame('2026-11-01', $listopad->odPole);
        self::assertSame('2026-11-30', $listopad->doPole);
    }

    public function testPrzesuniecieZalezyOdWidoku(): void
    {
        $dzien = new \DateTimeImmutable('2026-11-12');

        self::assertSame('2026-11-11', WidokWykresu::przesun($dzien, WidokWykresu::DZIEN, -1)->format('Y-m-d'));
        self::assertSame('2026-11-13', WidokWykresu::przesun($dzien, WidokWykresu::DZIEN, 1)->format('Y-m-d'));
        self::assertSame('2026-11-05', WidokWykresu::przesun($dzien, WidokWykresu::TYDZIEN, -1)->format('Y-m-d'));
        self::assertSame('2026-11-19', WidokWykresu::przesun($dzien, WidokWykresu::TYDZIEN, 1)->format('Y-m-d'));
        self::assertSame('2026-10-12', WidokWykresu::przesun($dzien, WidokWykresu::MIESIAC, -1)->format('Y-m-d'));
        self::assertSame('2026-12-12', WidokWykresu::przesun($dzien, WidokWykresu::MIESIAC, 1)->format('Y-m-d'));
    }

    public function testPrzesuniecieMiesiacaNieWychodziPozaLiczbeDni(): void
    {
        $koniecStycznia = new \DateTimeImmutable('2026-01-31');

        self::assertSame('2026-02-28', WidokWykresu::przesun($koniecStycznia, WidokWykresu::MIESIAC, 1)->format('Y-m-d'));
        self::assertSame('2025-12-31', WidokWykresu::przesun($koniecStycznia, WidokWykresu::MIESIAC, -1)->format('Y-m-d'));
        self::assertSame('2025-12-31', WidokWykresu::przesun(new \DateTimeImmutable('2026-01-01'), WidokWykresu::DZIEN, -1)->format('Y-m-d'));
    }

    public function testNieznanyWidokJestPomijany(): void
    {
        self::assertNull(WidokWykresu::rozpoznaj('rok'));
        self::assertSame(WidokWykresu::DZIEN, WidokWykresu::rozpoznaj('dzien'));
    }
}
