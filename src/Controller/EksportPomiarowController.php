<?php

namespace App\Controller;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Pomiary\DanePomiaru;
use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarTetnaRepository;
use App\Wykres\ZakresDat;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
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

        $repozytorium = $kind === 'tetno' ? $tetno : $cisnienie;
        $pomiary = $repozytorium->findWZakresie($zakres->od, $zakres->do);
        if ($pomiary === []) {
            return $this->formularz($kind, $zakres, brakDanych: true);
        }

        $naglowek = $kind === 'tetno'
            ? ['data', 'godzina', 'tetno_uderzenia_min']
            : ['data', 'godzina', 'skurczowe_mmhg', 'rozkurczowe_mmhg'];

        $nazwaBazowa = $kind === 'tetno' ? 'pomiary-tetna' : 'pomiary-cisnienia';
        $nazwa = $nazwaBazowa.'-'.DanePomiaru::teraz()->format('Y-m-d');
        if ($zakres->od !== null) {
            $nazwa .= '-od-'.$zakres->odPole;
        }
        if ($zakres->do !== null) {
            $nazwa .= '-do-'.$zakres->doPole;
        }

        return $this->odpowiedzCsv($nazwa.'.csv', $naglowek, $this->wierszeCsv($pomiary));
    }

    /** @param iterable<PomiarTetna|PomiarCisnienia> $pomiary */
    private function wierszeCsv(iterable $pomiary): iterable
    {
        foreach ($pomiary as $pomiar) {
            $czas = $pomiar->getDataPomiaru();
            $wartosci = $pomiar instanceof PomiarTetna
                ? [$pomiar->getTetno()]
                : [$pomiar->getCisnienieSkurczowe(), $pomiar->getCisnienieRozkurczowe()];

            yield [$czas->format('Y-m-d'), $czas->format('H:i:s'), ...$wartosci];
        }
    }

    private function zakres(Request $request): ZakresDat
    {
        $query = $request->query->all();

        return ZakresDat::zPol($query['od'] ?? null, $query['do'] ?? null);
    }

    private function formularz(string $kind, ZakresDat $zakres, bool $brakDanych = false): Response
    {
        return $this->render('mock/export.html.twig', [
            'kind' => $kind,
            'zakres' => $zakres,
            'brakDanych' => $brakDanych,
        ], new Response(
            status: $zakres->poprawny() ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY,
            headers: ['Cache-Control' => 'private, no-store'],
        ));
    }

    private function odpowiedzCsv(string $nazwaPliku, array $naglowek, iterable $wiersze): StreamedResponse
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
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nazwaPliku),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
