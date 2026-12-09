<?php

namespace App\Controller;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarTetnaRepository;
use App\Wykres\ZakresDat;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

final class EksportPomiarowController extends AbstractController
{
    #[Route('/pomiary/{kind}/eksport', name: 'app_pomiary_eksport', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function eksport(string $kind, Request $request): Response
    {
        return $this->formularz($kind, $this->zakres($request));
    }

    #[Route('/pomiary/{kind}/eksport.csv', name: 'app_pomiary_csv', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function csv(
        string $kind,
        Request $request,
        PomiarCisnieniaRepository $cisnienie,
        PomiarTetnaRepository $tetno,
    ): Response {
        $zakres = $this->zakres($request);
        if (!$zakres->poprawny()) {
            return $this->formularz($kind, $zakres);
        }

        if ($kind === 'tetno') {
            return $this->odpowiedzCsv(
                ['tetno_uderzenia_min'],
                array_map(static fn (PomiarTetna $pomiar): array => [$pomiar->getTetno()], $tetno->findWZakresie($zakres->od, $zakres->do)),
            );
        }

        $pomiary = $cisnienie->findWZakresie($zakres->od, $zakres->do);
        $naglowek = ['skurczowe_mmhg', 'rozkurczowe_mmhg'];
        $wiersze = array_map(
            static fn (PomiarCisnienia $pomiar): array => [$pomiar->getCisnienieSkurczowe(), $pomiar->getCisnienieRozkurczowe()],
            $pomiary,
        );

        return $this->odpowiedzCsv($naglowek, $wiersze);
    }

    private function zakres(Request $request): ZakresDat
    {
        $query = $request->query->all();

        return ZakresDat::zPol($query['od'] ?? null, $query['do'] ?? null);
    }

    private function formularz(string $kind, ZakresDat $zakres): Response
    {
        return $this->render('mock/export.html.twig', [
            'kind' => $kind,
            'zakres' => $zakres,
        ], new Response(status: $zakres->poprawny() ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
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
