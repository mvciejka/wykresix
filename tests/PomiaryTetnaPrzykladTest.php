<?php

namespace App\Tests;

use App\Dane\PomiaryTetnaPrzyklad;
use PHPUnit\Framework\TestCase;

final class PomiaryTetnaPrzykladTest extends TestCase
{
    public function testKazdyDzienListopadaIGrudniaMaDwaAlboTrzyPomiary(): void
    {
        $pomiary = PomiaryTetnaPrzyklad::pomiary(2026);
        $dni = [];
        $poprzednia = null;
        foreach ($pomiary as $pomiar) {
            self::assertGreaterThanOrEqual(55, $pomiar['tetno']);
            self::assertLessThanOrEqual(110, $pomiar['tetno']);
            self::assertContains($pomiar['data']->format('n'), ['11', '12']);
            self::assertSame('2026', $pomiar['data']->format('Y'));
            if ($poprzednia !== null) {
                self::assertGreaterThan($poprzednia, $pomiar['data']);
            }
            $poprzednia = $pomiar['data'];
            $dni[$pomiar['data']->format('Y-m-d')][] = $pomiar['tetno'];
        }

        self::assertCount(61, $dni);
        self::assertArrayHasKey('2026-11-01', $dni);
        self::assertArrayHasKey('2026-12-31', $dni);
        $liczby = array_values(array_unique(array_map(count(...), $dni)));
        sort($liczby);
        self::assertSame([2, 3], $liczby);
    }

    public function testRokWskazujeOstatniListopadIGrudzien(): void
    {
        self::assertSame(2026, PomiaryTetnaPrzyklad::rok(new \DateTimeImmutable('2026-12-07')));
        self::assertSame(2026, PomiaryTetnaPrzyklad::rok(new \DateTimeImmutable('2026-11-01')));
        self::assertSame(2025, PomiaryTetnaPrzyklad::rok(new \DateTimeImmutable('2026-10-31')));
        self::assertSame(2026, PomiaryTetnaPrzyklad::rok(new \DateTimeImmutable('2027-01-15')));
    }
}
