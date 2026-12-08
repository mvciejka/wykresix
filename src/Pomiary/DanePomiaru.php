<?php

namespace App\Pomiary;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;

final class DanePomiaru
{
    public const DATA_MIN = '1000-01-01';

    private const STREFA_CZASU = 'Europe/Warsaw';
    private const POLA = [
        'tetno' => [
            'pulse' => ['etykieta' => 'Tętno', 'min' => 30, 'max' => 250, 'jednostka' => 'uderzenia/min', 'kolumna' => 'tetno'],
        ],
        'cisnienie' => [
            'systolic' => ['etykieta' => 'Skurczowe', 'min' => 40, 'max' => 300, 'jednostka' => 'mmHg', 'kolumna' => 'cisnienie_skurczowe'],
            'diastolic' => ['etykieta' => 'Rozkurczowe', 'min' => 20, 'max' => 200, 'jednostka' => 'mmHg', 'kolumna' => 'cisnienie_rozkurczowe'],
        ],
    ];

    public static function pola(string $rodzaj): array
    {
        return self::POLA[$rodzaj];
    }

    public static function teraz(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(self::STREFA_CZASU));
    }

    public static function tekst(mixed $wartosc): string
    {
        return is_string($wartosc) ? trim($wartosc) : '';
    }

    /**
     * @return array{values: array<string, string>, errors: array<string, string>, date: ?\DateTime}
     */
    public static function sprawdz(string $rodzaj, array $dane): array
    {
        $wartosci = [];
        $bledy = [];
        foreach (self::pola($rodzaj) as $klucz => $pole) {
            $tekst = $wartosci[$klucz] = self::tekst($dane[$klucz] ?? null);
            if (!ctype_digit($tekst) || (int) $tekst < $pole['min'] || (int) $tekst > $pole['max']) {
                $bledy[$klucz] = sprintf('Podaj liczbę całkowitą od %d do %d.', $pole['min'], $pole['max']);
            }
        }
        if ($rodzaj === 'cisnienie' && $bledy === [] && (int) $wartosci['systolic'] <= (int) $wartosci['diastolic']) {
            $bledy['systolic'] = 'Ciśnienie skurczowe musi być wyższe od rozkurczowego.';
        }

        $wartosci['measured_date'] = self::tekst($dane['measured_date'] ?? null);
        $wartosci['measured_time'] = self::tekst($dane['measured_time'] ?? null);
        $wartosci['measured_at'] = self::tekst($dane['measured_at'] ?? null);
        $czas = array_key_exists('measured_at', $dane)
            ? $wartosci['measured_at']
            : $wartosci['measured_date'].'T'.$wartosci['measured_time'];
        $teraz = self::teraz();
        $data = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $czas) === 1
            ? \DateTime::createFromFormat('!Y-m-d\TH:i', $czas, $teraz->getTimezone())
            : false;
        if ($data === false || $data->format('Y-m-d\TH:i') !== $czas || $czas < self::DATA_MIN) {
            $bledy['measured_at'] = 'Podaj prawidłową datę i godzinę pomiaru.';
        } elseif ($data > $teraz) {
            $bledy['measured_at'] = 'Data i godzina pomiaru nie mogą przypadać w przyszłości.';
        }

        return ['values' => $wartosci, 'errors' => $bledy, 'date' => $data === false ? null : $data];
    }

    public static function zapiszWartosci(PomiarTetna|PomiarCisnienia $pomiar, array $wartosci, \DateTime $data): void
    {
        $pomiar->setDataPomiaru($data);
        if ($pomiar instanceof PomiarTetna) {
            $pomiar->setTetno((int) $wartosci['pulse']);
        } else {
            $pomiar->setCisnienieSkurczowe((int) $wartosci['systolic']);
            $pomiar->setCisnienieRozkurczowe((int) $wartosci['diastolic']);
        }
    }
}
