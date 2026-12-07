<?php

namespace App\Wykres;

final class WidokWykresu
{
    public const DZIEN = 'dzien';
    public const TYDZIEN = 'tydzien';
    public const MIESIAC = 'miesiac';
    public const ROK = 'rok';

    public static function rozpoznaj(mixed $widok, bool $uwzglednijRok = false): ?string
    {
        if ($uwzglednijRok && $widok === self::ROK) {
            return self::ROK;
        }

        return is_string($widok) && in_array($widok, [self::DZIEN, self::TYDZIEN, self::MIESIAC], true) ? $widok : null;
    }

    public static function zakres(string $widok, \DateTimeImmutable $dzien): ZakresDat
    {
        $dzien = $dzien->setTime(0, 0);
        [$od, $do] = match ($widok) {
            self::DZIEN => [$dzien, $dzien],
            self::TYDZIEN => self::tydzien($dzien),
            self::MIESIAC => [
                $dzien->modify('first day of this month'),
                $dzien->modify('last day of this month'),
            ],
            self::ROK => [
                $dzien->modify('first day of january this year'),
                $dzien->modify('last day of december this year'),
            ],
            default => throw new \InvalidArgumentException($widok),
        };

        return ZakresDat::zPol($od->format('Y-m-d'), $do->format('Y-m-d'));
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    private static function tydzien(\DateTimeImmutable $dzien): array
    {
        $poniedzialek = $dzien->modify('-'.((int) $dzien->format('N') - 1).' days');

        return [$poniedzialek, $poniedzialek->modify('+6 days')];
    }

    public static function przesun(\DateTimeImmutable $dzien, string $widok, int $kierunek): \DateTimeImmutable
    {
        if (self::rozpoznaj($widok, true) === null) {
            throw new \InvalidArgumentException($widok);
        }

        $dzien = $dzien->setTime(0, 0);
        if ($kierunek === 0) {
            return $dzien;
        }

        $znak = $kierunek < 0 ? '-' : '+';
        $kroki = abs($kierunek);

        return match ($widok) {
            self::DZIEN => $dzien->modify($znak.$kroki.' day'),
            self::TYDZIEN => $dzien->modify($znak.($kroki * 7).' days'),
            self::MIESIAC => self::przesunMiesiac($dzien, $kierunek),
            self::ROK => self::przesunMiesiac($dzien, $kierunek * 12),
        };
    }

    private static function przesunMiesiac(\DateTimeImmutable $dzien, int $miesiace): \DateTimeImmutable
    {
        $numerDnia = (int) $dzien->format('j');
        $znak = $miesiace < 0 ? '-' : '+';
        $pierwszy = $dzien->modify('first day of this month')->modify($znak.abs($miesiace).' month');
        $ostatni = (int) $pierwszy->modify('last day of this month')->format('j');

        return $pierwszy->setDate((int) $pierwszy->format('Y'), (int) $pierwszy->format('n'), min($numerDnia, $ostatni));
    }
}
