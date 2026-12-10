<?php

namespace App\Pomiary;

final class OcenaReferencyjna
{
    public const PRAWIDLOWY = 'normal';
    public const UWAGA = 'warning';
    public const KRYTYCZNY = 'critical';

    /** @return array{poziom: string, odchylenie: float} */
    public static function ocen(int $wartosc, int $referencja): array
    {
        $odchylenie = abs($wartosc - $referencja) / $referencja * 100;

        return [
            'poziom' => $odchylenie >= 50 ? self::KRYTYCZNY : ($odchylenie > 25 ? self::UWAGA : self::PRAWIDLOWY),
            'odchylenie' => round($odchylenie, 1),
        ];
    }

    public static function etykieta(string $poziom): string
    {
        return match ($poziom) {
            self::UWAGA => 'Uwaga',
            self::KRYTYCZNY => 'Duże odchylenie',
            default => 'W granicach tolerancji',
        };
    }
}
