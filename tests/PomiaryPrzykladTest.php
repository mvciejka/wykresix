<?php

namespace App\Tests;

use App\Dane\PomiaryPrzyklad;
use App\Pomiary\DanePomiaru;
use PHPUnit\Framework\TestCase;

final class PomiaryPrzykladTest extends TestCase
{
    public function testKazdyMinionyDzienMaKilkaPomiarowMieszczacychSieWWalidacji(): void
    {
        $teraz = DanePomiaru::teraz()->modify('-1 day')->setTime(18, 0, 0);
        $zakres = PomiaryPrzyklad::zakres($teraz);
        $pomiary = PomiaryPrzyklad::pomiary($teraz);
        $dni = [];
        $poprzednia = null;

        foreach ($pomiary as $pomiar) {
            $this->assertPrzechodziWalidacje($pomiar);
            self::assertLessThanOrEqual($teraz, $pomiar['data']);
            self::assertGreaterThanOrEqual($zakres['od']->format('Y-m-d'), $pomiar['data']->format('Y-m-d'));
            if ($poprzednia !== null) {
                self::assertGreaterThan($poprzednia, $pomiar['data']);
            }
            $poprzednia = $pomiar['data'];
            $dni[$pomiar['data']->format('Y-m-d')][] = $pomiar;
        }

        $wczoraj = $teraz->setTime(0, 0)->modify('-1 day')->format('Y-m-d');
        self::assertArrayHasKey($zakres['od']->format('Y-m-d'), $dni);
        self::assertArrayHasKey($teraz->format('Y-m-d'), $dni);
        self::assertArrayNotHasKey($teraz->modify('+1 day')->format('Y-m-d'), $dni);

        foreach ($dni as $dzien => $pomiaryDnia) {
            $liczba = count($pomiaryDnia);
            self::assertGreaterThanOrEqual(1, $liczba);
            self::assertLessThanOrEqual(4, $liczba);
            if ($dzien <= $wczoraj) {
                self::assertGreaterThanOrEqual(2, $liczba);
            }
        }
    }

    public function testBiezacaChwilaNieDostajePomiarowZPrzyszlosci(): void
    {
        $teraz = DanePomiaru::teraz();
        $pomiary = PomiaryPrzyklad::pomiary($teraz);
        self::assertNotEmpty($pomiary);
        foreach ($pomiary as $pomiar) {
            $this->assertPrzechodziWalidacje($pomiar);
        }
        self::assertLessThanOrEqual($teraz, $pomiary[array_key_last($pomiary)]['data']);
    }

    public function testZakresSiegaDwaMiesiaceWsteczIKonczySieNaPodanejChwili(): void
    {
        $teraz = new \DateTimeImmutable('2026-12-08 23:08:00', new \DateTimeZone('Europe/Warsaw'));
        $zakres = PomiaryPrzyklad::zakres($teraz);
        self::assertSame('2026-10-08', $zakres['od']->format('Y-m-d'));
        self::assertSame('2026-12-08 23:08:00', $zakres['do']->format('Y-m-d H:i:s'));

        $zastepowany = PomiaryPrzyklad::zakresZastępowany($teraz);
        self::assertSame('2026-10-08 00:00:00', $zastepowany['od']->format('Y-m-d H:i:s'));
        self::assertSame('2027-02-08 23:59:59', $zastepowany['do']->format('Y-m-d H:i:s'));
    }

    /**
     * @param array{tetno: int, skurczowe: int, rozkurczowe: int, data: \DateTimeImmutable} $pomiar
     */
    private function assertPrzechodziWalidacje(array $pomiar): void
    {
        $czas = $pomiar['data']->setTimezone(new \DateTimeZone('Europe/Warsaw'))->format('Y-m-d\TH:i');
        self::assertSame([], DanePomiaru::sprawdz('tetno', [
            'pulse' => (string) $pomiar['tetno'],
            'measured_at' => $czas,
        ])['errors']);
        self::assertSame([], DanePomiaru::sprawdz('cisnienie', [
            'systolic' => (string) $pomiar['skurczowe'],
            'diastolic' => (string) $pomiar['rozkurczowe'],
            'measured_at' => $czas,
        ])['errors']);
    }
}
