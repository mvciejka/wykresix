<?php

namespace App\Controller;

use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
use App\Pomiary\RaportPomiarow;
use App\Pomiary\WyborSeriiRaportu;
use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarTetnaRepository;
use App\Service\GeneratorPdfRaportu;
use App\Wykres\ZakresDat;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class RaportController extends AbstractController
{
    public function __construct(
        private readonly PomiarCisnieniaRepository $pomiaryCisnienia,
        private readonly PomiarTetnaRepository $pomiaryTetna,
    ) {
    }

    #[Route('/raport', name: 'app_raport', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] Uzytkownik $user): Response
    {
        [$zakres, $wybor, $referencje, $generuj, $bledyDat] = $this->odczytaj($request);
        $poprawny = $zakres->poprawny() && $bledyDat === [] && $wybor->poprawny();

        return $this->formularz(
            $zakres,
            $wybor,
            $referencje,
            $bledyDat,
            $generuj && $poprawny ? $this->zloz($user, $zakres, $wybor, $referencje) : null,
            $generuj && !$poprawny ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }

    #[Route('/raport.pdf', name: 'app_raport_pdf', methods: ['GET'])]
    public function pdf(Request $request, #[CurrentUser] Uzytkownik $user, GeneratorPdfRaportu $pdf): Response
    {
        [$zakres, $wybor, $referencje, , $bledyDat] = $this->odczytaj($request, true);
        if (!$zakres->poprawny() || $bledyDat !== [] || !$wybor->poprawny()) {
            return $this->formularz($zakres, $wybor, $referencje, $bledyDat, null, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $raport = $this->zloz($user, $zakres, $wybor, $referencje);

        return new Response($pdf->utworz($this->renderView('raport/pdf.html.twig', ['raport' => $raport])), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->nazwaPliku($zakres)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{ZakresDat, WyborSeriiRaportu, bool, bool, array<string, string>}
     */
    private function odczytaj(Request $request, bool $wymagajDat = false): array
    {
        $query = $request->query->all();
        $generuj = ($query['generuj'] ?? null) === '1';
        if ($query === [] && !$wymagajDat) {
            return [ZakresDat::zPol(null, null), WyborSeriiRaportu::domyslny(), true, false, []];
        }

        $zakres = ZakresDat::zPol($query['od'] ?? null, $query['do'] ?? null);
        $bledyDat = [];
        if ($zakres->poprawny() && ($wymagajDat || $generuj)) {
            if ($zakres->od === null) {
                $bledyDat['od'] = 'Podaj datę początkową.';
            }
            if ($zakres->do === null) {
                $bledyDat['do'] = 'Podaj datę końcową.';
            }
        }

        return [
            $zakres,
            WyborSeriiRaportu::zZadania($query['serie'] ?? null),
            ($query['referencje'] ?? null) === '1',
            $generuj,
            $bledyDat,
        ];
    }

    /**
     * @param array<string, string> $bledyDat
     */
    private function formularz(ZakresDat $zakres, WyborSeriiRaportu $wybor, bool $referencje, array $bledyDat, ?RaportPomiarow $raport, int $status): Response
    {
        return $this->render('raport/index.html.twig', [
            'zakres' => $zakres,
            'wybor' => $wybor,
            'referencje' => $referencje,
            'bledyDat' => $bledyDat,
            'raport' => $raport,
            'parametry' => $this->parametry($zakres, $wybor, $referencje),
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    private function parametry(ZakresDat $zakres, WyborSeriiRaportu $wybor, bool $referencje): array
    {
        $parametry = ['serie' => $wybor->wybrane];
        if ($zakres->odPole !== '') {
            $parametry['od'] = $zakres->odPole;
        }
        if ($zakres->doPole !== '') {
            $parametry['do'] = $zakres->doPole;
        }
        if ($referencje) {
            $parametry['referencje'] = '1';
        }

        return $parametry;
    }

    private function nazwaPliku(ZakresDat $zakres): string
    {
        $nazwa = 'raport-pomiarow-'.DanePomiaru::teraz()->format('Y-m-d');
        if ($zakres->od !== null) {
            $nazwa .= '-od-'.$zakres->odPole;
        }
        if ($zakres->do !== null) {
            $nazwa .= '-do-'.$zakres->doPole;
        }

        return $nazwa.'.pdf';
    }

    private function zloz(Uzytkownik $user, ZakresDat $zakres, WyborSeriiRaportu $wybor, bool $referencje): RaportPomiarow
    {
        $cisnienie = $wybor->zawiera(WyborSeriiRaportu::SKURCZOWE) || $wybor->zawiera(WyborSeriiRaportu::ROZKURCZOWE)
            ? $this->pomiaryCisnienia->findWZakresie($zakres->od, $zakres->do)
            : [];
        $tetno = $wybor->zawiera(WyborSeriiRaportu::TETNO)
            ? $this->pomiaryTetna->findWZakresie($zakres->od, $zakres->do)
            : [];

        return RaportPomiarow::utworz($user, $zakres, $wybor->wybrane, $cisnienie, $tetno, DanePomiaru::teraz(), $referencje);
    }
}
