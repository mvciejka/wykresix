<?php

namespace App\Pomiary;

use App\Wykres\ZakresDat;

final class FiltryPomiarow
{
    public const MAKS_WARTOSC = 2147483647;

    private function __construct(
        public readonly ZakresDat $zakres,
        public readonly array $pola,
        public readonly array $wartosci,
        public readonly array $granice,
        public readonly array $bledy,
        public readonly ?array $odchylenia,
    ) {
    }

    public static function zZapytania(string $rodzaj, array $query, ?ZakresDat $zakres = null): self
    {
        $zakres ??= ZakresDat::zPol($query['od'] ?? null, $query['do'] ?? null);
        $pola = [];
        $wartosci = [];
        $granice = [];
        $bledy = [];
        $odchylenia = null;
        if (array_key_exists('odchylenia', $query)) {
            $zadaneOdchylenia = is_array($query['odchylenia']) ? $query['odchylenia'] : [$query['odchylenia']];
            $odchylenia = array_values(array_filter(
                ['normal', 'warning', 'critical'],
                static fn (string $poziom): bool => in_array($poziom, $zadaneOdchylenia, true),
            ));
        }
        foreach (DanePomiaru::pola($rodzaj) as $klucz => $pole) {
            $prefix = $klucz === 'pulse' ? '' : $klucz.'_';
            $od = $prefix.'min';
            $do = $prefix.'max';
            $pola[$klucz] = ['etykieta' => $pole['etykieta'], 'jednostka' => $pole['jednostka'], 'od' => $od, 'do' => $do];
            foreach ([$od, $do] as $nazwa) {
                $surowa = $query[$nazwa] ?? '';
                $tekst = DanePomiaru::tekst($surowa);
                if (is_string($surowa) && $tekst === '') {
                    continue;
                }
                $wartosci[$nazwa] = $tekst;
                if (!ctype_digit($tekst) || (int) $tekst > self::MAKS_WARTOSC) {
                    $bledy[$nazwa] = 'Podaj nieujemną liczbę całkowitą.';
                }
            }

            $min = isset($wartosci[$od]) ? (int) $wartosci[$od] : null;
            $max = isset($wartosci[$do]) ? (int) $wartosci[$do] : null;
            if (!isset($bledy[$od]) && !isset($bledy[$do]) && $min !== null && $max !== null && $min > $max) {
                $bledy[$do] = 'Górna granica musi być równa lub większa od dolnej.';
            }
            $granice[$pole['kolumna']] = [$min, $max];
        }

        return new self($zakres, $pola, $wartosci, $granice, $bledy, $odchylenia);
    }

    public function poprawne(): bool
    {
        return $this->zakres->poprawny() && $this->bledy === [];
    }

    public function parametry(): array
    {
        return array_filter(
            ['od' => $this->zakres->odPole, 'do' => $this->zakres->doPole] + $this->wartosci + ($this->odchylenia === null ? [] : ['odchylenia' => $this->odchylenia !== [] ? $this->odchylenia : ['']]),
            static fn (mixed $wartosc): bool => $wartosc !== '',
        );
    }

    /**
     * @return list<array{klucz: string, etykieta: string}>
     */
    public function kryteria(): array
    {
        $wynik = [];
        if ($this->zakres->od !== null && $this->zakres->odPole !== '') {
            $wynik[] = ['klucz' => 'od', 'etykieta' => 'Data od '.$this->zakres->od->format('d.m.Y')];
        }
        if ($this->zakres->do !== null && $this->zakres->doPole !== '') {
            $wynik[] = ['klucz' => 'do', 'etykieta' => 'Data do '.$this->zakres->do->format('d.m.Y')];
        }
        foreach ($this->pola as $pole) {
            if (isset($this->wartosci[$pole['od']])) {
                $wynik[] = ['klucz' => $pole['od'], 'etykieta' => sprintf('%s od %s %s', $pole['etykieta'], $this->wartosci[$pole['od']], $pole['jednostka'])];
            }
            if (isset($this->wartosci[$pole['do']])) {
                $wynik[] = ['klucz' => $pole['do'], 'etykieta' => sprintf('%s do %s %s', $pole['etykieta'], $this->wartosci[$pole['do']], $pole['jednostka'])];
            }
        }
        $poziomy = $this->odchylenia ?? ['normal', 'warning', 'critical'];
        $etykiety = ['normal' => 'W normie', 'warning' => 'Lekkie odchylenie', 'critical' => 'Duże odchylenie'];
        foreach ($poziomy as $poziom) {
            $wynik[] = ['klucz' => 'odchylenie:'.$poziom, 'etykieta' => $etykiety[$poziom]];
        }

        return $wynik;
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function bez(string $klucz): array
    {
        $parametry = $this->parametry();
        if (str_starts_with($klucz, 'odchylenie:')) {
            $poziom = substr($klucz, strlen('odchylenie:'));
            $poziomy = $this->odchylenia ?? ['normal', 'warning', 'critical'];
            $poziomy = array_values(array_diff($poziomy, [$poziom]));
            $parametry['odchylenia'] = $poziomy !== [] ? $poziomy : [''];
        } else {
            unset($parametry[$klucz]);
        }

        return $parametry;
    }
}
