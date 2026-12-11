<?php

namespace App\Tests;

use App\Pomiary\StatystykiSerii;
use PHPUnit\Framework\TestCase;

final class StatystykiSeriiTest extends TestCase
{
    public function testLiczySredniaMedianeiKwartyle(): void
    {
        $statystyki = StatystykiSerii::zWartosci([50, 10, 40, 20, 30], 25);

        self::assertSame(5, $statystyki['liczba']);
        self::assertSame(30, $statystyki['srednia']);
        self::assertSame(10, $statystyki['minimum']);
        self::assertSame(50, $statystyki['maksimum']);
        self::assertSame(20, $statystyki['percentyl25']);
        self::assertSame(30, $statystyki['mediana']);
        self::assertSame(40, $statystyki['percentyl75']);
        self::assertSame(3, $statystyki['powyzej']);
    }

    public function testJednaWartoscJestCalymPodsumowaniem(): void
    {
        $statystyki = StatystykiSerii::zWartosci([72]);

        self::assertSame(72, $statystyki['srednia']);
        self::assertSame(72, $statystyki['mediana']);
        self::assertSame(72, $statystyki['percentyl25']);
        self::assertSame(72, $statystyki['percentyl75']);
        self::assertNull($statystyki['powyzej']);
    }
}
