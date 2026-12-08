<?php

namespace App\Wykres;

final class ZakresDat
{
    private function __construct(
        public readonly ?\DateTimeImmutable $od,
        public readonly ?\DateTimeImmutable $do,
        public readonly string $odPole,
        public readonly string $doPole,
        public readonly ?string $blad,
    ) {
    }

    public static function zPol(mixed $od, mixed $do): self
    {
        if (($od !== null && !is_string($od)) || ($do !== null && !is_string($do))) {
            return new self(null, null, '', '', 'Podaj prawidłowy zakres dat.');
        }

        $odPole = trim((string) $od);
        $doPole = trim((string) $do);
        $poczatek = self::dzien($odPole);
        $koniec = self::dzien($doPole);
        if (($odPole !== '' && $poczatek === null) || ($doPole !== '' && $koniec === null) || ($poczatek !== null && $koniec !== null && $poczatek > $koniec)) {
            return new self(null, null, $odPole, $doPole, 'Podaj prawidłowy zakres dat.');
        }

        return new self($poczatek, $koniec?->setTime(23, 59, 59), $odPole, $doPole, null);
    }

    public function poprawny(): bool
    {
        return $this->blad === null;
    }

    public function przesunOSwojaDlugosc(int $kierunek): ?self
    {
        if ($this->od === null || $this->do === null || $this->blad !== null || $kierunek === 0) {
            return null;
        }

        $poczatek = $this->od->setTime(0, 0);
        $koniec = $this->do->setTime(0, 0);
        $dni = (int) $poczatek->diff($koniec)->days + 1;
        $krok = ($kierunek < 0 ? '-' : '+').$dni.' days';

        return self::zPol(
            $poczatek->modify($krok)->format('Y-m-d'),
            $koniec->modify($krok)->format('Y-m-d'),
        );
    }

    public static function odczytajDzien(mixed $wartosc): ?\DateTimeImmutable
    {
        $zakres = self::zPol($wartosc, $wartosc);

        return $zakres->poprawny() ? $zakres->od : null;
    }

    private static function dzien(string $wartosc): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $wartosc) !== 1) {
            return null;
        }

        $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $wartosc);
        $bledy = \DateTimeImmutable::getLastErrors();
        if ($data === false || (is_array($bledy) && ($bledy['warning_count'] > 0 || $bledy['error_count'] > 0))) {
            return null;
        }

        return $data;
    }
}
