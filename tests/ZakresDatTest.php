<?php

namespace App\Tests;

use App\Wykres\ZakresDat;
use PHPUnit\Framework\TestCase;

final class ZakresDatTest extends TestCase
{
    public function testPustyZakresNieMaGranic(): void
    {
        $zakres = ZakresDat::zPol(null, null);

        self::assertTrue($zakres->poprawny());
        self::assertNull($zakres->od);
        self::assertNull($zakres->do);
        self::assertSame('', $zakres->odPole);
        self::assertSame('', $zakres->doPole);
    }

    public function testKoniecWybranegoDniaNalezyDoZakresu(): void
    {
        $zakres = ZakresDat::zPol('2026-11-10', '2026-11-12');

        self::assertTrue($zakres->poprawny());
        self::assertSame('2026-11-10 00:00:00', $zakres->od?->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-12 23:59:59', $zakres->do?->format('Y-m-d H:i:s'));
    }

    public function testOdrzucaOdwroconeDaty(): void
    {
        $zakres = ZakresDat::zPol('2026-11-12', '2026-11-10');

        self::assertFalse($zakres->poprawny());
        self::assertNull($zakres->od);
        self::assertSame('Podaj prawidłowy zakres dat.', $zakres->blad);
        self::assertSame('2026-11-12', $zakres->odPole);
        self::assertSame('2026-11-10', $zakres->doPole);
    }

    public function testOdrzucaNieistniejacyDzien(): void
    {
        $zakres = ZakresDat::zPol('2026-02-31', '');

        self::assertFalse($zakres->poprawny());
        self::assertSame('Podaj prawidłowy zakres dat.', $zakres->blad);
    }
}
