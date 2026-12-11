<?php

namespace App\Pomiary;

final class WyborSeriiRaportu
{
    public const SKURCZOWE = 'systolic';
    public const ROZKURCZOWE = 'diastolic';
    public const TETNO = 'pulse';

    public const DOSTEPNE = [
        self::SKURCZOWE => ['etykieta' => 'Ciśnienie skurczowe', 'jednostka' => 'mmHg'],
        self::ROZKURCZOWE => ['etykieta' => 'Ciśnienie rozkurczowe', 'jednostka' => 'mmHg'],
        self::TETNO => ['etykieta' => 'Tętno', 'jednostka' => 'uderzenia/min'],
    ];

    /**
     * @param list<string> $wybrane
     */
    private function __construct(
        public readonly array $wybrane,
        public readonly ?string $blad,
    ) {
    }

    public static function domyslny(): self
    {
        return new self(array_keys(self::DOSTEPNE), null);
    }

    public static function zZadania(mixed $surowe): self
    {
        $wartosci = is_array($surowe) ? $surowe : ($surowe === null ? [] : [$surowe]);
        $rozpoznane = [];
        $nieznane = false;
        foreach ($wartosci as $wartosc) {
            if ($wartosc === '' || $wartosc === null) {
                continue;
            }
            if (!is_string($wartosc) || !isset(self::DOSTEPNE[$wartosc])) {
                $nieznane = true;
                continue;
            }
            $rozpoznane[$wartosc] = $wartosc;
        }

        $wybrane = array_values(array_intersect(array_keys(self::DOSTEPNE), $rozpoznane));
        if ($nieznane) {
            return new self($wybrane, 'Wybierz serie pomiarów z listy.');
        }
        if ($wybrane === []) {
            return new self([], 'Wybierz co najmniej jedną serię pomiarów.');
        }

        return new self($wybrane, null);
    }

    public function poprawny(): bool
    {
        return $this->blad === null;
    }

    public function zawiera(string $id): bool
    {
        return in_array($id, $this->wybrane, true);
    }
}
