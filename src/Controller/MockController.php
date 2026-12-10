<?php

namespace App\Controller;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
use App\Pomiary\OcenaReferencyjna;
use App\Pomiary\FiltryPomiarow;
use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarRepository;
use App\Repository\PomiarTetnaRepository;
use App\Wykres\WidokWykresu;
use App\Wykres\WykresCisnienia;
use App\Wykres\WykresTetna;
use App\Wykres\ZakresDat;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class MockController extends AbstractController
{
    public function __construct(
        private readonly PomiarTetnaRepository $pomiaryTetna,
        private readonly PomiarCisnieniaRepository $pomiaryCisnienia,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(#[CurrentUser] Uzytkownik $user): Response
    {
        $wlasciciel = ['uzytkownik_id' => $user->getId()];

        return $this->render('mock/home.html.twig', ['liczbyPomiarow' => [
            'tetno' => $this->pomiaryTetna->count($wlasciciel),
            'cisnienie' => $this->pomiaryCisnienia->count($wlasciciel),
        ]]);
    }

    #[Route('/pomiary/{kind}/dodaj', name: 'app_mock_add', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET', 'POST'])]
    public function add(string $kind, Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em): Response
    {
        $filtry = FiltryPomiarow::zZapytania($kind, $request->query->all());
        $now = DanePomiaru::teraz();
        $values = ['measured_date' => $now->format('Y-m-d'), 'measured_time' => $now->format('H:i')];
        $errors = [];
        if ($request->isMethod('POST')) {
            $dane = $request->request->all();
            $this->sprawdzToken($kind, 'add', $dane);
            $wynik = DanePomiaru::sprawdz($kind, $dane);
            if ($wynik['errors'] === []) {
                $pomiar = $kind === 'tetno' ? new PomiarTetna() : new PomiarCisnienia();
                $pomiar->setUzytkownikId($user->getId());
                DanePomiaru::zapiszWartosci($pomiar, $wynik['values'], $wynik['date']);
                $em->persist($pomiar);
                $em->flush();
                $this->addFlash('success', 'Pomiar został zapisany.');

                return $this->redirectToRoute('app_mock_edit', ['kind' => $kind] + $filtry->parametry(), Response::HTTP_SEE_OTHER);
            }
            $values = $wynik['values'];
            $errors = $wynik['errors'];
        }

        return $this->render('mock/add.html.twig', [
            'kind' => $kind,
            'pola' => DanePomiaru::pola($kind),
            'values' => $values,
            'errors' => $errors,
            'filtry' => $filtry,
            'now' => $now,
            'latest' => $this->repozytorium($kind)->findOneBy(
                ['uzytkownik_id' => $user->getId()],
                ['data_pomiaru' => 'DESC', 'id' => 'DESC'],
            ),
        ], new Response(status: $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/pomiary/{kind}/wykres', name: 'app_mock_chart', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function chart(string $kind, Request $request, #[CurrentUser] Uzytkownik $user): Response
    {
        $parametry = ['kind' => $kind];
        $repozytorium = $this->repozytorium($kind);
        $query = $request->query->all();
        $widok = WidokWykresu::rozpoznaj($query['widok'] ?? null);
        $kotwica = ZakresDat::odczytajDzien($query['dzien'] ?? null)
            ?? ZakresDat::odczytajDzien($query['do'] ?? null)
            ?? ZakresDat::odczytajDzien($query['od'] ?? null)
            ?? $repozytorium->findNajnowszaData()?->setTime(0, 0)
            ?? DanePomiaru::teraz()->setTime(0, 0);
        $filtry = FiltryPomiarow::zZapytania($kind, $query, $widok === null ? null : WidokWykresu::zakres($widok, $kotwica));
        $referencje = $user->referencjeWykresu($kind);
        $zakres = $filtry->zakres;
        $parametry['filtry'] = $filtry;
        $parametry['zakres'] = $zakres;
        $parametry['widok'] = $widok;
        $parametry['dzien'] = $kotwica->format('Y-m-d');
        $parametry['wstecz'] = $widok === null ? null : WidokWykresu::przesun($kotwica, $widok, -1)->format('Y-m-d');
        $parametry['naprzod'] = $widok === null ? null : WidokWykresu::przesun($kotwica, $widok, 1)->format('Y-m-d');
        $wsteczZakres = $widok === null ? $zakres->przesunOSwojaDlugosc(-1) : null;
        $naprzodZakres = $widok === null ? $zakres->przesunOSwojaDlugosc(1) : null;
        $parametry['wsteczOd'] = $wsteczZakres?->odPole;
        $parametry['wsteczDo'] = $wsteczZakres?->doPole;
        $parametry['naprzodOd'] = $naprzodZakres?->odPole;
        $parametry['naprzodDo'] = $naprzodZakres?->doPole;
        $pomiary = $filtry->poprawne() ? $repozytorium->findWZakresie($zakres->od, $zakres->do, $filtry->granice) : [];
        $pomiary = $this->filtrujOdchylenie($kind, $pomiary, $filtry->odchylenia, $referencje);
        $kolorowanie = ($query['kolory'] ?? null) !== '0';
        $parametry['kolorowanie'] = $kolorowanie;
        $serie = array_keys($referencje);
        $przelaczniki = [...$serie, ...array_map(static fn (string $id): string => 'ref_'.$id, $serie)];
        $ukryte = is_string($query['ukryte'] ?? null) ? explode(',', $query['ukryte']) : [];
        $parametry['ukryte'] = array_values(array_intersect($przelaczniki, $ukryte));
        $parametry['referencje'] = $referencje;
        $parametry['serie'] = $kind === 'tetno'
            ? ['pulse' => WykresTetna::zPomiarow($pomiary, $widok, array_values($referencje))]
            : WykresCisnienia::zPomiarow($pomiary, $widok, array_values($referencje));

        return $this->render('mock/chart.html.twig', $parametry);
    }

    #[Route('/pomiary/{kind}/edycja', name: 'app_mock_edit', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET', 'POST'])]
    public function edit(string $kind, Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em): Response
    {
        $repozytorium = $this->repozytorium($kind);
        $filtry = FiltryPomiarow::zZapytania($kind, $request->query->all());
        $errors = [];
        $values = [];
        $invalidId = null;
        if ($request->isMethod('POST')) {
            $dane = $request->request->all();
            $id = filter_var($dane['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $action = $dane['action'] ?? null;
            if ($id === false || !in_array($action, ['update', 'delete'], true)) {
                throw $this->createAccessDeniedException('Nieprawidłowa operacja.');
            }
            $this->sprawdzToken($kind, $action.'_'.$id, $dane);
            $pomiar = $repozytorium->findOneBy(['id' => $id, 'uzytkownik_id' => $user->getId()]);
            if ($pomiar === null) {
                throw $this->createNotFoundException();
            }

            if ($action === 'delete') {
                $em->remove($pomiar);
            } else {
                $wynik = DanePomiaru::sprawdz($kind, $dane);
                $errors = $wynik['errors'];
                $values = $wynik['values'];
                $invalidId = $id;
                if ($errors === []) {
                    DanePomiaru::zapiszWartosci($pomiar, $values, $wynik['date']);
                }
            }

            if ($errors === []) {
                $em->flush();
                $this->addFlash('success', $action === 'delete' ? 'Pomiar został usunięty.' : 'Pomiar został zaktualizowany.');

                return $this->redirectToRoute('app_mock_edit', ['kind' => $kind] + $filtry->parametry(), Response::HTTP_SEE_OTHER);
            }
        }

        $zakres = $filtry->zakres;
        $pomiary = $filtry->poprawne() ? $repozytorium->findWZakresie($zakres->od, $zakres->do, $filtry->granice) : [];
        $referencje = $user->referencjeWykresu($kind);
        $pomiary = $this->filtrujOdchylenie($kind, $pomiary, $filtry->odchylenia, $referencje);
        $oceny = [];
        foreach ($pomiary as $pomiar) {
            $id = $pomiar->getId();
            if ($kind === 'tetno') {
                $oceny[$id]['pulse'] = OcenaReferencyjna::ocen($pomiar->getTetno(), $referencje['pulse']);
            } else {
                $oceny[$id]['systolic'] = OcenaReferencyjna::ocen($pomiar->getCisnienieSkurczowe(), $referencje['systolic']);
                $oceny[$id]['diastolic'] = OcenaReferencyjna::ocen($pomiar->getCisnienieRozkurczowe(), $referencje['diastolic']);
                $oceny[$id]['overall'] = self::najwyzszaOcena($oceny[$id]['systolic'], $oceny[$id]['diastolic']);
            }
        }

        return $this->render('mock/edit.html.twig', [
            'kind' => $kind,
            'filtry' => $filtry,
            'pola' => DanePomiaru::pola($kind),
            'measurements' => array_reverse($pomiary),
            'referencje' => $referencje,
            'oceny' => $oceny,
            'errors' => $errors,
            'values' => $values,
            'invalidId' => $invalidId,
            'now' => DanePomiaru::teraz(),
        ], new Response(status: $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function repozytorium(string $kind): PomiarRepository
    {
        return $kind === 'tetno' ? $this->pomiaryTetna : $this->pomiaryCisnienia;
    }

    /** @param array{poziom: string, odchylenie: float} $pierwsza @param array{poziom: string, odchylenie: float} $druga @return array{poziom: string, odchylenie: float} */
    private static function najwyzszaOcena(array $pierwsza, array $druga): array
    {
        $waga = ['normal' => 0, 'warning' => 1, 'critical' => 2];

        return $waga[$pierwsza['poziom']] >= $waga[$druga['poziom']] ? $pierwsza : $druga;
    }

    /** @param list<PomiarCisnienia|PomiarTetna> $pomiary @param array<string, int> $referencje @return list<PomiarCisnienia|PomiarTetna> */
    private function filtrujOdchylenie(string $kind, array $pomiary, ?array $poziomy, array $referencje): array
    {
        if ($poziomy === null || count($poziomy) === 3) {
            return $pomiary;
        }
        if ($poziomy === []) {
            return [];
        }

        return array_values(array_filter($pomiary, static function (PomiarCisnienia|PomiarTetna $pomiar) use ($kind, $poziomy, $referencje): bool {
            if ($kind === 'tetno') {
                $wartosc = $pomiar instanceof PomiarTetna ? $pomiar->getTetno() : null;
                return $wartosc !== null && in_array(OcenaReferencyjna::ocen($wartosc, $referencje['pulse'])['poziom'], $poziomy, true);
            }
            if (!$pomiar instanceof PomiarCisnienia || $pomiar->getCisnienieSkurczowe() === null || $pomiar->getCisnienieRozkurczowe() === null) {
                return false;
            }
            $skurczowe = OcenaReferencyjna::ocen($pomiar->getCisnienieSkurczowe(), $referencje['systolic']);
            $rozkurczowe = OcenaReferencyjna::ocen($pomiar->getCisnienieRozkurczowe(), $referencje['diastolic']);
            return in_array(self::najwyzszaOcena($skurczowe, $rozkurczowe)['poziom'], $poziomy, true);
        }));
    }

    private function sprawdzToken(string $kind, string $operacja, array $dane): void
    {
        $prefix = $kind === 'tetno' ? 'pulse_' : 'pressure_';
        if (!$this->isCsrfTokenValid($prefix.$operacja, DanePomiaru::tekst($dane['_token'] ?? null))) {
            throw $this->createAccessDeniedException('Nieprawidłowy token formularza.');
        }
    }
}
