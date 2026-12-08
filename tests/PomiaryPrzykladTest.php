<?php

namespace App\Tests;

use App\Dane\PomiaryPrzyklad;
use PHPUnit\Framework\TestCase;

final class PomiaryPrzykladTest extends TestCase
{
    public function testKazdyDzienWOknieMaKilkaPomiarowCisnieniaITetna(): void
    {
        $dzisiaj = new \DateTimeImmutable('2026-12-08');
        $zakres = PomiaryPrzyklad::zakres($dzisiaj);
        $pomiary = PomiaryPrzyklad::pomiary($dzisiaj);
        $dni = [];
        $poprzednia = null;

        foreach ($pomiary as $pomiar) {
            self::assertGreaterThanOrEqual(50, $pomiar['tetno']);
            self::assertLessThanOrEqual(120, $pomiar['tetno']);
            self::assertGreaterThanOrEqual(105, $pomiar['skurczowe']);
            self::assertLessThanOrEqual(160, $pomiar['skurczowe']);
            self::assertGreaterThanOrEqual(60, $pomiar['rozkurczowe']);
            self::assertLessThanOrEqual($pomiar['skurczowe'] - 25, $pomiar['rozkurczowe']);
            self::assertGreaterThanOrEqual($zakres['od']->format('Y-m-d'), $pomiar['data']->format('Y-m-d'));
            self::assertLessThanOrEqual($zakres['do']->format('Y-m-d'), $pomiar['data']->format('Y-m-d'));
            if ($poprzednia !== null) {
                self::assertGreaterThan($poprzednia, $pomiar['data']);
            }
            $poprzednia = $pomiar['data'];
            $dni[$pomiar['data']->format('Y-m-d')][] = $pomiar;
        }

        $oczekiwaneDni = (int) $zakres['od']->diff($zakres['do'])->days + 1;
        self::assertCount($oczekiwaneDni, $dni);
        self::assertArrayHasKey('2026-10-08', $dni);
        self::assertArrayHasKey('2026-12-08', $dni);
        self::assertArrayHasKey('2027-02-08', $dni);

        $liczby = array_values(array_unique(array_map(count(...), $dni)));
        sort($liczby);
        self::assertGreaterThan(1, count($liczby));
        self::assertGreaterThanOrEqual(2, $liczby[0]);
        self::assertLessThanOrEqual(4, $liczby[array_key_last($liczby)]);
    }

    public function testZakresToPlusMinusDwaMiesiace(): void
    {
        $grudzien = PomiaryPrzyklad::zakres(new \DateTimeImmutable('2026-12-08'));
        self::assertSame('2026-10-08', $grudzien['od']->format('Y-m-d'));
        self::assertSame('2027-02-08', $grudzien['do']->format('Y-m-d'));

        $koniecMarca = PomiaryPrzyklad::zakres(new \DateTimeImmutable('2026-03-31'));
        self::assertSame('2026-01-31', $koniecMarca['od']->format('Y-m-d'));
        self::assertSame('2026-05-31', $koniecMarca['do']->format('Y-m-d'));
    }
}
