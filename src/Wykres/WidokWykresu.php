<?php

namespace App\Wykres;

final class WidokWykresu
{
    public const DZIEN = 'dzien';
    public const TYDZIEN = 'tydzien';
    public const MIESIAC = 'miesiac';

    public static function rozpoznaj(mixed $widok): ?string
    {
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
}
