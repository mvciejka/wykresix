<?php

namespace App\Controller;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarTetnaRepository;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

final class EksportPomiarowController
{
    #[Route('/pomiary/{kind}/eksport.csv', name: 'app_pomiary_csv', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function csv(string $kind, PomiarCisnieniaRepository $cisnienie, PomiarTetnaRepository $tetno): StreamedResponse
    {
        if ($kind === 'tetno') {
            return $this->odpowiedzCsv(
                ['tetno_uderzenia_min'],
                array_map(static fn (PomiarTetna $pomiar): array => [$pomiar->getTetno()], $tetno->findWZakresie(null, null)),
            );
        }

        $pomiary = $cisnienie->findWZakresie(null, null);
        $naglowek = ['skurczowe_mmhg', 'rozkurczowe_mmhg'];
        $wiersze = array_map(
            static fn (PomiarCisnienia $pomiar): array => [$pomiar->getCisnienieSkurczowe(), $pomiar->getCisnienieRozkurczowe()],
            $pomiary,
        );

        return $this->odpowiedzCsv($naglowek, $wiersze);
    }

    private function odpowiedzCsv(array $naglowek, iterable $wiersze): StreamedResponse
    {
        return new StreamedResponse(static function () use ($naglowek, $wiersze): void {
            $wyjscie = fopen('php://output', 'wb');
            if ($wyjscie === false) {
                throw new \RuntimeException('Nie można otworzyć strumienia eksportu CSV.');
            }

            try {
                fputcsv($wyjscie, $naglowek, ';', '"', '', "\r\n");
                foreach ($wiersze as $wiersz) {
                    fputcsv($wyjscie, $wiersz, ';', '"', '', "\r\n");
                }
            } finally {
                fclose($wyjscie);
            }
        }, headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
